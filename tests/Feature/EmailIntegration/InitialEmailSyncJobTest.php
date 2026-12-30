<?php

declare(strict_types=1);

use Google\Service\Exception as GoogleServiceException;
use Illuminate\Bus\PendingBatch;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Testing\Fakes\BatchFake;
use Relaticle\EmailIntegration\Actions\StoreEmailAction;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Data\MailBackfillPage;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Enums\MailboxImportPass;
use Relaticle\EmailIntegration\Jobs\InitialEmailSyncJob;
use Relaticle\EmailIntegration\Jobs\StoreEmailJob;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Notifications\MailboxHistoryImportCompletedNotification;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceInterface;
use Relaticle\EmailIntegration\Services\ProviderRateLimit;

mutates(InitialEmailSyncJob::class);

function handleInitialEmailSync(InitialEmailSyncJob $job, MailServiceFactoryInterface $factory): void
{
    app()->call($job->handle(...), ['mailFactory' => $factory]);
}

function invokeInitialEmailSyncBatchFinallyCallbacks(int $failedJobs = 0): void
{
    Bus::assertBatched(function (PendingBatch $batch) use ($failedJobs): bool {
        foreach ($batch->finallyCallbacks() as $callback) {
            $callback(new BatchFake(
                id: 'batch-1',
                name: 'Initial sync',
                totalJobs: $batch->jobs->count(),
                pendingJobs: 0,
                failedJobs: $failedJobs,
                failedJobIds: array_fill(0, $failedJobs, 'failed-job'),
                options: [],
                createdAt: now()->toImmutable(),
            ));
        }

        return true;
    });
}

it('does not cap the first import when EMAIL_SYNC_INITIAL_DAYS is unset', function (): void {
    Bus::fake();
    Notification::fake();
    config()->set('email-integration.sync.initial_days', null);

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create());

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('initialBackfill')
        ->once()
        ->with(null, null)
        ->andReturn(new MailBackfillPage(
            messageIds: collect(),
            nextPageToken: null,
            cursor: 'history-1',
        ));

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);

    handleInitialEmailSync(new InitialEmailSyncJob($account), $factory);

    expect($account->fresh()?->sync_cursor)->toBe('history-1');
});

it('treats a page queued before passes existed as a full pass', function (): void {
    $job = new ReflectionClass(InitialEmailSyncJob::class)->newInstanceWithoutConstructor();

    expect($job->pass)->toBe(MailboxImportPass::Full);
});

it('passes the optional day cap through to the mail service', function (): void {
    Bus::fake();
    Notification::fake();
    config()->set('email-integration.sync.initial_days', 90);

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create());

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('initialBackfill')
        ->once()
        ->with(90, null)
        ->andReturn(new MailBackfillPage(
            messageIds: collect(),
            nextPageToken: null,
            cursor: 'history-1',
        ));

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);

    handleInitialEmailSync(new InitialEmailSyncJob($account), $factory);
});

it('batches one page of messages and leaves the cursor unset until the page stores', function (): void {
    Bus::fake();
    Notification::fake();

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create());

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('initialBackfill')->andReturn(new MailBackfillPage(
        messageIds: collect(['M1', 'M2']),
        nextPageToken: 'page-2',
        cursor: 'history-1',
        estimatedTotal: 80,
    ));

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);

    handleInitialEmailSync(new InitialEmailSyncJob($account), $factory);

    Bus::assertBatched(fn (PendingBatch $batch): bool => $batch->queue() === 'emails-import'
        && $batch->jobs->count() === 2
        && $batch->jobs->every(fn ($job): bool => $job instanceof StoreEmailJob)
    );
    expect($account->fresh()?->sync_cursor)->toBeNull()
        ->and($account->fresh()?->initial_sync_estimated)->toBe(80);

    Notification::assertNothingSent();
});

