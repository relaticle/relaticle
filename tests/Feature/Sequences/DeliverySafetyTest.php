<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\EmailIntegration\Actions\ConfirmInboundCheck;
use Relaticle\EmailIntegration\Actions\ConnectAccountAction;
use Relaticle\EmailIntegration\Actions\DisconnectConnectedAccountAction;
use Relaticle\EmailIntegration\Actions\StartMailboxHistoryImportAction;
use Relaticle\EmailIntegration\Actions\StoreEmailAction;
use Relaticle\EmailIntegration\Actions\UpdateConnectedAccountSettingsAction;
use Relaticle\EmailIntegration\Data\ConnectAccountData;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Enums\MailboxImportPass;
use Relaticle\EmailIntegration\Exceptions\MailHistoryExpired;
use Relaticle\EmailIntegration\Jobs\IncrementalEmailSyncJob;
use Relaticle\EmailIntegration\Jobs\InitialEmailSyncJob;
use Relaticle\EmailIntegration\Jobs\RelinkMailboxHistoryJob;
use Relaticle\EmailIntegration\Jobs\SendEmailJob;
use Relaticle\EmailIntegration\Jobs\StoreEmailJob;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceInterface;
use Relaticle\EmailIntegration\Services\InboundCoverage;
use Relaticle\Sequences\Actions\AddSuppression;
use Relaticle\Sequences\Actions\CheckDelivery;
use Relaticle\Sequences\Actions\LiftSuppression;
use Relaticle\Sequences\Actions\OptOutRun;
use Relaticle\Sequences\Actions\ProcessDeliveryReport;
use Relaticle\Sequences\Actions\SuppressAddress;
use Relaticle\Sequences\Data\ReplyDetection;
use Relaticle\Sequences\Http\Controllers\UnsubscribeController;
use Relaticle\Sequences\Http\UnsubscribeLink;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\DeliveryQuery;

mutates(CheckDelivery::class, SuppressAddress::class, AddSuppression::class, LiftSuppression::class, OptOutRun::class, ProcessDeliveryReport::class,
    DeliveryQuery::class, ReplyDetection::class, UnsubscribeController::class, UnsubscribeLink::class, InboundCoverage::class, ConfirmInboundCheck::class);

beforeEach(sequenceDeliverySafetyFixture());

it('holds on a fresh failed batch', function (): void {
    Bus::fake();
    ($this->publish)();
    ($this->activate)();
    ($this->consent)($this->account);
    $this->travel(3)->minutes();

    syncDeltaOf($this->account, ['M1', 'M2']);
    failStoringMessage($this->account, 'M2', syncs: 1);
    completeIncrementalEmailBatch(failedJobs: 1);

    $mailbox = $this->account->refresh();
    expect($mailbox->last_synced_at->equalTo(now()))->toBeTrue()
        ->and($mailbox->inbound_covered_at->toDateTimeString())->toBe('2027-01-04 09:00:00');
    $preview = ($this->preview)($this->renewal);
    expect($preview->disposition())->toBe('review')
        ->and($preview->reasons)->toBe([__('sequences::authority.sync_failed_items')]);
    ($this->dialog)($this->renewal)->call('start');
    expect(Enrollment::query()->count())->toBe(0);

    $this->travel(5)->minutes();
    syncDeltaOf($this->account, ['M3']);
    completeIncrementalEmailBatch();
    expect(($this->preview)($this->renewal)->reasons)->toBe([__('sequences::authority.sync_failed_items')]);

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('fetchMessage')->with('M2')->andReturn(($this->mail)('thread-other', EmailDirection::INBOUND, ['id' => 'M2', 'from' => 'someone@elsewhere.test']));
    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);
    (new StoreEmailJob($this->account->refresh(), 'M2'))->handle($factory, resolve(StoreEmailAction::class));

    $recovered = ($this->preview)($this->renewal);
    expect($recovered->reasons)->toBe([])
        ->and($recovered->disposition())->toBe('start');
    expect(($this->enroll)($this->renewal)->run->state)->toBe('waiting');
});

