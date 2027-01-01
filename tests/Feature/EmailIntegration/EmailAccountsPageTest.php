<?php

declare(strict_types=1);

use App\Contracts\Billing;
use App\Enums\Plan;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Relaticle\EmailIntegration\Actions\ConnectAccountAction;
use Relaticle\EmailIntegration\Actions\DisconnectConnectedAccountAction;
use Relaticle\EmailIntegration\Data\ConnectAccountData;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailProvider;
use Relaticle\EmailIntegration\Enums\SyncErrorReason;
use Relaticle\EmailIntegration\Http\Controllers\DefaultMailboxController;
use Relaticle\EmailIntegration\Http\Controllers\MailboxController;
use Relaticle\EmailIntegration\Http\Presenters\MailboxCard;
use Relaticle\EmailIntegration\Http\ViewModels\MailboxesViewModel;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailSignature;
use Relaticle\EmailIntegration\Services\MailboxHistoryImportService;
use Relaticle\EmailIntegration\Services\MailboxSyncTracker;
use Relaticle\EmailIntegration\Services\ProviderGrantRevoker;

mutates(
    MailboxController::class,
    DefaultMailboxController::class,
    MailboxesViewModel::class,
    MailboxCard::class,
    ConnectedAccount::class,
    DisconnectConnectedAccountAction::class,
    ProviderGrantRevoker::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    $this->url = route('app.workspace.email', $this->workspace);
    $this->frame = "/app/{$this->workspace->slug}/frame";

    $this->account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));
});

function disconnectMailbox(ConnectedAccount $mailbox): TestResponse
{
    return test()->deleteJson(test()->frame."/mailboxes/{$mailbox->getKey()}")->assertOk();
}

function firstMailboxCard(): array
{
    return test()->get(test()->url)->assertOk()->inertiaProps('mailboxes.0');
}

it('says the workspace has reached its mailbox limit, with a way to upgrade', function (): void {
    withHostedBilling();
    $this->workspace->forceFill(['plan' => Plan::Baseline])->save();
    $this->workspace->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_baseline', 'stripe_status' => 'active', 'stripe_price' => 'price_baseline_monthly_test', 'quantity' => 1]);

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('connect', null)
        ->where('limit', ['message' => 'Mailbox limit reached. This workspace can connect 1 mailbox. Upgrade to connect more.', 'upgradeUrl' => resolve(Billing::class)->url($this->workspace)]));
});

it('keeps the connect buttons while the workspace has room for another mailbox', function (): void {
    withHostedBilling();
    $this->workspace->forceFill(['plan' => Plan::Pro])->save();

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('limit', null)
        ->where('connect.0.provider', 'gmail'));
});

it('offers gmail, and microsoft only once its client is configured', function (?string $client, array $providers): void {
    config()->set('services.gmail', ['client_id' => 'gmail', 'client_secret' => 'secret', 'redirect' => 'https://example.com']);
    config()->set('services.azure.client_id', $client);

    $connect = $this->get($this->url)->inertiaProps('connect');

    expect(array_column($connect, 'provider'))->toBe($providers);
    foreach ($connect as $link) {
        assertMailboxOAuthRedirectUrl($link['url'], $link['provider'], $this->workspace);
    }
})->with([
    'without a microsoft client' => [null, ['gmail']],
    'with a microsoft client' => ['azure-client', ['gmail', 'azure']],
]);

it('links reconnect to the sign-in of the provider of the mailbox, whatever its state', function (EmailProvider $provider, array $values): void {
    $this->account->update(['provider' => $provider, ...$values]);

    assertMailboxOAuthRedirectUrl(firstMailboxCard()['urls']['reconnect'], $provider->value, $this->workspace);
})->with([
    'gmail' => [EmailProvider::GMAIL, []],
    'microsoft' => [EmailProvider::AZURE, []],
    'a mailbox that may only read' => [EmailProvider::GMAIL, ['capabilities' => ['email' => true, 'send' => false, 'calendar' => false]]],
    'a mailbox with a sync error' => [EmailProvider::GMAIL, ['status' => EmailAccountStatus::ERROR, 'last_error' => 'Boom']],
    'a mailbox that lost its access' => [EmailProvider::GMAIL, ['status' => EmailAccountStatus::REAUTH_REQUIRED]],
]);

