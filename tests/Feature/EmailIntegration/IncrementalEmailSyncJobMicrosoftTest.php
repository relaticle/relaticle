<?php

declare(strict_types=1);

use App\Models\User;
use Google\Service\Exception as GoogleServiceException;
use Illuminate\Bus\PendingBatch;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Testing\Fakes\BatchFake;
use Laravel\SerializableClosure\SerializableClosure;
use Relaticle\EmailIntegration\Actions\ConfirmInboundCheck;
use Relaticle\EmailIntegration\Actions\StoreEmailAction;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Data\MailDeltaResult;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Exceptions\InboundGapChanged;
use Relaticle\EmailIntegration\Exceptions\MailHistoryExpired;
use Relaticle\EmailIntegration\Jobs\IncrementalEmailSyncJob;
use Relaticle\EmailIntegration\Jobs\InitialEmailSyncJob;
use Relaticle\EmailIntegration\Jobs\RelinkMailboxHistoryJob;
use Relaticle\EmailIntegration\Jobs\StoreEmailJob;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailRead;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceInterface;
use Relaticle\EmailIntegration\Services\InboundCoverage;
use Relaticle\EmailIntegration\Services\MailboxHistoryImportService;
use Relaticle\EmailIntegration\Services\ProviderRateLimit;
use Relaticle\EmailIntegration\Services\SyncItemFailures;

mutates(IncrementalEmailSyncJob::class, StoreEmailJob::class, SyncItemFailures::class);

/**
 * @param  array<string, mixed>  $deltaOverrides
 */
function runIncrementalSync(ConnectedAccount $account, array $deltaOverrides): void
{
    Queue::fake();

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('fetchDelta')->andReturn(new MailDeltaResult(
        messageIds: $deltaOverrides['messageIds'] ?? collect([]),
        readMessageIds: $deltaOverrides['readMessageIds'] ?? collect([]),
        newCursor: 'next-cursor',
        unreadMessageIds: $deltaOverrides['unreadMessageIds'] ?? null,
    ));

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);
    app()->instance(MailServiceFactoryInterface::class, $factory);

    (new IncrementalEmailSyncJob($account))->handle($factory);
}

function syncableAccount(): ConnectedAccount
{
    $user = User::factory()->withWorkspace()->create();

    return ConnectedAccount::factory()
        ->azure()
        ->for($user)
        ->create([
            'workspace_id' => $user->currentWorkspace->getKey(),
            'access_token' => 'a',
            'refresh_token' => 'r',
            'token_expires_at' => now()->addHour(),
            'sync_cursor' => 'old-cursor',
            'status' => EmailAccountStatus::ACTIVE,
            'capabilities' => ['email' => true, 'calendar' => false],
        ]);
}

it('batches StoreEmailJob for new Microsoft messages and defers the cursor to the batch callback', function (): void {
    Bus::fake();

    $user = User::factory()->withWorkspace()->create();
    $account = ConnectedAccount::factory()
        ->azure()
        ->for($user)
        ->create([
            'workspace_id' => $user->currentWorkspace->getKey(),
            'access_token' => 'a',
            'refresh_token' => 'r',
            'token_expires_at' => now()->addHour(),
            'sync_cursor' => 'old-cursor',
            'status' => EmailAccountStatus::ACTIVE,
            'capabilities' => ['email' => true, 'calendar' => false],
        ]);

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('fetchDelta')->with('old-cursor')->andReturn(new MailDeltaResult(
        messageIds: collect(['M1', 'M2']),
        readMessageIds: collect([]),
        newCursor: 'new-cursor',
    ));

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->with(Mockery::on(fn (ConnectedAccount $a): bool => $a->is($account)))->andReturn($service);
    $this->app->instance(MailServiceFactoryInterface::class, $factory);

    (new IncrementalEmailSyncJob($account))->handle($factory);

    Bus::assertBatched(fn (PendingBatch $batch): bool => $batch->jobs->count() === 2
        && $batch->jobs->every(fn (object $job): bool => $job instanceof StoreEmailJob));

    // The cursor must NOT advance until the batch's then() callback runs — otherwise an
    // unstored message is skipped forever.
    expect($account->refresh()->sync_cursor)->toBe('old-cursor');
});