it('shows a reply waiting for the owner as the reason a new start needs review', function (): void {
    $first = ($this->ready)(($this->steps)(['manual', 'auto']));
    ($this->linked)($first, 'thread-renewal', ['sent_at' => now()->subMinute()]);
    ($this->store)(($this->mail)('thread-renewal', EmailDirection::INBOUND, ['automatic' => FetchedEmailData::AUTOMATIC_REPLY, 'subject' => 'Out of office']));
    expect(($this->run)($first)['progress'])->toBe('match_needed');

    $preview = ($this->preview)($this->expansion);

    expect($preview->disposition())->toBe('review')
        ->and($preview->reasons)->toBe([__('sequences::authority.reply_check')]);
    ($this->dialog)($this->expansion)->call('start');
    expect(Enrollment::query()->count())->toBe(1);
});

it('lets a step through while coverage is under ten minutes old and waits from ten minutes on', function (int $seconds, string $wait, int $queued): void {
    $enrollment = ($this->ready)();
    $before = ($this->effects)();
    $this->account->update(['inbound_covered_at' => now()->subSeconds($seconds)]);

    ($this->due)();

    $run = ($this->run)($enrollment);
    expect([$run['automation'], $run['wait'], $run['row']->state])->toBe([null, $wait, 'waiting'])
        ->and(DB::table('emails')->where('status', EmailStatus::QUEUED)->count())->toBe($queued)
        ->and(($this->effects)() === $before)->toBe($queued === 0);
})->with([
    '9 minutes 59 seconds' => [599, 'outbox', 1],
    '10 minutes' => [600, 'sync_stale', 0],
]);

it('rechecks a waiting step once a minute and writes nothing until the mailbox has synced', function (): void {
    $enrollment = ($this->ready)();
    $this->account->update(['inbound_covered_at' => now()->subMinutes(30)]);
    $before = ($this->effects)();

    ($this->due)();
    $first = ($this->run)($enrollment)['row'];
    ($this->due)();
    $this->travel(59)->seconds();
    ($this->due)();
    expect(($this->run)($enrollment)['row'])->toEqual($first)
        ->and($first->wake_at)->toBe('2027-01-04 09:01:00');

    $this->travel(1)->seconds();
    ($this->due)();
    $second = ($this->run)($enrollment);
    expect($second['row']->wake_at)->toBe('2027-01-04 09:02:00')
        ->and([$second['row']->state, $second['progress'], $second['wait']])->toBe(['waiting', 'waiting', 'sync_stale'])
        ->and(($this->effects)())->toBe($before);
    ($this->recipients)($enrollment)->assertSee(__('sequences::authority.wait_sync_stale'));

    ($this->sync)($this->account);
    $this->travel(1)->minutes();
    ($this->due)();

    expect(($this->progress)($enrollment))->toBe('queued')
        ->and(DB::table('sequence_run_events')->where('reason', 'blocked')->count())->toBe(0)
        ->and(DB::table('emails')->where('status', EmailStatus::QUEUED)->count())->toBe(1);
});