it('revokes the google grant and clears the stored tokens on disconnect', function (): void {
    Http::fake(['https://oauth2.googleapis.com/revoke' => Http::response()]);
    $this->account->update(['provider' => EmailProvider::GMAIL, 'refresh_token' => 'refresh-to-revoke']);

    disconnectMailbox($this->account);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://oauth2.googleapis.com/revoke'
        && $request->isForm()
        && $request['token'] === 'refresh-to-revoke');

    expect(ConnectedAccount::withTrashed()->findOrFail($this->account->id))
        ->trashed()->toBeTrue()
        ->access_token->toBeNull()
        ->refresh_token->toBeNull()
        ->token_expires_at->toBeNull();
});

it('still disconnects when google fails to revoke the grant', function (): void {
    Http::fake(['https://oauth2.googleapis.com/revoke' => Http::response(status: 500)]);
    $this->account->update(['provider' => EmailProvider::GMAIL, 'refresh_token' => 'refresh-to-revoke']);

    disconnectMailbox($this->account);

    expect(ConnectedAccount::withTrashed()->findOrFail($this->account->id))
        ->trashed()->toBeTrue()
        ->refresh_token->toBeNull();
});

it('still disconnects when the google revoke times out', function (): void {
    Http::fake(fn (): never => throw new ConnectionException('Connection timed out'));
    Log::spy();
    $this->account->update(['provider' => EmailProvider::GMAIL, 'refresh_token' => 'refresh-to-revoke']);

    disconnectMailbox($this->account);

    expect(ConnectedAccount::withTrashed()->findOrFail($this->account->id))
        ->trashed()->toBeTrue()
        ->refresh_token->toBeNull();

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => ($context['connected_account_id'] ?? null) === $this->account->id)->once();
});

it('keeps the google grant when the same mailbox is still connected in another workspace', function (): void {
    Http::fake();
    $this->account->update(['provider' => EmailProvider::GMAIL, 'provider_account_id' => 'google-user-1', 'refresh_token' => 'shared-refresh']);

    $otherWorkspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $sibling = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $otherWorkspace->id,
        'user_id' => $this->user->id,
        'provider' => EmailProvider::GMAIL,
        'provider_account_id' => 'google-user-1',
        'email_address' => $this->account->email_address,
        'refresh_token' => 'shared-refresh',
    ]));

    disconnectMailbox($this->account);

    Http::assertNothingSent();
    expect($sibling->fresh()->refresh_token)->toBe('shared-refresh');
});

it('clears microsoft tokens on disconnect without calling a revoke endpoint', function (): void {
    Http::fake();
    $this->account->update(['provider' => EmailProvider::AZURE, 'refresh_token' => 'graph-refresh']);

    disconnectMailbox($this->account);

    Http::assertNothingSent();
    expect(ConnectedAccount::withTrashed()->findOrFail($this->account->id)->refresh_token)->toBeNull();
});

it('deletes the signatures of a mailbox it disconnects and lists the mailbox no more', function (): void {
    Http::fake(['https://oauth2.googleapis.com/revoke' => Http::response()]);
    $signature = EmailSignature::withoutEvents(fn () => EmailSignature::factory()->create([
        'connected_account_id' => $this->account->id,
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));

    disconnectMailbox($this->account);

    $this->assertSoftDeleted(ConnectedAccount::class, ['id' => $this->account->id]);
    $this->assertDatabaseMissing(EmailSignature::class, ['id' => $signature->id]);
    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->has('mailboxes', 0));
});

it('reads the mailboxes with as many queries for three mailboxes as for one', function (): void {
    $reads = function (int $count): int {
        DB::flushQueryLog();
        $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->has('mailboxes', $count));

        return count(DB::getQueryLog());
    };
    DB::enableQueryLog();
    $reads(1);
    $one = $reads(1);

    ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->count(2)->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));

    expect($reads(3))->toBe($one);
});

it('makes no disconnected mailbox the default one', function (): void {
    ConnectedAccount::withoutEvents(fn () => $this->account->delete());

    $this->putJson("{$this->frame}/mailboxes/{$this->account->getKey()}/default")->assertNotFound();

    expect(ConnectedAccount::withTrashed()->findOrFail($this->account->id)->is_default)->toBeFalse();
});