it('advances the cursor after the store batch completes', function (): void {
    Bus::fake();

    $account = syncableAccount();

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('fetchDelta')->with('old-cursor')->andReturn(new MailDeltaResult(
        messageIds: collect(['M1']),
        readMessageIds: collect([]),
        newCursor: 'new-cursor',
    ));

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);
    $this->app->instance(MailServiceFactoryInterface::class, $factory);

    (new IncrementalEmailSyncJob($account))->handle($factory);

    Bus::assertBatched(function (PendingBatch $batch): bool {
        foreach ($batch->finallyCallbacks() as $callback) {
            $closure = $callback instanceof SerializableClosure ? $callback->getClosure() : $callback;
            $closure(new BatchFake(
                id: 'batch-1',
                name: 'Incremental sync',
                totalJobs: $batch->jobs->count(),
                pendingJobs: 0,
                failedJobs: 0,
                failedJobIds: [],
                options: [],
                createdAt: now()->toImmutable(),
            ));
        }

        return true;
    });

    expect($account->refresh()->sync_cursor)->toBe('new-cursor');
});

it('does not advance the cursor when the store batch fails', function (): void {
    Bus::fake();

    $account = syncableAccount();

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('fetchDelta')->with('old-cursor')->andReturn(new MailDeltaResult(
        messageIds: collect(['M1']),
        readMessageIds: collect([]),
        newCursor: 'new-cursor',
    ));

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);
    $this->app->instance(MailServiceFactoryInterface::class, $factory);

    (new IncrementalEmailSyncJob($account))->handle($factory);

    Bus::assertBatched(function (PendingBatch $batch): bool {
        foreach ($batch->finallyCallbacks() as $callback) {
            $closure = $callback instanceof SerializableClosure ? $callback->getClosure() : $callback;
            $closure(new BatchFake(
                id: 'batch-1',
                name: 'Incremental sync',
                totalJobs: $batch->jobs->count(),
                pendingJobs: 0,
                failedJobs: 1,
                failedJobIds: ['job-1'],
                options: [],
                createdAt: now()->toImmutable(),
            ));
        }

        return true;
    });

    expect($account->refresh()->sync_cursor)->toBe('old-cursor')
        ->and($account->status)->toBe(EmailAccountStatus::ACTIVE)
        ->and($account->last_error)->toContain('1 email(s)');
});

it('keeps a mailbox that failed to store messages eligible for the scheduled sync', function (): void {
    $account = syncableAccount();
    $account->update(['last_error' => '1 email(s) could not be stored during sync.']);

    Bus::fake();

    $this->artisan('email:incremental-sync')->assertSuccessful();

    Bus::assertDispatched(
        IncrementalEmailSyncJob::class,
        fn (IncrementalEmailSyncJob $job): bool => $job->connectedAccount->is($account),
    );
});

it('advances the cursor inline when the delta has no new messages', function (): void {
    Bus::fake();

    $account = syncableAccount();

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('fetchDelta')->andReturn(new MailDeltaResult(
        messageIds: collect([]),
        readMessageIds: collect([]),
        newCursor: 'fresh-cursor',
    ));

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);
    $this->app->instance(MailServiceFactoryInterface::class, $factory);

    (new IncrementalEmailSyncJob($account))->handle($factory);

    Bus::assertNothingBatched();
    expect($account->refresh()->sync_cursor)->toBe('fresh-cursor');
});