it('holds an unattended step on each known gap with its own reason and releases it after recovery', function (string $gap, string $reason, string $recovery): void {
    Bus::fake([StoreEmailJob::class]);
    $enrollment = ($this->ready)();
    $before = ($this->effects)();

    match ($gap) {
        'given up' => (function (): void {
            failStoringMessage($this->account, 'POISON', syncs: 3);
            $this->travel(25)->hours();
            syncDeltaOf($this->account, ['POISON'], to: 'old-cursor');
        })->call($this),
        'incoming off' => resolve(UpdateConnectedAccountSettingsAction::class)->execute($this->account, ['sync_inbox' => false, 'sync_sent' => true]),
        'was off' => (function (): void {
            resolve(UpdateConnectedAccountSettingsAction::class)->execute($this->account, ['sync_inbox' => false, 'sync_sent' => true]);
            resolve(UpdateConnectedAccountSettingsAction::class)->execute($this->account->refresh(), ['sync_inbox' => true, 'sync_sent' => true]);
        })->call($this),
        'importing' => $this->account->update(['sync_cursor' => null]),
        'expired history' => $this->account->update(['inbound_gap_reason' => InboundCoverage::HISTORY_EXPIRED, 'inbound_gap_at' => now()]),
    };
    ($this->due)();

    expect(($this->held)($enrollment))->toBe($reason)
        ->and(($this->effects)())->toBe([0, 0, 0, $before[3] + 1])
        ->and(($this->preview)($this->expansion)->reasons)->toContain(__("sequences::authority.$reason"));
    ($this->recipients)($enrollment)->assertSee(__("sequences::authority.$reason"))->assertSeeHtml('data-recovery="'.$recovery.'"');
    expect(($this->again)($enrollment))->toBe($reason);

    match ($recovery) {
        'confirm' => ($this->confirm)()->assertHasNoErrors(),
        'sync_on' => resolve(UpdateConnectedAccountSettingsAction::class)->execute($this->account->refresh(), ['sync_inbox' => true, 'sync_sent' => true]),
        'wait' => $this->account->update(['sync_cursor' => 'old-cursor']),
    };
    if ($gap === 'incoming off') {
        expect(($this->again)($enrollment))->toBe('sync_inbound_was_off');
        ($this->confirm)()->assertHasNoErrors();
    }
    $this->account->refresh()->update(['inbound_covered_at' => now()]);

    expect(($this->again)($enrollment))->toBeNull()
        ->and(($this->progress)($enrollment))->toBe('queued');
    $checked = $this->account->refresh();
    expect($recovery === 'confirm' || $gap === 'incoming off' ? [$checked->inbound_checked_by, $checked->inbound_checked_at?->equalTo(now())] : [null, null])
        ->toBe($recovery === 'confirm' || $gap === 'incoming off' ? [$this->owner->id, true] : [null, null]);
})->with([
    'an item the sync gave up on' => ['given up', 'sync_skipped_items', 'confirm'],
    'incoming sync switched off' => ['incoming off', 'sync_inbound_off', 'sync_on'],
    'incoming sync that was off for a while' => ['was off', 'sync_inbound_was_off', 'confirm'],
    'an import still running' => ['importing', 'sync_importing', 'wait'],
    'an expired history' => ['expired history', 'sync_history_expired', 'confirm'],
]);

it('records a gap when the history expired and holds until the new import has finished and the owner has checked', function (string $provider): void {
    Queue::fake([InitialEmailSyncJob::class, RelinkMailboxHistoryJob::class]);
    $this->account->update(['provider' => $provider]);
    $enrollment = ($this->ready)();
    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('fetchDelta')->andThrow(MailHistoryExpired::forAccount($this->account->id));
    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);

    (new IncrementalEmailSyncJob($this->account->refresh()))->handle($factory);
    ($this->due)();

    expect($this->account->refresh()->sync_cursor)->toBeNull()
        ->and(($this->held)($enrollment))->toBe('sync_importing');

    if ($provider === 'azure') {
        ($this->listing)(null, null, 'fresh-cursor', pass: MailboxImportPass::Recent);
        $this->travel(5)->minutes();
        syncDeltaOf($this->account->refresh(), [], 'fresh-cursor', 'fresh-cursor');
        expect(($this->again)($enrollment))->toBe('sync_importing');
    }
    ($this->listing)(null, null, 'fresh-cursor');
    $this->travel(5)->minutes();
    syncDeltaOf($this->account->refresh(), [], 'fresh-cursor', 'next-cursor');

    expect(($this->again)($enrollment))->toBe('sync_history_expired');
    ($this->confirm)()->assertHasNoErrors();
    expect(($this->again)($enrollment))->toBeNull()
        ->and(($this->progress)($enrollment))->toBe('queued');
})->with(['gmail', 'azure']);

