<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Enums\SendFailureRemedy;
use Relaticle\EmailIntegration\Http\Controllers\EmailPageController;
use Relaticle\EmailIntegration\Http\Controllers\OutboxController;
use Relaticle\EmailIntegration\Http\Controllers\OutboxRetryController;
use Relaticle\EmailIntegration\Http\Presenters\EmailListRows;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Queries\ComposedEmailsQuery;

mutates(EmailPageController::class, OutboxController::class, OutboxRetryController::class, EmailListRows::class, ComposedEmailsQuery::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    $this->url = route('app.email', $this->workspace);
    $this->frame = "/app/{$this->workspace->slug}/frame";

    $this->account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));
});

function makeOutboxEmail(User $user, ConnectedAccount $account, EmailStatus $status, array $overrides = []): Email
{
    return Email::query()->create(array_merge([
        'workspace_id' => $account->workspace_id,
        'user_id' => $user->id,
        'connected_account_id' => $account->id,
        'subject' => 'Outbox row',
        'direction' => EmailDirection::OUTBOUND,
        'status' => $status,
        'privacy_tier' => EmailPrivacyTier::FULL,
        'creation_source' => EmailCreationSource::COMPOSE,
    ], $overrides));
}

it('has no outbox in the workspace settings', function (): void {
    $this->get("/app/{$this->workspace->slug}/workspace/email/outbox")->assertNotFound();
});

it('keeps an email that waits out its undo window in the queued list, and a later one in the scheduled list', function (): void {
    $this->travelTo(now()->startOfSecond());
    makeOutboxEmail($this->user, $this->account, EmailStatus::QUEUED, ['subject' => 'Sending in 5 seconds', 'scheduled_for' => now()->addSeconds(5)]);
    makeOutboxEmail($this->user, $this->account, EmailStatus::QUEUED, ['subject' => 'Send tomorrow', 'scheduled_for' => now()->addDay()]);

    $subjects = fn (string $status): array => array_column($this->get("{$this->url}?tab=outbox&tableFilters[status_tab][value]={$status}")->inertiaProps('list.data'), 'subject');

    expect($subjects('queued'))->toBe(['Sending in 5 seconds'])
        ->and($subjects('scheduled'))->toBe(['Send tomorrow']);
});

it('lists every failed email of the member with its error, from each of their mailboxes and of any age', function (): void {
    makeOutboxEmail($this->user, $this->account, EmailStatus::FAILED, ['subject' => 'Old failure', 'last_error' => 'SMTP bounce'])
        ->forceFill(['created_at' => now()->subYears(3)])->saveQuietly();
    $second = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->user->id]));
    makeOutboxEmail($this->user, $second, EmailStatus::FAILED, ['subject' => 'Second mailbox failure', 'last_error' => 'Provider timeout']);
    makeOutboxEmail($this->user, $this->account, EmailStatus::QUEUED, ['subject' => 'Hidden queued']);

    $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $teammateAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $teammate->id]));
    makeOutboxEmail($teammate, $teammateAccount, EmailStatus::FAILED, ['subject' => 'Hidden teammate failure']);

    $response = $this->get(SendFailureRemedy::Retry->url($this->workspace))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('asked.status', 'failed')
        ->where('list.data', fn (Collection $rows): bool => $rows->pluck('error', 'subject')->sortKeys()->all() === ['Old failure' => 'SMTP bounce', 'Second mailbox failure' => 'Provider timeout']));

    expect($response->getContent())->not->toContain('Hidden');
});

it('names the actions of the outbox in the language of the member', function (): void {
    $this->user->update(['locale' => 'de']);

    $this->get("{$this->url}?tab=outbox")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('strings.outbox.actions.retry', 'Wiederholen')
        ->where('strings.outbox.actions.cancel', 'Abbrechen')
        ->where('strings.outbox.actions.reschedule', 'Neu terminieren'));
});

it('cancels no email that has already failed', function (): void {
    $failed = makeOutboxEmail($this->user, $this->account, EmailStatus::FAILED);

    $this->deleteJson("{$this->frame}/outbox", ['ids' => [$failed->getKey()]])->assertOk()->assertJsonPath('status', 'warning');

    expect($failed->refresh()->status)->toBe(EmailStatus::FAILED);
});

it('queues a failed email again, clears its error and keeps its attempts so the provider check still runs', function (): void {
    $email = makeOutboxEmail($this->user, $this->account, EmailStatus::FAILED, ['last_error' => 'timeout', 'attempts' => 3]);

    $this->postJson("{$this->frame}/outbox/{$email->getKey()}/retry")->assertOk()->assertJsonPath('status', 'success');

    expect($email->refresh())
        ->status->toBe(EmailStatus::QUEUED)
        ->last_error->toBeNull()
        ->attempts->toBe(3);
});

it('tries no email again that still waits to go out', function (): void {
    $email = makeOutboxEmail($this->user, $this->account, EmailStatus::QUEUED, ['attempts' => 1]);

    $this->postJson("{$this->frame}/outbox/{$email->getKey()}/retry")->assertOk()->assertJsonPath('status', 'warning');

    expect($email->refresh())->status->toBe(EmailStatus::QUEUED)->attempts->toBe(1);
});