it('records the owner read state when the provider marks a message read', function (): void {
    Queue::fake();

    $account = syncableAccount();

    $email = Email::factory()->create([
        'workspace_id' => $account->workspace_id,
        'user_id' => $account->user_id,
        'connected_account_id' => $account->getKey(),
        'provider_message_id' => 'MSG-READ',
    ]);

    runIncrementalSync($account, ['readMessageIds' => collect(['MSG-READ'])]);

    $this->assertDatabaseHas('email_reads', [
        'email_id' => $email->getKey(),
        'user_id' => $account->user_id,
    ]);
});

it('removes the owner read state when the provider marks a message unread', function (): void {
    Queue::fake();

    $account = syncableAccount();

    $email = Email::factory()->create([
        'workspace_id' => $account->workspace_id,
        'user_id' => $account->user_id,
        'connected_account_id' => $account->getKey(),
        'provider_message_id' => 'MSG-UNREAD',
    ]);

    EmailRead::factory()->create([
        'email_id' => $email->getKey(),
        'user_id' => $account->user_id,
    ]);

    runIncrementalSync($account, ['unreadMessageIds' => collect(['MSG-UNREAD'])]);

    $this->assertDatabaseMissing('email_reads', [
        'email_id' => $email->getKey(),
        'user_id' => $account->user_id,
    ]);
});

it('starts a fresh history import batch when mailbox history has expired', function (): void {
    Bus::fake([InitialEmailSyncJob::class, RelinkMailboxHistoryJob::class]);

    $account = syncableAccount();
    $account->update(['history_import_batch_id' => 'stale-batch-id']);

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('fetchDelta')
        ->once()
        ->with('old-cursor')
        ->andThrow(MailHistoryExpired::forAccount((string) $account->getKey()));

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->once()->andReturn($service);

    (new IncrementalEmailSyncJob($account))->handle($factory);

    $account->refresh();

    expect($account->sync_cursor)->toBeNull()
        ->and($account->status)->toBe(EmailAccountStatus::ACTIVE)
        ->and($account->history_import_batch_id)->not->toBe('stale-batch-id')
        ->and($account->history_import_batch_id)->not->toBeNull();

    Bus::assertDispatched(
        InitialEmailSyncJob::class,
        fn (InitialEmailSyncJob $job): bool => $job->connectedAccount->is($account)
            && $job->historyImportBatchId === $account->history_import_batch_id,
    );
});

it('releases instead of failing when the provider rate limits the delta listing', function (): void {
    Queue::fake();
    $account = syncableAccount();

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('fetchDelta')->andThrow(new GoogleServiceException(json_encode([
        'error' => ['code' => 429, 'message' => 'User-rate limit exceeded.', 'errors' => [['reason' => 'rateLimitExceeded']]],
    ], JSON_THROW_ON_ERROR), 429));
    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);

    $queueJob = Mockery::mock(Job::class);
    $queueJob->shouldReceive('release')->once();

    $job = new IncrementalEmailSyncJob($account);
    $job->setJob($queueJob);
    $job->handle($factory);

    expect($account->fresh()?->status)->toBe(EmailAccountStatus::ACTIVE)
        ->and(ProviderRateLimit::remainingSeconds((string) $account->getKey()))->toBeGreaterThan(0);
});

it('skips a message that failed three times over a day and advances the cursor past it', function (): void {
    Bus::fake();
    Log::spy();

    $account = syncableAccount();
    failStoringMessage($account, 'POISON', syncs: 3);
    $this->travel(25)->hours();

    syncDeltaOf($account, ['POISON', 'M2']);

    Bus::assertBatched(fn (PendingBatch $batch): bool => $batch->jobs->pluck('messageId')->all() === ['M2']);

    completeIncrementalEmailBatch();

    expect($account->refresh()->sync_cursor)->toBe('new-cursor');
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => $context['item_ids'] === ['POISON']);
});