it('keeps a restarted import closed until it has finished and the owner has checked the mailbox', function (string $restart): void {
    Queue::fake([InitialEmailSyncJob::class, RelinkMailboxHistoryJob::class, StoreEmailJob::class]);
    $enrollment = ($this->ready)();
    $covered = $this->account->refresh()->inbound_covered_at->toDateTimeString();
    $connect = fn (): ConnectedAccount => resolve(ConnectAccountAction::class)->execute(new ConnectAccountData(
        userId: $this->owner->id, workspaceId: $this->workspace->id, provider: $this->account->provider->value, emailAddress: $this->account->email_address,
        displayName: null, providerAccountId: $this->account->provider_account_id, accessToken: 'fresh-token', refreshToken: null,
        tokenExpiresAt: now()->addHour(), hasCalendar: false, hasSend: true,
    ));

    if ($restart === 'a reconnect') {
        $this->account->update(['status' => EmailAccountStatus::REAUTH_REQUIRED]);
        ($this->due)();
        expect(($this->held)($enrollment))->toBe('mailbox');
        $this->travel(20)->minutes();
        $connect();
        expect(($this->again)($enrollment))->toBe('sync_importing');
    } elseif ($restart === 'a restore after a disconnect') {
        Http::fake(['oauth2.googleapis.com/*' => Http::response()]);
        resolve(DisconnectConnectedAccountAction::class)->execute($this->account->refresh());
        ($this->due)();
        expect(($this->held)($enrollment))->toBe('mailbox');
        $this->travel(20)->minutes();
        expect($connect()->trashed())->toBeFalse()
            ->and(($this->again)($enrollment))->toBe('sync_importing');
    } else {
        resolve(StartMailboxHistoryImportAction::class)->execute($this->account->refresh());
        ($this->due)();
        expect(($this->held)($enrollment))->toBe('sync_importing');
    }

    ($this->listing)(null, 'page-2', 'history-1', ['OLD1']);
    expect($this->account->refresh()->sync_cursor)->toBe('history-1');
    $this->travel(5)->minutes();
    syncDeltaOf($this->account->refresh(), [], 'history-1', 'history-2');
    expect($this->account->refresh()->inbound_covered_at->toDateTimeString())->toBe($covered)
        ->and($this->account->sync_cursor)->toBe('history-2')
        ->and(($this->again)($enrollment))->toBe('sync_importing');

    ($this->listing)('page-2', null, null);
    expect(($this->again)($enrollment))->toBe('sync_importing');
    Bus::findBatch($this->account->refresh()->history_import_batch_id)->recordSuccessfulJob('old-1');
    $this->travel(5)->minutes();
    syncDeltaOf($this->account->refresh(), [], 'history-2', 'history-3');

    expect($this->account->refresh()->isEmailHistoryImportRunning())->toBeFalse()
        ->and(($this->again)($enrollment))->toBe('sync_history_expired')
        ->and(DB::table('emails')->count())->toBe(0);
    ($this->confirm)()->assertHasNoErrors();
    expect(($this->again)($enrollment))->toBeNull()
        ->and(($this->progress)($enrollment))->toBe('queued');
})->with(['a reconnect', 'a restore after a disconnect', 'a new import of the history']);

it('opens a first import by itself once it has finished, because no synced period was abandoned', function (): void {
    Queue::fake([InitialEmailSyncJob::class, RelinkMailboxHistoryJob::class, StoreEmailJob::class]);
    $enrollment = ($this->ready)();
    $this->account->update(['sync_cursor' => null, 'inbound_covered_at' => null]);

    resolve(StartMailboxHistoryImportAction::class)->execute($this->account->refresh());
    ($this->listing)(null, 'page-2', 'history-1', ['OLD1']);
    syncDeltaOf($this->account->refresh(), [], 'history-1', 'history-2');
    ($this->due)();
    expect($this->account->refresh()->inbound_covered_at)->toBeNull()
        ->and(($this->held)($enrollment))->toBe('sync_importing');

    ($this->listing)('page-2', null, null);
    Bus::findBatch($this->account->refresh()->history_import_batch_id)->recordSuccessfulJob('old-1');
    ($this->retry)($enrollment)->assertHasNoErrors();
    ($this->due)();
    expect($this->account->refresh()->inbound_gap_reason)->toBeNull()
        ->and(($this->run)($enrollment)['wait'])->toBe('sync_stale');

    syncDeltaOf($this->account->refresh(), [], 'history-2', 'history-3');
    $this->travel(1)->minutes();
    ($this->due)();
    expect(($this->progress)($enrollment))->toBe('queued');
});

