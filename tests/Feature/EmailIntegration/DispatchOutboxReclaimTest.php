<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailPriority;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Jobs\SendEmailJob;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;

beforeEach(function (): void {
    Bus::fake();

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;

    $this->account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'status' => 'active',
    ]));

    $this->makeOutbound = function (EmailStatus $status, ?string $providerMessageId, int $sendingMinutesAgo): Email {
        $email = Email::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'connected_account_id' => $this->account->getKey(),
            'direction' => EmailDirection::OUTBOUND,
            'status' => $status,
            'provider_message_id' => $providerMessageId,
            'scheduled_for' => null,
            'attempts' => 1,
        ]);

        // Raw update so updated_at lands in the past without being auto-touched.
        Email::query()->whereKey($email->getKey())->update([
            'updated_at' => now()->subMinutes($sendingMinutesAgo),
        ]);

        return $email->refresh();
    };
    $this->mail = fn (int $count, array $state): array => Email::factory()->count($count)->create([
        'workspace_id' => $this->workspace->id, 'user_id' => $this->user->id, 'connected_account_id' => $this->account->getKey(),
        'direction' => EmailDirection::OUTBOUND, 'scheduled_for' => null, 'priority' => EmailPriority::BULK, ...$state,
    ])->all();
    $this->sent = fn (EmailCreationSource $source, int $count, int $hoursAgo = 0): array => ($this->mail)($count, [
        'creation_source' => $source, 'status' => EmailStatus::SENT, 'sent_at' => now()->subHours($hoursAgo)->subMinutes(10),
    ]);
    $this->queue = fn (EmailCreationSource $source, int $count, array $state = []): array => ($this->mail)($count, [
        'creation_source' => $source, 'status' => EmailStatus::QUEUED, 'provider_message_id' => null, 'sent_at' => null, ...$state,
    ]);
});

it('reclaims a SENDING email whose worker died and re-dispatches it', function (): void {
    $stuck = ($this->makeOutbound)(EmailStatus::SENDING, null, 30);

    $this->artisan('email:dispatch-outbox')->assertSuccessful();

    // The dispatcher only ever selects QUEUED rows, so a re-dispatch proves the
    // stuck SENDING row was reclaimed to QUEUED first.
    Bus::assertDispatched(fn (SendEmailJob $job): bool => $job->emailId === $stuck->getKey());
});

it('leaves a freshly-claimed SENDING email in flight', function (): void {
    $fresh = ($this->makeOutbound)(EmailStatus::SENDING, null, 1);

    $this->artisan('email:dispatch-outbox')->assertSuccessful();

    expect($fresh->refresh()->status)->toBe(EmailStatus::SENDING);
    Bus::assertNotDispatched(SendEmailJob::class);
});

it('never reclaims a SENDING email the provider already accepted', function (): void {
    $delivered = ($this->makeOutbound)(EmailStatus::SENDING, 'provider-msg-1', 30);

    $this->artisan('email:dispatch-outbox')->assertSuccessful();

    expect($delivered->refresh()->status)->toBe(EmailStatus::SENDING);
    Bus::assertNotDispatched(SendEmailJob::class);
});

it('dispatches the same mail as before for a mailbox without sequence mail', function (array $limits, int $sentLastHour, int $expected): void {
    $this->account->update($limits);
    ($this->sent)(EmailCreationSource::COMPOSE, $sentLastHour);
    ($this->queue)(EmailCreationSource::COMPOSE, 15);

    $this->artisan('email:dispatch-outbox')->assertSuccessful();

    Bus::assertDispatchedTimes(SendEmailJob::class, $expected);
})->with([
    'default limits' => [[], 0, 12],
    'default limits, partly used' => [[], 10, 2],
    'default limits, used up' => [[], 12, 0],
    'a typed hourly limit' => [['hourly_send_limit' => 5], 3, 2],
    'a typed daily limit' => [['daily_send_limit' => 8], 3, 5],
]);

it('sends a personal email at the next dispatch after sequences used the default limit', function (int $perHour, int $earlierToday): void {
    ($this->sent)(EmailCreationSource::SEQUENCE, $perHour);
    ($this->sent)(EmailCreationSource::SEQUENCE, $earlierToday, hoursAgo: 5);
    [$sequence] = ($this->queue)(EmailCreationSource::SEQUENCE, 1);
    [$personal] = ($this->queue)(EmailCreationSource::COMPOSE, 1);

    $this->artisan('email:dispatch-outbox')->assertSuccessful();

    expect($personal->refresh()->status)->toBe(EmailStatus::SENDING)
        ->and($sequence->refresh()->status)->toBe(EmailStatus::QUEUED);
})->with(['the hour is full' => [12, 0], 'the day is full' => [0, 200]]);

it('never passes a limit the mailbox owner typed in, whoever sent the mail', function (array $limits): void {
    $this->account->update($limits);
    ($this->sent)(EmailCreationSource::SEQUENCE, 3);
    ($this->sent)(EmailCreationSource::COMPOSE, 1);
    ($this->queue)(EmailCreationSource::SEQUENCE, 5);
    $personal = ($this->queue)(EmailCreationSource::COMPOSE, 5);

    $this->artisan('email:dispatch-outbox')->assertSuccessful();
    $this->artisan('email:dispatch-outbox')->assertSuccessful();

    Bus::assertDispatchedTimes(SendEmailJob::class, 2);
    expect(collect($personal)->filter(fn (Email $email): bool => $email->refresh()->status === EmailStatus::SENDING))->toHaveCount(2);
})->with(['an hourly limit' => [['hourly_send_limit' => 6]], 'a daily limit' => [['daily_send_limit' => 6]]]);

it('takes a personal email before a sequence email that was due earlier', function (): void {
    $this->account->update(['hourly_send_limit' => 1]);
    [$sequence] = ($this->queue)(EmailCreationSource::SEQUENCE, 1);
    Email::query()->whereKey($sequence->getKey())->update(['created_at' => now()->subHour(), 'scheduled_for' => null]);
    [$personal] = ($this->queue)(EmailCreationSource::COMPOSE, 1, ['priority' => EmailPriority::BULK, 'scheduled_for' => now()->subMinute()]);

    $this->artisan('email:dispatch-outbox')->assertSuccessful();

    expect($personal->refresh()->status)->toBe(EmailStatus::SENDING)
        ->and($sequence->refresh()->status)->toBe(EmailStatus::QUEUED);
});