it('still retries a message that failed only twice', function (): void {
    Bus::fake();

    $account = syncableAccount();
    failStoringMessage($account, 'FLAKY', syncs: 2);
    $this->travel(25)->hours();

    syncDeltaOf($account, ['FLAKY', 'M2']);

    Bus::assertBatched(fn (PendingBatch $batch): bool => $batch->jobs->pluck('messageId')->all() === ['FLAKY', 'M2']);

    completeIncrementalEmailBatch(failedJobs: 1);

    expect($account->refresh()->sync_cursor)->toBe('old-cursor');
});

it('still retries a message whose failures all came within the last day', function (): void {
    Bus::fake();

    $account = syncableAccount();
    failStoringMessage($account, 'OUTAGE', syncs: 3);
    $this->travel(23)->hours();

    syncDeltaOf($account, ['OUTAGE']);

    Bus::assertBatched(fn (PendingBatch $batch): bool => $batch->jobs->pluck('messageId')->all() === ['OUTAGE']);
});

it('advances the cursor inline when every new message keeps failing', function (): void {
    Bus::fake();

    $account = syncableAccount();
    failStoringMessage($account, 'POISON-1', syncs: 3);
    failStoringMessage($account, 'POISON-2', syncs: 3);
    $this->travel(25)->hours();

    syncDeltaOf($account, ['POISON-1', 'POISON-2']);

    Bus::assertNothingBatched();
    expect($account->refresh()->sync_cursor)->toBe('new-cursor');
});

it('forgets a failed message after a week so a later sync tries it again', function (): void {
    Bus::fake();

    $account = syncableAccount();
    failStoringMessage($account, 'POISON', syncs: 3);

    $this->travel(8)->days();

    syncDeltaOf($account, ['POISON']);

    Bus::assertBatched(fn (PendingBatch $batch): bool => $batch->jobs->pluck('messageId')->all() === ['POISON']);
});

it('advances inbound coverage to the fetch time only when the delta was empty or fully stored', function (string $provider, array $ids, int $failed, string $covered): void {
    Bus::fake();
    $this->travelTo('2027-01-04 09:00:00');
    $account = syncableAccount();
    $account->update(['provider' => $provider, 'inbound_covered_at' => now()->subHour()]);

    syncDeltaOf($account, $ids);
    $this->travel(3)->minutes();
    if ($ids !== []) {
        completeIncrementalEmailBatch(failedJobs: $failed);
    }

    $account->refresh();
    expect($account->inbound_covered_at->toDateTimeString())->toBe($covered)
        ->and($account->last_synced_at->toDateTimeString())->toBe($ids === [] ? '2027-01-04 09:00:00' : '2027-01-04 09:03:00');
})->with(['gmail', 'azure'])->with([
    'an empty delta' => [[], 0, '2027-01-04 09:00:00'],
    'a fully stored batch' => [['M1', 'M2'], 0, '2027-01-04 09:00:00'],
    'a batch with a failed item' => [['M1', 'M2'], 1, '2027-01-04 08:00:00'],
]);

it('never moves inbound coverage back when an older fetch settles last', function (): void {
    Bus::fake();
    $this->travelTo('2027-01-04 09:00:00');
    $account = syncableAccount();

    syncDeltaOf($account, ['M1']);
    $account->update(['inbound_covered_at' => '2027-01-04 09:05:00']);
    completeIncrementalEmailBatch();

    expect($account->refresh()->inbound_covered_at->toDateTimeString())->toBe('2027-01-04 09:05:00');
});