it('serializes the store-batch continuation without the running queue worker', function (): void {
    Bus::fake();
    Notification::fake();

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create());

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('initialBackfill')->andReturn(new MailBackfillPage(
        messageIds: collect(['M1']),
        nextPageToken: 'page-2',
        cursor: 'history-1',
    ));

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);

    $syncJob = new InitialEmailSyncJob($account);
    $syncJob->job = new class
    {
        public mixed $resource;

        public function __construct()
        {
            $this->resource = fopen('php://memory', 'r');
        }
    };

    handleInitialEmailSync($syncJob, $factory);

    Bus::assertBatched(function (PendingBatch $batch): bool {
        expect($batch->thenCallbacks())->toBeEmpty()
            ->and($batch->finallyCallbacks())->not->toBeEmpty();

        foreach ($batch->finallyCallbacks() as $callback) {
            serialize($callback);
        }

        return true;
    });
});

it('chains the next page after the store batch completes', function (): void {
    Bus::fake();
    Notification::fake();

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create());

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('initialBackfill')->andReturn(new MailBackfillPage(
        messageIds: collect(['M1']),
        nextPageToken: 'page-2',
        cursor: 'history-1',
    ));

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);

    handleInitialEmailSync(new InitialEmailSyncJob($account), $factory);

    Email::factory()->create([
        'workspace_id' => $account->workspace_id,
        'user_id' => $account->user_id,
        'connected_account_id' => $account->getKey(),
        'provider_message_id' => 'M1',
    ]);

    invokeInitialEmailSyncBatchFinallyCallbacks();

    Bus::assertDispatched(
        InitialEmailSyncJob::class,
        fn (InitialEmailSyncJob $job): bool => $job->pageToken === 'page-2'
            && $job->historyCursor === 'history-1',
    );
    expect($account->fresh()?->sync_cursor)->toBeNull();
});

it('chains the next page when the current page has no new ids', function (): void {
    Bus::fake();
    Notification::fake();

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create());

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('initialBackfill')->andReturn(new MailBackfillPage(
        messageIds: collect(),
        nextPageToken: 'page-2',
        cursor: 'history-1',
    ));

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);

    handleInitialEmailSync(new InitialEmailSyncJob($account), $factory);

    Bus::assertDispatched(
        InitialEmailSyncJob::class,
        fn (InitialEmailSyncJob $job): bool => $job->pageToken === 'page-2'
            && $job->historyCursor === 'history-1',
    );
    expect($account->fresh()?->sync_cursor)->toBeNull();
    Notification::assertNothingSent();
});

it('sets the cursor and notifies the owner when the last page is stored', function (): void {
    Bus::fake();
    Notification::fake();

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->withOwnerInWorkspace()->create());

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('initialBackfill')->andReturn(new MailBackfillPage(
        messageIds: collect(),
        nextPageToken: null,
        cursor: 'history-1',
    ));

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);

    handleInitialEmailSync(new InitialEmailSyncJob($account), $factory);

    expect($account->fresh()?->sync_cursor)->toBe('history-1')
        ->and($account->fresh()?->last_synced_at)->not->toBeNull();

    Notification::assertSentTo(
        $account->user,
        MailboxHistoryImportCompletedNotification::class,
    );
});

it('sets the cursor after the last page store batch finishes', function (): void {
    Bus::fake();
    Notification::fake();

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->withOwnerInWorkspace()->create());

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('initialBackfill')->andReturn(new MailBackfillPage(
        messageIds: collect(['M1']),
        nextPageToken: null,
        cursor: 'history-1',
    ));

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);

    handleInitialEmailSync(new InitialEmailSyncJob($account), $factory);

    Email::factory()->create([
        'workspace_id' => $account->workspace_id,
        'user_id' => $account->user_id,
        'connected_account_id' => $account->getKey(),
        'provider_message_id' => 'M1',
    ]);

    invokeInitialEmailSyncBatchFinallyCallbacks();

    expect($account->fresh()?->sync_cursor)->toBe('history-1')
        ->and($account->fresh()?->last_synced_at)->not->toBeNull();

    Notification::assertSentTo(
        $account->user,
        MailboxHistoryImportCompletedNotification::class,
    );
});