it('names what a mailbox can do and warns when it may not send', function (): void {
    $this->account->update(['sync_cursor' => 'done', 'capabilities' => ['email' => true, 'send' => false, 'calendar' => false]]);

    expect(firstMailboxCard())
        ->capabilities->toBe($this->account->fresh()->capabilitiesLabel())->toContain(__('filament/pages/email-accounts.capabilities.email'))
        ->cannotSend->toBe(__('filament/emails/composer.grant_send.heading', ['email' => $this->account->email_address]).' '.__('filament/emails/composer.grant_send.description'))
        ->status->label->toBe(__('filament/pages/email-accounts.in_sync'));
});

it('shows a mailbox as syncing again after it is reconnected', function (): void {
    Bus::fake();
    $this->account->update(['sync_cursor' => 'mail-cursor', 'history_import_batch_id' => 'batch-before-reconnect', 'status' => EmailAccountStatus::ACTIVE]);

    resolve(ConnectAccountAction::class)->execute(new ConnectAccountData(
        userId: (string) $this->user->getKey(),
        workspaceId: (string) $this->workspace->getKey(),
        provider: $this->account->provider->value,
        emailAddress: $this->account->email_address,
        displayName: $this->account->display_name,
        providerAccountId: $this->account->provider_account_id,
        accessToken: 'new-access',
        refreshToken: 'new-refresh',
        tokenExpiresAt: now()->addHour(),
        hasCalendar: $this->account->hasCalendar(),
        hasSend: $this->account->hasSend(),
    ));

    expect(firstMailboxCard()['progress'])->not->toBeNull();
});

it('shows no syncing while new mail or meetings come in after the first import', function (string $kind): void {
    $this->account->update(['sync_cursor' => 'done', 'calendar_sync_cursor' => 'done', 'last_synced_at' => now(), 'capabilities' => ['email' => true, 'calendar' => true]]);

    $kind === 'email' ? MailboxSyncTracker::markEmailStarted($this->account) : MailboxSyncTracker::markCalendarStarted($this->account);

    expect(firstMailboxCard())
        ->progress->toBeNull()
        ->status->label->toBe(__('filament/pages/email-accounts.in_sync'));
})->with(['email', 'calendar']);

it('says how a mailbox is doing from the error it stored', function (array $values, string $label, ?string $hint): void {
    $this->account->update(['sync_cursor' => 'mail-cursor', 'last_synced_at' => null, ...$values]);

    $card = firstMailboxCard();

    expect($card['status']['label'])->toBe($label)
        ->and($card['status']['hint'])->toBe($hint)
        ->and(json_encode($card))->not->toContain('UNAUTHENTICATED', SyncErrorReason::GoogleMailDisabled->value);
})->with([
    'mail it could not store' => fn (): array => [['last_error' => '3 email(s) could not be stored during sync.'], __('filament/pages/email-accounts.sync_error.badge'), null],
    'gmail switched off' => fn (): array => [['status' => EmailAccountStatus::ERROR, 'last_error' => SyncErrorReason::GoogleMailDisabled->value], __('filament/pages/email-accounts.sync_error.badge'), SyncErrorReason::GoogleMailDisabled->getLabel()],
    'a rejected token' => fn (): array => [['status' => EmailAccountStatus::REAUTH_REQUIRED, 'last_error' => '{"error":{"code":401,"message":"Request had invalid authentication credentials.","status":"UNAUTHENTICATED"}}'], EmailAccountStatus::REAUTH_REQUIRED->getLabel(), null],
]);

it('stays in sync after the history import could not store some mail', function (?string $error): void {
    $batch = resolve(MailboxHistoryImportService::class)->startBatch($this->account);
    $this->account->update(['sync_cursor' => 'history-done', 'history_import_batch_id' => $batch->id, 'last_error' => $error]);
    DB::table('job_batches')->where('id', $batch->id)->update(['total_jobs' => 5, 'pending_jobs' => 0, 'failed_jobs' => 2, 'failed_job_ids' => json_encode(['failed-1', 'failed-2']), 'finished_at' => now()->getTimestamp()]);

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('mailboxes.0.status.label', __('filament/pages/email-accounts.in_sync'))
        ->where('mailboxes.0.urls', fn (Collection $urls): bool => $urls->keys()->all() === ['settings', 'reconnect']));
})->with([
    'without an error' => [null],
    'with the error of one message' => ['This message could not be stored after several tries.'],
]);