it('records a known gap for an item it gives up on and for an expired history', function (): void {
    Bus::fake([InitialEmailSyncJob::class, RelinkMailboxHistoryJob::class, StoreEmailJob::class]);
    $this->travelTo('2027-01-04 09:00:00');
    $account = syncableAccount();
    failStoringMessage($account, 'POISON', syncs: 3);
    $account->update(['inbound_gap_reason' => null, 'inbound_gap_at' => null, 'inbound_gap_items' => null]);
    $this->travel(25)->hours();

    syncDeltaOf($account, ['POISON']);

    $account->refresh();
    expect([$account->inbound_gap_reason, $account->inbound_gap_items, $account->sync_cursor])->toBe(['skipped_items', ['POISON'], 'new-cursor']);

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('fetchDelta')->andThrow(MailHistoryExpired::forAccount((string) $account->getKey()));
    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);
    (new IncrementalEmailSyncJob($account))->handle($factory);

    $account->refresh();
    expect([$account->inbound_gap_reason, $account->inbound_gap_at->toDateTimeString(), $account->sync_cursor])
        ->toBe(['history_expired', '2027-01-05 10:00:00', null]);
});

it('keeps a confirmed failing item from holding coverage back or opening the gap again', function (): void {
    Bus::fake();
    $this->travelTo('2027-01-04 09:00:00');
    $account = syncableAccount();
    failStoringMessage($account, 'FLAKY', syncs: 1);
    resolve(ConfirmInboundCheck::class)->execute($account->user->forceFill(['current_workspace_id' => $account->workspace_id]), (string) $account->getKey(), InboundCoverage::state($account)->seen);

    $this->travel(5)->minutes();
    syncDeltaOf($account, ['FLAKY', 'M2']);
    failStoringMessage($account, 'FLAKY', syncs: 1);
    Email::factory()->create(['connected_account_id' => $account->getKey(), 'workspace_id' => $account->workspace_id, 'provider_message_id' => 'M2']);
    completeIncrementalEmailBatch(failedJobs: 1);

    $account->refresh();
    expect([$account->inbound_gap_reason, $account->inbound_checked_by, $account->inbound_checked_items])->toBe([null, $account->user_id, ['FLAKY']])
        ->and($account->inbound_covered_at->toDateTimeString())->toBe('2027-01-04 09:05:00')
        ->and($account->sync_cursor)->toBe('old-cursor');
});

it('moves coverage past a confirmed failing item when the rest of the batch is mail it leaves out', function (array $message): void {
    Bus::fake();
    $this->travelTo('2027-01-04 09:00:00');
    $account = syncableAccount();
    $account->update(['sync_sent' => false]);
    failStoringMessage($account, 'FLAKY', syncs: 1);
    resolve(ConfirmInboundCheck::class)->execute($account->user->forceFill(['current_workspace_id' => $account->workspace_id]), (string) $account->getKey(), InboundCoverage::state($account)->seen);

    $this->travel(5)->minutes();
    syncDeltaOf($account, ['FLAKY', 'M2']);
    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('fetchMessage')->with('M2')->andReturn(new FetchedEmailData(...[
        'providerMessageId' => 'M2', 'rfcMessageId' => '<m2@example.com>', 'threadId' => 'thread-m2', 'inReplyTo' => null, 'subject' => 'Weekly news',
        'snippet' => null, 'sentAt' => now(), 'direction' => EmailDirection::INBOUND, 'folder' => EmailFolder::Inbox, 'hasAttachments' => false, 'isRead' => false,
        'bodyText' => 'News', 'bodyHtml' => null, 'participants' => [], 'attachments' => [], ...$message,
    ]));
    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);
    (new StoreEmailJob($account, 'M2'))->handle($factory, resolve(StoreEmailAction::class));
    failStoringMessage($account, 'FLAKY', syncs: 1);
    completeIncrementalEmailBatch(failedJobs: 1);

    expect($account->refresh()->inbound_covered_at?->toDateTimeString())->toBe('2027-01-04 09:05:00')
        ->and(Email::query()->where('connected_account_id', $account->getKey())->exists())->toBeFalse();
})->with([
    'a newsletter' => [['isBulkMail' => true]],
    'a draft' => [['folder' => EmailFolder::Drafts]],
    'a sent email while sent mail is off' => [['direction' => EmailDirection::OUTBOUND, 'folder' => EmailFolder::Sent]],
]);