it('refuses a mailbox confirmation when the gap changed after the owner saw it, and shows the gap as it is now', function (): void {
    ($this->publish)();
    ($this->activate)();
    failStoringMessage($this->account, 'M2', syncs: 1);
    $editor = ($this->editor)();
    $seen = ($this->seen)();

    failStoringMessage($this->account->refresh(), 'M7', syncs: 1);
    $editor->call('confirmMailbox', $this->account->id, $seen)
        ->assertHasErrors("mailbox.{$this->account->id}")
        ->assertNotified(__('sequences::authority.gap_changed'))->assertSeeHtml('data-confirm-mailbox');

    $mailbox = $this->account->refresh();
    expect([$mailbox->inbound_gap_reason, $mailbox->inbound_gap_items, $mailbox->inbound_checked_by, $mailbox->inbound_checked_items])
        ->toBe([InboundCoverage::FAILED_ITEMS, ['M2', 'M7'], null, null])
        ->and(($this->seen)())->not->toBe($seen);

    ($this->confirm)()->assertHasNoErrors();
    $mailbox = $this->account->refresh();
    expect([$mailbox->inbound_gap_reason, $mailbox->inbound_checked_items])->toBe([null, ['M2', 'M7']]);
});

it('refuses a mailbox confirmation when another reason replaced the one the owner saw', function (): void {
    ($this->publish)();
    ($this->activate)();
    failStoringMessage($this->account, 'M2', syncs: 1);
    $seen = ($this->seen)();

    resolve(UpdateConnectedAccountSettingsAction::class)->execute($this->account->refresh(), ['sync_inbox' => false, 'sync_sent' => true]);
    resolve(UpdateConnectedAccountSettingsAction::class)->execute($this->account->refresh(), ['sync_inbox' => true, 'sync_sent' => true]);
    ($this->editor)()->call('confirmMailbox', $this->account->id, $seen)->assertHasErrors("mailbox.{$this->account->id}");

    expect($this->account->refresh()->inbound_gap_reason)->toBe(InboundCoverage::INBOUND_WAS_OFF);
});

it('refuses a mailbox confirmation when one more item was skipped after a full list was shown', function (): void {
    ($this->publish)();
    ($this->activate)();
    $this->account->forceFill([
        'inbound_gap_reason' => InboundCoverage::SKIPPED_ITEMS, 'inbound_gap_at' => now(),
        'inbound_gap_items' => array_map(static fn (int $number): string => "M$number", range(1, 200)),
    ])->save();
    $seen = ($this->seen)();

    failStoringMessage($this->account->refresh(), 'M201', syncs: 1);
    ($this->editor)()->call('confirmMailbox', $this->account->id, $seen)->assertHasErrors("mailbox.{$this->account->id}");

    $mailbox = $this->account->refresh();
    expect($mailbox->inbound_gap_items)->toHaveCount(200)->toContain('M201')
        ->and([$mailbox->inbound_gap_reason, $mailbox->inbound_checked_by])->toBe([InboundCoverage::SKIPPED_ITEMS, null]);
});

it('keeps an import closed, and refuses a confirmation, after the cache lost its mark while pages are still being listed', function (): void {
    Queue::fake([InitialEmailSyncJob::class, RelinkMailboxHistoryJob::class, StoreEmailJob::class]);
    $enrollment = ($this->ready)();
    resolve(StartMailboxHistoryImportAction::class)->execute($this->account->refresh());
    ($this->due)();
    expect(($this->held)($enrollment))->toBe('sync_importing');
    ($this->listing)(null, 'page-2', 'history-1', ['OLD1']);
    $batch = $this->account->refresh()->history_import_batch_id;
    Bus::findBatch($batch)->recordSuccessfulJob('old-1');
    $mark = 'email-integration:history-import-listing-pending:'.$batch;
    expect(Cache::has($mark))->toBeTrue();

    Cache::forget($mark);
    ($this->listing)('page-2', 'page-3', null);

    expect($this->account->refresh()->isEmailHistoryImportRunning())->toBeTrue()
        ->and(($this->again)($enrollment))->toBe('sync_importing');
    ($this->confirm)()->assertHasErrors("mailbox.{$this->account->id}");
    expect($this->account->refresh()->inbound_gap_reason)->toBe(InboundCoverage::HISTORY_EXPIRED);
});

