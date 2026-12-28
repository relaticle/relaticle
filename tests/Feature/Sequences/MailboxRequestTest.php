<?php

declare(strict_types=1);

use App\Contracts\Entitlements;
use App\Enums\CreationSource;
use App\Enums\WorkspaceRole;
use App\Livewire\App\AppDatabaseNotifications;
use App\Models\User;
use App\Support\CurrentSource;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\Sequences\Actions\ConsentToMailbox;
use Relaticle\Sequences\Actions\DecideMailboxRequest;
use Relaticle\Sequences\Actions\RequestMailboxConsent;
use Relaticle\Sequences\Inbox\MailboxRequestSource;
use Relaticle\Sequences\Models\Enrollment;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(RequestMailboxConsent::class, DecideMailboxRequest::class, MailboxRequestSource::class, ConsentToMailbox::class);

beforeEach(sequenceDeliverySafetyFixture());

beforeEach(function (): void {
    $this->tom = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    $this->toms = ($this->mailbox)($this->tom);
    ($this->publish)();
    ($this->activate)();
    $this->ask = fn (?ConnectedAccount $mailbox = null): Testable => ($this->editor)()->call('askForMailbox', ($mailbox ?? $this->toms)->id);
    $this->requests = fn (): array => DB::table('sequence_mailbox_requests')->orderBy('id')->pluck('status')->all();
    $this->allowed = fn (): array => DB::table('sequence_mailbox_consents')->whereNull('revoked_at')->pluck('user_id', 'connected_account_id')->all();
    $this->inbox = function (): Testable {
        ($this->as)($this->tom);
        resolve(CurrentWorkspace::class)->set($this->workspace);

        return livewire(AppDatabaseNotifications::class);
    };
    $this->decide = fn (string $method): Testable => ($this->inbox)()->call($method, MailboxRequestSource::KIND, DB::table('sequence_mailbox_requests')->latest('id')->value('id'));
});

it('asks a teammate once, and lets everyone enroll from the mailbox after they allow it in their Inbox', function (): void {
    ($this->editor)()->assertSee(__('sequences::mail.mailbox.ask', ['name' => 'Tom Teammate']));
    ($this->ask)()->assertHasNoErrors()->assertSee(__('sequences::mail.mailbox.asked', ['name' => 'Tom Teammate']));
    ($this->as)(($this->member)(WorkspaceRole::Member, 'Mia Member'));
    ($this->ask)()->assertHasNoErrors();
    expect(($this->requests)())->toBe(['pending']);

    ($this->inbox)()->assertSee(__('sequences::mail.mailbox.request.title', ['name' => 'Olivia Owner']))
        ->assertSee('Renewal follow-up')->assertSee(__('sequences::mail.mailbox.request.detail', ['address' => 'tom-teammate@acme.test']));
    ($this->decide)('approveRequest')->assertDontSee('data-inbox-approve', false)
        ->assertSee('Allowed: Olivia Owner')->assertDontSee('Shared');
    expect(($this->requests)())->toBe(['allowed'])
        ->and(($this->allowed)())->toBe([$this->toms->id => $this->tom->id]);

    ($this->as)($this->owner);
    ($this->dialog)($this->renewal)->set("rows.{$this->renewal->id}.mailboxId", $this->toms->id)->call('start')->assertHasNoErrors();
    expect(Enrollment::query()->sole())->owner_id->toBe($this->tom->id)->connected_account_id->toBe($this->toms->id);
});

it('takes one answer, and a refusal allows nothing', function (): void {
    ($this->ask)();
    ($this->decide)('denyRequest');
    ($this->decide)('approveRequest');

    expect(($this->requests)())->toBe(['denied'])->and(($this->allowed)())->toBe([]);

    ($this->as)($this->owner);
    ($this->ask)()->assertHasNoErrors();
    expect(($this->requests)())->toBe(['denied', 'pending']);
});

it('lets nobody but the holder of the mailbox answer', function (): void {
    ($this->ask)();
    ($this->as)($this->owner);
    resolve(CurrentWorkspace::class)->set($this->workspace);
    $panel = livewire(AppDatabaseNotifications::class)->assertDontSee('Renewal follow-up');

    $panel->call('approveRequest', MailboxRequestSource::KIND, DB::table('sequence_mailbox_requests')->value('id'))->assertNotFound();
    expect(($this->requests)())->toBe(['pending'])->and(($this->allowed)())->toBe([]);
});

it('answers the request when the holder allows the mailbox in the sequence itself', function (): void {
    ($this->ask)();
    ($this->as)($this->tom);
    ($this->consent)($this->toms);

    expect(($this->requests)())->toBe(['allowed']);
    ($this->inbox)()->assertDontSee('Renewal follow-up');
});

it('does not allow a mailbox that was disconnected after the question', function (): void {
    ($this->ask)();
    $this->toms->update(['status' => EmailAccountStatus::DISCONNECTED]);

    ($this->inbox)()->assertSee(__('sequences::mail.mailbox.request.disconnected', ['address' => 'tom-teammate@acme.test']))->assertDontSee('data-inbox-approve', false);
    ($this->decide)('approveRequest')->assertNotFound();
    expect(($this->requests)())->toBe(['pending'])->and(($this->allowed)())->toBe([]);
});

it('shows no request while the workspace may not use Sequences, and none from somebody who left', function (string $change): void {
    ($this->ask)();
    ($this->inbox)()->assertSee('Renewal follow-up');
    match ($change) {
        'plan' => $this->mock(Entitlements::class)->shouldIgnoreMissing()->shouldReceive('allowsSequences')->andReturnFalse(),
        'requester' => DB::table('sequence_mailbox_requests')->update(['requester_id' => User::factory()->create()->id]),
    };

    ($this->inbox)()->assertDontSee('Renewal follow-up');
})->with(['plan', 'requester']);

it('refuses a question about a mailbox that cannot be asked for, and one from outside the app', function (): void {
    $elsewhere = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create());
    ($this->ask)($elsewhere)->assertNotFound();
    expect(fn () => resolve(RequestMailboxConsent::class)->execute($this->owner, $this->sequence, $this->account))->toThrow(HttpException::class)
        ->and(fn () => CurrentSource::during(CreationSource::MCP, fn () => resolve(RequestMailboxConsent::class)->execute($this->owner, $this->sequence, $this->toms)))->toThrow(HttpException::class);
    $this->toms->update(['status' => EmailAccountStatus::REAUTH_REQUIRED]);
    expect(fn () => resolve(RequestMailboxConsent::class)->execute($this->owner, $this->sequence, $this->toms))->toThrow(HttpException::class)
        ->and(($this->requests)())->toBe([]);
});