it('closes the gap of a failed item once the provider has deleted the message', function (): void {
    Bus::fake();
    $this->travelTo('2027-01-04 09:00:00');
    $account = syncableAccount();
    failStoringMessage($account, 'LOST', syncs: 1);
    expect($account->refresh()->inbound_gap_reason)->toBe('failed_items');

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('fetchMessage')->with('LOST')->andThrow(new GoogleServiceException('Requested entity was not found.', 404));
    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);
    (new StoreEmailJob($account, 'LOST'))->handle($factory, resolve(StoreEmailAction::class));

    expect([$account->refresh()->inbound_gap_reason, $account->inbound_gap_items])->toBe([null, null]);
});

it('holds coverage back when a confirmed item stores and a different item of the batch fails', function (): void {
    Bus::fake();
    $this->travelTo('2027-01-04 09:00:00');
    $account = syncableAccount();
    failStoringMessage($account, 'FLAKY', syncs: 1);
    resolve(ConfirmInboundCheck::class)->execute($account->user->forceFill(['current_workspace_id' => $account->workspace_id]), (string) $account->getKey(), InboundCoverage::state($account)->seen);
    $covered = $account->refresh()->inbound_covered_at?->toDateTimeString();

    $this->travel(5)->minutes();
    syncDeltaOf($account, ['FLAKY', 'M2']);
    Email::factory()->create(['connected_account_id' => $account->getKey(), 'workspace_id' => $account->workspace_id, 'provider_message_id' => 'FLAKY']);
    completeIncrementalEmailBatch(failedJobs: 1);

    expect($account->refresh()->inbound_covered_at?->toDateTimeString())->toBe($covered);

    failStoringMessage($account, 'M2', syncs: 1);
    expect([$account->refresh()->inbound_gap_reason, $account->inbound_gap_items])->toBe(['failed_items', ['M2']]);
});

it('does not advance coverage while a history import is running, and advances again once it has finished', function (): void {
    $this->travelTo('2027-01-04 09:00:00');
    $account = syncableAccount();
    $account->update(['inbound_covered_at' => now()->subHour()]);
    $batchId = attachHistoryImportBatch($account);
    $import = resolve(MailboxHistoryImportService::class);
    $import->markHistoryListingPending($batchId);

    syncDeltaOf($account->refresh(), []);
    expect(InboundCoverage::state($account->refresh())->gap)->toBe('importing')
        ->and($account->inbound_covered_at->toDateTimeString())->toBe('2027-01-04 08:00:00')
        ->and($account->sync_cursor)->toBe('new-cursor');

    $import->markHistoryListingFinished($batchId);
    syncDeltaOf($account->refresh(), [], 'new-cursor', 'newer-cursor');
    expect(InboundCoverage::state($account->refresh())->gap)->toBeNull()
        ->and($account->inbound_covered_at->toDateTimeString())->toBe('2027-01-04 09:00:00');
});

it('refuses a confirmation of a gap that is not the one that was shown', function (): void {
    $account = syncableAccount();
    failStoringMessage($account, 'M2', syncs: 1);
    $seen = InboundCoverage::state($account->refresh())->seen;
    failStoringMessage($account, 'M7', syncs: 1);
    $owner = $account->user->forceFill(['current_workspace_id' => $account->workspace_id]);

    expect(fn () => resolve(ConfirmInboundCheck::class)->execute($owner, (string) $account->getKey(), $seen))->toThrow(InboundGapChanged::class);
    expect([$account->refresh()->inbound_gap_items, $account->inbound_checked_by])->toBe([['M2', 'M7'], null]);

    resolve(ConfirmInboundCheck::class)->execute($owner, (string) $account->getKey(), InboundCoverage::state($account)->seen);
    expect([$account->refresh()->inbound_gap_reason, $account->inbound_checked_items])->toBe([null, ['M2', 'M7']]);
});