it('holds the step when the chosen mailbox stops sending, and nothing leaves from the default mailbox', function (string $moment): void {
    Bus::fake([SendEmailJob::class]);
    [$enrollment, $chosen] = ($this->readyFrom)($this->owner, ['email_address' => 'sales@acme.test', 'is_default' => false]);
    if ($moment === 'after it was queued') {
        ($this->due)();
        expect(DB::table('emails')->sole())->connected_account_id->toBe($chosen->id)->status->toBe(EmailStatus::QUEUED->value);
    }

    $chosen->update(['status' => EmailAccountStatus::REAUTH_REQUIRED]);
    $this->artisan('email:dispatch-outbox')->assertSuccessful();
    if ($moment === 'after it was queued') {
        expect(($this->held)($enrollment))->toBe('send_failed');
        ($this->retry)($enrollment)->assertHasNoErrors();
    }
    $this->travel(16)->minutes();
    $this->account->update(['last_synced_at' => now(), 'inbound_covered_at' => now()]);
    ($this->due)();

    expect(($this->held)($enrollment))->toBe('mailbox')
        ->and(DB::table('emails')->where('connected_account_id', $this->account->id)->count())->toBe(0)
        ->and(DB::table('emails')->whereIn('status', [EmailStatus::QUEUED->value, EmailStatus::SENDING->value])->count())->toBe(0);
    Bus::assertNotDispatched(SendEmailJob::class);

    $chosen->update(['status' => EmailAccountStatus::ACTIVE, 'last_synced_at' => now(), 'inbound_covered_at' => now()]);
    expect(($this->again)($enrollment))->toBeNull()
        ->and(DB::table('emails')->where('status', EmailStatus::QUEUED->value)->pluck('connected_account_id')->all())->toBe([$chosen->id]);
})->with(['before it was queued', 'after it was queued']);

it('makes the teammate whose mailbox was chosen the owner of the run, only after they allowed it', function (): void {
    $teammate = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');
    $mailbox = ($this->mailbox)($teammate);
    ($this->publish)();
    ($this->activate)();
    ($this->consent)($this->account);
    $start = fn (): Testable => ($this->dialog)($this->renewal)->set("rows.{$this->renewal->id}.mailboxId", $mailbox->id);

    expect($start()->viewData('previews')[$this->renewal->id])->reasons->toBe([__('sequences::authority.consent')])
        ->owner->id->toBe($teammate->id);
    $start()->call('start');
    expect(Enrollment::query()->count())->toBe(0);

    ($this->as)($teammate);
    ($this->consent)($mailbox);
    ($this->as)($this->owner);
    $start()->call('start')->assertHasNoErrors();
    ($this->due)();

    $enrollment = Enrollment::query()->sole();
    expect([$enrollment->owner_id, $enrollment->connected_account_id])->toBe([$teammate->id, $mailbox->id])
        ->and(DB::table('emails')->sole())->connected_account_id->toBe($mailbox->id)->user_id->toBe($teammate->id);
});

it('refuses to start from a mailbox that is not one of this workspace', function (string $whose): void {
    ($this->publish)();
    ($this->activate)();
    ($this->consent)($this->account);
    $mailbox = match ($whose) {
        'another workspace' => ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create()),
        'a removed mailbox' => tap(($this->mailbox)($this->owner, ['email_address' => 'old@acme.test', 'is_default' => false]))->delete(),
        'a mailbox that only receives' => ($this->mailbox)($this->owner, ['email_address' => 'in@acme.test', 'is_default' => false, 'capabilities' => ['email' => true, 'send' => false]]),
    };

    $dialog = ($this->dialog)($this->renewal)->set("rows.{$this->renewal->id}.mailboxId", $mailbox->id);

    expect($dialog->viewData('previews')[$this->renewal->id]->disposition())->toBe('review');
    $dialog->call('start');
    expect(Enrollment::query()->count())->toBe(0);
})->with(['another workspace', 'a removed mailbox', 'a mailbox that only receives']);