it('advances after a disabled direction skips every message in a page', function (): void {
    Bus::fake();
    Notification::fake();

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'sync_inbox' => false,
    ]));

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('initialBackfill')->andReturn(new MailBackfillPage(
        messageIds: collect(['M1']),
        nextPageToken: 'page-2',
        cursor: 'history-1',
    ));
    $service->shouldReceive('fetchMessage')->once()->with('M1')->andReturn(new FetchedEmailData(
        providerMessageId: 'M1',
        threadId: 'thread-1',
        rfcMessageId: '<m1@example.com>',
        inReplyTo: null,
        subject: 'Skipped inbox email',
        snippet: 'Skipped inbox email',
        bodyText: 'Skipped inbox email',
        bodyHtml: '<p>Skipped inbox email</p>',
        direction: EmailDirection::INBOUND,
        folder: EmailFolder::Inbox,
        sentAt: now(),
        isRead: true,
        hasAttachments: false,
        participants: [],
        attachments: [],
    ));

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);

    handleInitialEmailSync(new InitialEmailSyncJob($account), $factory);

    (new StoreEmailJob($account, 'M1'))->handle($factory, resolve(StoreEmailAction::class));

    invokeInitialEmailSyncBatchFinallyCallbacks();

    Bus::assertDispatched(
        InitialEmailSyncJob::class,
        fn (InitialEmailSyncJob $job): bool => $job->pageToken === 'page-2',
    );
    expect(Email::query()->where('provider_message_id', 'M1')->exists())->toBeFalse();
});

it('does not advance the initial import while page messages are still missing', function (): void {
    Bus::fake();
    Notification::fake();
    config()->set('email-integration.sync.initial_store_attempts', 1);

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create());

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('initialBackfill')->andReturn(new MailBackfillPage(
        messageIds: collect(['M1', 'M2']),
        nextPageToken: 'page-2',
        cursor: 'history-1',
    ));

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);

    handleInitialEmailSync(new InitialEmailSyncJob($account), $factory);

    invokeInitialEmailSyncBatchFinallyCallbacks(1);

    Bus::assertDispatchedTimes(InitialEmailSyncJob::class, 0);
    expect($account->fresh()?->sync_cursor)->toBeNull()
        ->and($account->fresh()?->status)->toBe(EmailAccountStatus::ERROR)
        ->and($account->fresh()?->last_error)->toContain('2 message(s)');

    Notification::assertNothingSent();
});

it('re-dispatches store jobs for missing messages before advancing the page', function (): void {
    Bus::fake();
    Notification::fake();

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create());

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('initialBackfill')->andReturn(new MailBackfillPage(
        messageIds: collect(['M1', 'M2']),
        nextPageToken: 'page-2',
        cursor: 'history-1',
    ));

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);

    handleInitialEmailSync(new InitialEmailSyncJob($account), $factory);

    Email::factory()->create([
        'workspace_id' => $account->workspace_id,
        'user_id' => $account->user_id,
        'connected_account_id' => $account->getKey(),
        'provider_message_id' => 'M1',
    ]);

    invokeInitialEmailSyncBatchFinallyCallbacks(1);

    Bus::assertBatchCount(2);
    Bus::assertBatched(fn (PendingBatch $batch): bool => $batch->jobs->count() === 1
        && $batch->jobs->first() instanceof StoreEmailJob
        && $batch->jobs->first()->messageId === 'M2');
    Bus::assertDispatchedTimes(InitialEmailSyncJob::class, 0);
    expect($account->fresh()?->sync_cursor)->toBeNull();
});

it('releases instead of failing when the provider rate limits the listing', function (): void {
    Bus::fake();
    Notification::fake();

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create());

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('initialBackfill')->andThrow(new GoogleServiceException(json_encode([
        'error' => ['code' => 429, 'message' => 'User-rate limit exceeded.', 'errors' => [['reason' => 'rateLimitExceeded']]],
    ], JSON_THROW_ON_ERROR), 429));

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);

    $queueJob = Mockery::mock(Job::class);
    $queueJob->shouldReceive('release')->once();

    $job = new InitialEmailSyncJob($account);
    $job->setJob($queueJob);
    handleInitialEmailSync($job, $factory);

    expect($account->fresh()?->status)->toBe(EmailAccountStatus::ACTIVE)
        ->and(ProviderRateLimit::remainingSeconds((string) $account->getKey()))->toBeGreaterThan(0);
});
