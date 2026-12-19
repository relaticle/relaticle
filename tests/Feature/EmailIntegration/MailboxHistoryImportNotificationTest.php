<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Google\Service\Exception as GoogleServiceException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Relaticle\EmailIntegration\Actions\CompleteMailboxHistoryImportAction;
use Relaticle\EmailIntegration\Actions\RetryMailboxHistoryImportFailuresAction;
use Relaticle\EmailIntegration\Actions\StartMailboxHistoryImportAction;
use Relaticle\EmailIntegration\Data\CalendarEventData;
use Relaticle\EmailIntegration\Data\CalendarSyncResult;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Data\MailBackfillPage;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Enums\EmailProvider;
use Relaticle\EmailIntegration\Exceptions\CalendarSyncTokenExpired;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccountsPage;
use Relaticle\EmailIntegration\Filament\Pages\EmailInboxPage;
use Relaticle\EmailIntegration\Jobs\IncrementalCalendarSyncJob;
use Relaticle\EmailIntegration\Jobs\IncrementalEmailSyncJob;
use Relaticle\EmailIntegration\Jobs\InitialCalendarSyncJob;
use Relaticle\EmailIntegration\Jobs\InitialEmailSyncJob;
use Relaticle\EmailIntegration\Jobs\StoreEmailJob;
use Relaticle\EmailIntegration\Livewire\EmailAccessNotificationHandler;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Notifications\MailboxHistoryImportCompletedNotification;
use Relaticle\EmailIntegration\Services\Contracts\CalendarServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\Contracts\CalendarServiceInterface;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceInterface;
use Relaticle\EmailIntegration\Services\MailboxHistoryImportService;
use Relaticle\EmailIntegration\Services\MailboxSyncTracker;
use Tests\Helpers\PresentedMailboxImport;

mutates(
    CompleteMailboxHistoryImportAction::class,
    EmailAccessNotificationHandler::class,
    IncrementalCalendarSyncJob::class,
    InitialCalendarSyncJob::class,
    InitialEmailSyncJob::class,
    MailboxHistoryImportCompletedNotification::class,
    MailboxHistoryImportService::class,
    MailboxSyncTracker::class,
    RetryMailboxHistoryImportFailuresAction::class,
    StartMailboxHistoryImportAction::class,
    StoreEmailJob::class,
);

function mailboxImportNotificationUser(): User
{
    return User::factory()->withWorkspace()->create();
}

/**
 * @param  array<string, mixed>  $attributes
 */
function mailboxImportNotificationAccount(User $user, array $attributes = []): ConnectedAccount
{
    return ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'user_id' => $user->id,
        'workspace_id' => $user->current_workspace_id,
        'sync_inbox' => true,
        ...$attributes,
    ]));
}

function mailboxImportFetchedEmail(string $providerMessageId): FetchedEmailData
{
    return new FetchedEmailData(
        providerMessageId: $providerMessageId,
        rfcMessageId: "<{$providerMessageId}@example.com>",
        threadId: "thread-{$providerMessageId}",
        inReplyTo: null,
        subject: 'Quarterly review',
        snippet: 'Quarterly review',
        sentAt: now(),
        direction: EmailDirection::INBOUND,
        folder: EmailFolder::Inbox,
        hasAttachments: false,
        isRead: true,
        bodyText: 'Quarterly review',
        bodyHtml: '<p>Quarterly review</p>',
        participants: [
            ['email_address' => 'sender@example.com', 'name' => 'Sender', 'role' => 'from'],
        ],
        attachments: [],
    );
}

function mailboxImportCalendarEvent(string $providerEventId): CalendarEventData
{
    return new CalendarEventData(
        providerEventId: $providerEventId,
        providerRecurringEventId: null,
        iCalUid: null,
        title: 'Pipeline review',
        description: null,
        startsAt: Date::now()->addDay(),
        endsAt: Date::now()->addDay()->addHour(),
        isAllDay: false,
        location: null,
        htmlLink: null,
        status: 'confirmed',
        visibility: 'default',
        organizerEmail: null,
        organizerName: null,
        attendees: [],
    );
}

/**
 * @param  list<string>  $messageIds
 */
function bindMailboxImportMailService(array $messageIds, callable $fetchMessage): void
{
    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('initialBackfill')
        ->andReturn(new MailBackfillPage(
            messageIds: collect($messageIds),
            nextPageToken: null,
            cursor: 'history-done',
        ));
    $fetchMessage($service);

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);
    app()->instance(MailServiceFactoryInterface::class, $factory);
}

/**
 * @param  list<CalendarEventData>  $events
 */
function bindMailboxImportCalendarService(
    array $events = [],
    ?Throwable $initialSyncException = null,
    ?Throwable $fetchDeltaException = null,
): void {
    $service = Mockery::mock(CalendarServiceInterface::class);

    if ($fetchDeltaException instanceof Throwable) {
        $service->shouldReceive('fetchDelta')->andThrow($fetchDeltaException);
    } else {
        $service->shouldReceive('fetchDelta')->andReturn(new CalendarSyncResult(
            events: $events,
            nextSyncToken: 'calendar-done',
        ));
    }

    if ($initialSyncException instanceof Throwable) {
        $service->shouldReceive('initialSync')->andThrow($initialSyncException);
    } else {
        $service->shouldReceive('initialSync')->andReturn(new CalendarSyncResult(
            events: $events,
            nextSyncToken: 'calendar-done',
        ));
    }

    $factory = Mockery::mock(CalendarServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);
    app()->instance(CalendarServiceFactoryInterface::class, $factory);
}

function workMailboxImportQueueOnce(?int $tries = null): void
{
    $parameters = [
        'connection' => 'database',
        '--queue' => 'emails-import,emails-sync',
        '--once' => true,
        '--sleep' => 0,
        '--stop-when-empty' => true,
    ];

    if ($tries !== null) {
        $parameters['--tries'] = $tries;
    }

    Artisan::call('queue:work', $parameters);

    test()->travel(20)->minutes();
}

function workMailboxImportQueueUntilEmpty(int $maxJobs = 50, ?int $tries = null): void
{
    $processed = 0;

    while ($processed < $maxJobs && DB::table('jobs')->whereIn('queue', ['emails-import', 'emails-sync'])->exists()) {
        workMailboxImportQueueOnce($tries);
        $processed++;
    }
}

function mailboxImportQueueContains(string $jobClass): bool
{
    return DB::table('jobs')->whereIn('queue', ['emails-import', 'emails-sync'])->get()->contains(function (object $job) use ($jobClass): bool {
        $payload = json_decode((string) $job->payload, true);

        return is_array($payload) && str_contains((string) ($payload['displayName'] ?? ''), class_basename($jobClass));
    });
}

function queuedMailboxImportMailCount(): int
{
    return DB::table('jobs')->where('payload', 'like', '%SendQueuedNotifications%')->count();
}

function retryMailboxImportFromNotification(ConnectedAccount $account): void
{
    $batchId = $account->history_import_batch_id;
    expect($batchId)->toBeString()->not->toBe('');

    Livewire::test(EmailAccessNotificationHandler::class)
        ->dispatch('retry-mailbox-history-import', accountId: (string) $account->getKey(), batchId: $batchId)
        ->assertNotified(__('filament/notifications/mailbox-import-complete.retry.queued.title'));
}

/**
 * @param  array<string, mixed>  $data
 */
function assertMailboxImportRetryAction(array $data, ConnectedAccount $account, string $batchId): void
{
    $actions = collect($data['actions'] ?? [])->keyBy('name');

    expect($actions->keys()->all())->toBe(['retry'])
        ->and($actions['retry']['label'])->toBe(__('filament/notifications/mailbox-import-complete.actions.retry'))
        ->and($actions['retry']['event'])->toBe('retry-mailbox-history-import')
        ->and($actions['retry']['eventData'])->toBe([
            'accountId' => (string) $account->getKey(),
            'batchId' => $batchId,
        ]);
}

function assertMailboxImportMail(User $user, MailboxHistoryImportCompletedNotification $notification, string $subject, string $line): void
{
    $mail = $notification->toMail($user);

    expect($mail->subject)->toBe($subject)
        ->and((string) $mail->render())->toContain($line)
        ->and($mail)->toBeInstanceOf(MailMessage::class);
}

it('stores the mailbox history notice once per import batch', function (): void {
    $user = mailboxImportNotificationUser();
    $account = mailboxImportNotificationAccount($user);

    $user->notifyNow(new MailboxHistoryImportCompletedNotification($account, 'batch-1', failedEmailCount: 2), ['database']);
    $user->notifyNow(new MailboxHistoryImportCompletedNotification($account, 'batch-1', afterFailedImportRetry: true), ['database']);
    $user->notifyNow(new MailboxHistoryImportCompletedNotification($account, 'batch-2'), ['database']);
    $user->notifyNow(new MailboxHistoryImportCompletedNotification($account), ['database']);

    $rows = $user->notifications()->get()->keyBy('group_key');

    expect($rows->keys()->sort()->values()->all())->toBe([
        "mailbox-history:{$account->getKey()}:batch-1",
        "mailbox-history:{$account->getKey()}:batch-2",
        "mailbox-history:{$account->getKey()}:initial",
    ])
        ->and($rows["mailbox-history:{$account->getKey()}:batch-1"]->data['kind'])->toBe('retry_success')
        ->and($rows->pluck('subject_type')->unique()->all())->toBe(['connected_account'])
        ->and($rows->pluck('subject_id')->unique()->all())->toBe([$account->getKey()])
        ->and($rows->pluck('workspace_id')->unique()->all())->toBe([$account->workspace_id]);
});

it('replaces a read partial notice when the retry succeeds', function (): void {
    $user = mailboxImportNotificationUser();
    $account = mailboxImportNotificationAccount($user);

    $user->notifyNow(new MailboxHistoryImportCompletedNotification($account, 'batch-1', failedEmailCount: 2), ['database']);
    $user->notifications()->sole()->markAsRead();
    $user->notifyNow(new MailboxHistoryImportCompletedNotification($account, 'batch-1', afterFailedImportRetry: true), ['database']);

    $row = $user->notifications()->sole();

    expect($row->read_at)->toBeNull()
        ->and($row->data['kind'])->toBe('retry_success')
        ->and(collect(PresentedMailboxImport::of($row)['actions'])->pluck('name')->all())->toBe(['openInbox']);
});

it('opens the inbox from a complete and a retry-success notice', function (string $kind): void {
    $user = mailboxImportNotificationUser();
    $account = mailboxImportNotificationAccount($user);

    $user->notifyNow(new MailboxHistoryImportCompletedNotification($account, 'batch-1', afterFailedImportRetry: $kind === 'retry_success'), ['database']);

    $actions = MailboxHistoryImportCompletedNotification::present($user->notifications()->sole())->getActions();

    expect($actions)->toHaveCount(1)
        ->and($actions[0]->getName())->toBe('openInbox')
        ->and($actions[0]->getLabel())->toBe(__('filament/notifications/mailbox-import-complete.actions.open_inbox'))
        ->and($actions[0]->getUrl())->toBe(EmailInboxPage::getUrl(panel: 'app', tenant: $user->currentWorkspace));
})->with(['complete' => 'complete', 'retry success' => 'retry_success']);

it('offers only retry on a notice with issues', function (): void {
    $user = mailboxImportNotificationUser();
    $account = mailboxImportNotificationAccount($user);

    $user->notifyNow(new MailboxHistoryImportCompletedNotification($account, 'batch-1', failedEmailCount: 1), ['database']);

    $actions = MailboxHistoryImportCompletedNotification::present($user->notifications()->sole())->getActions();

    expect(collect($actions)->map(fn (Action $action): string => $action->getName())->all())->toBe(['retry']);
});

it('retries the import from a notification while another workspace is current', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, ['sync_cursor' => 'history-done']);
    $batchId = attachHistoryImportBatch($account);

    bindMailboxImportMailService([], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->once()->ordered()->andThrow(new RuntimeException('Provider unavailable'));
        $service->shouldReceive('fetchMessage')->once()->ordered()->andReturn(mailboxImportFetchedEmail('fail-1'));
    });

    $job = new StoreEmailJob($account, 'fail-1');
    $job->maxExceptions = 1;
    Bus::findBatch($batchId)->add([$job]);
    workMailboxImportQueueOnce();

    $elsewhere = Workspace::factory()->create();
    $elsewhere->users()->attach($user, ['role' => 'member']);
    $user->switchWorkspace($elsewhere);

    retryMailboxImportFromNotification($account->fresh());

    workMailboxImportQueueOnce();

    expect($account->emails()->count())->toBe(1)
        ->and($user->notifications()->sole()->data['kind'])->toBe('retry_success');
});

it('presents the mailbox history notice from its stored facts', function (): void {
    $user = mailboxImportNotificationUser();
    $account = mailboxImportNotificationAccount($user);
    $notification = new MailboxHistoryImportCompletedNotification($account, 'batch-1', failedEmailCount: 2, importedEmailCount: 7, importedCalendarCount: 0, includesCalendar: false);
    $notification->emailHistoryDidNotFinish = true;

    $user->notifyNow($notification, ['database']);

    $row = $user->notifications()->sole();
    $presented = MailboxHistoryImportCompletedNotification::present($row);
    $retry = $presented->getActions()[0];

    expect($row->data['email_history_did_not_finish'])->toBeTrue()
        ->and($presented->getStatus())->toBe('warning')
        ->and($presented->getBody())->toContain('7 emails')->toContain(__('filament/notifications/mailbox-import-complete.email_history_did_not_finish'))
        ->and($retry->getName())->toBe('retry')
        ->and($retry->getEventData())->toBe(['accountId' => (string) $account->getKey(), 'batchId' => 'batch-1']);
});

it('notifies with persisted email counts when the import succeeds', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user);

    bindMailboxImportMailService(['ok-1', 'ok-2'], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-1')->andReturn(mailboxImportFetchedEmail('ok-1'));
        $service->shouldReceive('fetchMessage')->with('ok-2')->andReturn(mailboxImportFetchedEmail('ok-2'));
    });

    resolve(StartMailboxHistoryImportAction::class)->execute($account);
    workMailboxImportQueueUntilEmpty();

    $notification = $user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->sole();
    $imported = __('filament/notifications/mailbox-import-complete.imported_without_calendar', [
        'emails' => trans_choice('filament/notifications/mailbox-import-complete.imported_emails', 2, ['count' => 2]),
    ]);

    expect($account->fresh()->emails()->count())->toBe(2)
        ->and(PresentedMailboxImport::of($notification)['title'])->toBe(__('filament/notifications/mailbox-import-complete.title'))
        ->and(PresentedMailboxImport::of($notification)['status'])->toBe('success')
        ->and($notification->data['kind'])->toBe('complete')
        ->and(PresentedMailboxImport::of($notification)['body'])->toBe(__('filament/notifications/mailbox-import-complete.body', [
            'imported' => $imported,
            'email' => $account->email_address,
            'failures' => '',
        ]))
        ->and(PresentedMailboxImport::of($notification)['body'])->not->toContain('calendar')
        ->and(collect(PresentedMailboxImport::of($notification)['actions'])->pluck('name')->all())->toBe(['openInbox']);

    assertMailboxImportMail(
        $user,
        new MailboxHistoryImportCompletedNotification($account->fresh(), $account->history_import_batch_id),
        __('filament/notifications/mailbox-import-complete.mail.subject'),
        __('filament/notifications/mailbox-import-complete.mail.line', [
            'imported' => $imported,
            'email' => $account->email_address,
            'failures' => '',
        ]),
    );
});

it('syncs new Microsoft mail after the recent pass and sends one summary after the full history', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, ['provider' => EmailProvider::AZURE]);

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('initialBackfill')->once()->with(90, null)->andReturn(new MailBackfillPage(
        messageIds: collect(['recent-1', 'recent-2']), nextPageToken: null, cursor: 'recent-cursor',
    ));
    $service->shouldReceive('initialBackfill')->once()->with(null, null)->andReturn(new MailBackfillPage(
        messageIds: collect(['recent-1', 'recent-2', 'old-1']), nextPageToken: null, cursor: 'full-cursor',
    ));

    foreach (['recent-1', 'recent-2', 'old-1'] as $messageId) {
        $service->shouldReceive('fetchMessage')->once()->with($messageId)->andReturn(mailboxImportFetchedEmail($messageId));
    }

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);
    app()->instance(MailServiceFactoryInterface::class, $factory);

    resolve(StartMailboxHistoryImportAction::class)->execute($account);

    $sawLiveMailboxBeforeTheSummary = false;

    while (DB::table('jobs')->whereIn('queue', ['emails-import', 'emails-sync'])->exists()) {
        workMailboxImportQueueOnce();
        $account->refresh();

        if ($account->sync_cursor === 'recent-cursor'
            && $account->isEmailHistoryImportRunning()
            && $user->notifications()->count() === 0) {
            $sawLiveMailboxBeforeTheSummary = true;
        }
    }

    expect($sawLiveMailboxBeforeTheSummary)->toBeTrue()
        ->and($account->fresh()->sync_cursor)->toBe('full-cursor')
        ->and($account->emails()->pluck('provider_message_id')->sort()->values()->all())->toBe(['old-1', 'recent-1', 'recent-2'])
        ->and($account->fresh()->isEmailHistoryImportRunning())->toBeFalse()
        ->and(PresentedMailboxImport::of($user->notifications()->sole())['status'])->toBe('success');
});

it('notifies with issues when some store jobs permanently fail', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, ['sync_cursor' => 'history-done']);
    $batchId = attachHistoryImportBatch($account);

    bindMailboxImportMailService([], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-1')->andReturn(mailboxImportFetchedEmail('ok-1'));
        $service->shouldReceive('fetchMessage')->with('fail-1')->andThrow(new RuntimeException('Provider unavailable'));
    });

    $ok = new StoreEmailJob($account, 'ok-1');
    $ok->maxExceptions = 1;
    $fail = new StoreEmailJob($account, 'fail-1');
    $fail->maxExceptions = 1;
    Bus::findBatch($batchId)->add([$ok, $fail]);
    workMailboxImportQueueUntilEmpty();

    $notification = $user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->sole();
    $imported = __('filament/notifications/mailbox-import-complete.imported_without_calendar', [
        'emails' => trans_choice('filament/notifications/mailbox-import-complete.imported_emails', 1, ['count' => 1]),
    ]);
    $failures = trans_choice('filament/notifications/mailbox-import-complete.failed_messages', 1, ['count' => 1]);

    expect($account->emails()->count())->toBe(1)
        ->and($account->fresh()->showsMailboxHistoryImportFailureSummary())->toBeTrue()
        ->and(PresentedMailboxImport::of($notification)['title'])->toBe(__('filament/notifications/mailbox-import-complete.title_with_issues'))
        ->and(PresentedMailboxImport::of($notification)['status'])->toBe('warning')
        ->and($notification->data['kind'])->toBe('partial')
        ->and(PresentedMailboxImport::of($notification)['body'])->toBe(__('filament/notifications/mailbox-import-complete.body_with_issues', [
            'imported' => $imported,
            'failures' => $failures,
            'email' => $account->email_address,
        ]));

    assertMailboxImportRetryAction(PresentedMailboxImport::of($notification), $account, $batchId);

    livewire(EmailAccountsPage::class)
        ->assertDontSeeText(__('filament/pages/email-accounts.actions.retry_failed_import.label'))
        ->assertSee(__('filament/pages/email-accounts.in_sync'));

    $mailNotification = new MailboxHistoryImportCompletedNotification($account->fresh(), $batchId, failedEmailCount: 1);
    assertMailboxImportMail(
        $user,
        $mailNotification,
        __('filament/notifications/mailbox-import-complete.mail.subject_with_issues'),
        __('filament/notifications/mailbox-import-complete.mail.line_with_issues', [
            'imported' => $imported,
            'email' => $account->email_address,
            'failures' => $failures,
        ]),
    );
    expect($mailNotification->toMail($user)->actionText)->toBeNull();
});

it('waits for calendar store work before sending the import summary', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, [
        'capabilities' => ['email' => true, 'calendar' => true],
    ]);

    bindMailboxImportMailService(['ok-1'], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-1')->andReturn(mailboxImportFetchedEmail('ok-1'));
    });
    bindMailboxImportCalendarService([mailboxImportCalendarEvent('evt-1')]);

    resolve(StartMailboxHistoryImportAction::class)->execute($account);

    $sawEmailDoneWhileCalendarPending = false;

    while (DB::table('jobs')->whereIn('queue', ['emails-import', 'emails-sync'])->exists()) {
        workMailboxImportQueueOnce();
        $account->refresh();

        if ($account->sync_cursor !== null
            && $account->emails()->count() === 1
            && $account->calendar_sync_cursor === null
            && $user->notifications()->count() === 0) {
            $sawEmailDoneWhileCalendarPending = true;
        }
    }

    $imported = __('filament/notifications/mailbox-import-complete.imported_with_calendar', [
        'emails' => trans_choice('filament/notifications/mailbox-import-complete.imported_emails', 1, ['count' => 1]),
        'events' => trans_choice('filament/notifications/mailbox-import-complete.imported_calendar_events', 1, ['count' => 1]),
    ]);

    expect($sawEmailDoneWhileCalendarPending)->toBeTrue()
        ->and($account->fresh()->calendar_sync_cursor)->toBe('calendar-done')
        ->and($account->meetings()->count())->toBe(1)
        ->and(PresentedMailboxImport::of($user->notifications()->sole())['title'])->toBe(__('filament/notifications/mailbox-import-complete.title'))
        ->and(PresentedMailboxImport::of($user->notifications()->sole())['body'])->toBe(__('filament/notifications/mailbox-import-complete.body', [
            'imported' => $imported,
            'email' => $account->email_address,
            'failures' => '',
        ]));
});

it('reports calendar failures in the import summary', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, [
        'capabilities' => ['email' => true, 'calendar' => true],
    ]);

    bindMailboxImportMailService(['ok-1'], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-1')->andReturn(mailboxImportFetchedEmail('ok-1'));
    });
    bindMailboxImportCalendarService(initialSyncException: new RuntimeException('Calendar API unavailable'));

    resolve(StartMailboxHistoryImportAction::class)->execute($account);
    workMailboxImportQueueUntilEmpty();

    $notification = $user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->sole();
    $imported = __('filament/notifications/mailbox-import-complete.imported_with_calendar', [
        'emails' => trans_choice('filament/notifications/mailbox-import-complete.imported_emails', 1, ['count' => 1]),
        'events' => trans_choice('filament/notifications/mailbox-import-complete.imported_calendar_events', 0, ['count' => 0]),
    ]);

    expect($account->emails()->count())->toBe(1)
        ->and($account->meetings()->count())->toBe(0)
        ->and(PresentedMailboxImport::of($notification)['title'])->toBe(__('filament/notifications/mailbox-import-complete.title_with_issues'))
        ->and(PresentedMailboxImport::of($notification)['body'])->toBe(__('filament/notifications/mailbox-import-complete.body_with_issues', [
            'imported' => $imported,
            'failures' => __('filament/notifications/mailbox-import-complete.calendar_did_not_finish'),
            'email' => $account->email_address,
        ]));

    assertMailboxImportRetryAction(PresentedMailboxImport::of($notification), $account, $notification->data['batch_id']);
});

it('does not send a retry-success notice while a retried job still fails', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, ['sync_cursor' => 'history-done']);
    $batchId = attachHistoryImportBatch($account);

    bindMailboxImportMailService([], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->twice()->andThrow(new RuntimeException('Provider unavailable'));
    });

    $job = new StoreEmailJob($account, 'fail-1');
    $job->maxExceptions = 1;
    Bus::findBatch($batchId)->add([$job]);
    workMailboxImportQueueOnce();

    expect($user->notifications()->count())->toBe(1)
        ->and($user->notifications()->sole()->data['kind'])->toBe('partial');

    retryMailboxImportFromNotification($account->fresh());

    workMailboxImportQueueOnce();

    expect($account->fresh()->showsMailboxHistoryImportFailureSummary())->toBeTrue()
        ->and($user->notifications()->count())->toBe(1)
        ->and($user->notifications()->sole()->data['kind'])->toBe('partial');
});

it('sends one recovery notice after every failed import job succeeds', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, ['sync_cursor' => 'history-done']);
    $batchId = attachHistoryImportBatch($account);

    bindMailboxImportMailService([], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->once()->ordered()->andThrow(new RuntimeException('Provider unavailable'));
        $service->shouldReceive('fetchMessage')->once()->ordered()->andReturn(mailboxImportFetchedEmail('fail-1'));
    });

    $job = new StoreEmailJob($account, 'fail-1');
    $job->maxExceptions = 1;
    Bus::findBatch($batchId)->add([$job]);
    workMailboxImportQueueOnce();

    retryMailboxImportFromNotification($account->fresh());

    workMailboxImportQueueOnce();

    $notifications = $user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->get();

    $retrySuccess = $notifications->first(
        fn ($notification): bool => ($notification->data['kind'] ?? null) === 'retry_success',
    );

    expect($account->emails()->count())->toBe(1)
        ->and($account->fresh()->showsMailboxHistoryImportFailureSummary())->toBeFalse()
        ->and($notifications)->toHaveCount(1)
        ->and($notifications->pluck('data.kind')->all())->toBe(['retry_success'])
        ->and($retrySuccess)->not->toBeNull()
        ->and(PresentedMailboxImport::of($retrySuccess)['title'])->toBe(__('filament/notifications/mailbox-import-complete.retry_success.title'))
        ->and(collect(PresentedMailboxImport::of($retrySuccess)['actions'])->pluck('name')->all())->toBe(['openInbox']);

    $retryMail = (new MailboxHistoryImportCompletedNotification($account->fresh(), $batchId, afterFailedImportRetry: true))->toMail($user);
    expect($retryMail->subject)->toBe(__('filament/notifications/mailbox-import-complete.mail.retry_subject'));
});

it('counts persisted rows and ignores skipped store jobs', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, [
        'capabilities' => ['email' => true, 'calendar' => true],
    ]);

    bindMailboxImportMailService(['ok-1', 'ok-2', 'gone-1', 'fail-1'], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-1')->andReturn(mailboxImportFetchedEmail('ok-1'));
        $service->shouldReceive('fetchMessage')->with('ok-2')->andReturn(mailboxImportFetchedEmail('ok-2'));
        $service->shouldReceive('fetchMessage')->with('gone-1')->andThrow(new GoogleServiceException('Requested entity was not found.', 404));
        $service->shouldReceive('fetchMessage')->with('fail-1')->andThrow(new RuntimeException('Provider unavailable'));
    });
    bindMailboxImportCalendarService([
        mailboxImportCalendarEvent('evt-1'),
        mailboxImportCalendarEvent('evt-2'),
    ]);

    resolve(StartMailboxHistoryImportAction::class)->execute($account);
    workMailboxImportQueueUntilEmpty();

    $imported = __('filament/notifications/mailbox-import-complete.imported_with_calendar', [
        'emails' => trans_choice('filament/notifications/mailbox-import-complete.imported_emails', 2, ['count' => 2]),
        'events' => trans_choice('filament/notifications/mailbox-import-complete.imported_calendar_events', 2, ['count' => 2]),
    ]);
    $failures = trans_choice('filament/notifications/mailbox-import-complete.failed_messages', 1, ['count' => 1]);
    $notification = $user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->sole();

    expect($account->emails()->count())->toBe(2)
        ->and($account->meetings()->count())->toBe(2)
        ->and(PresentedMailboxImport::of($notification)['body'])->toBe(__('filament/notifications/mailbox-import-complete.body_with_issues', [
            'imported' => $imported,
            'failures' => $failures,
            'email' => $account->email_address,
        ]))
        ->and(PresentedMailboxImport::of($notification)['body'])->not->toContain(trans_choice('filament/notifications/mailbox-import-complete.imported_emails', 3, ['count' => 3]))
        ->and(PresentedMailboxImport::of($notification)['body'])->not->toContain(trans_choice('filament/notifications/mailbox-import-complete.imported_emails', 4, ['count' => 4]));
});

it('does not complete the import while retried store jobs are still running', function (): void {
    $user = mailboxImportNotificationUser();
    $account = mailboxImportNotificationAccount($user, ['sync_cursor' => 'history-done']);
    $batchId = attachHistoryImportBatch($account);

    resolve(MailboxHistoryImportService::class)->markAwaitingRetrySuccessNotice($batchId);

    DB::table('job_batches')->where('id', $batchId)->update([
        'total_jobs' => 3,
        'pending_jobs' => 2,
        'failed_jobs' => 2,
        'failed_job_ids' => json_encode(['failed-uuid-1', 'failed-uuid-2']),
        'finished_at' => null,
    ]);

    resolve(CompleteMailboxHistoryImportAction::class)->execute((string) $account->getKey(), $batchId);

    expect($user->notifications()->count())->toBe(0);
});

it('does not complete the import until every batch job has finished its current attempt', function (): void {
    $user = mailboxImportNotificationUser();
    $account = mailboxImportNotificationAccount($user, ['sync_cursor' => 'history-done']);
    $batchId = attachHistoryImportBatch($account);

    DB::table('job_batches')->where('id', $batchId)->update([
        'total_jobs' => 3,
        'pending_jobs' => 2,
        'failed_jobs' => 1,
        'failed_job_ids' => json_encode(['failed-uuid-1']),
        'finished_at' => null,
    ]);

    resolve(CompleteMailboxHistoryImportAction::class)->execute((string) $account->getKey(), $batchId);

    expect($user->notifications()->count())->toBe(0);
});

it('does not send duplicate import notices from repeated completion callbacks or retry clicks', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, ['sync_cursor' => 'history-done']);
    $batchId = attachHistoryImportBatch($account);

    bindMailboxImportMailService([], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('fail-1')->andThrow(new RuntimeException('Provider unavailable'));
    });

    $job = new StoreEmailJob($account, 'fail-1');
    $job->maxExceptions = 1;
    Bus::findBatch($batchId)->add([$job]);
    workMailboxImportQueueUntilEmpty();

    resolve(CompleteMailboxHistoryImportAction::class)->execute((string) $account->getKey(), $batchId);
    resolve(CompleteMailboxHistoryImportAction::class)->execute((string) $account->getKey(), $batchId);

    foreach (Bus::findBatch($batchId)->options['finally'] as $callback) {
        $callback(Bus::findBatch($batchId));
    }

    expect($user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->count())->toBe(1);

    expect(resolve(RetryMailboxHistoryImportFailuresAction::class)->execute($user, $account->fresh(), $batchId))->toBeTrue();

    expect(resolve(RetryMailboxHistoryImportFailuresAction::class)->execute($user, $account->fresh(), $batchId))->toBeFalse()
        ->and($user->notifications()->count())->toBe(1)
        ->and($user->notifications()->sole()->data['kind'])->toBe('partial');
});

it('does not repeat the import summary after the notice is dismissed', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, [
        'capabilities' => ['email' => true, 'calendar' => true],
    ]);

    bindMailboxImportMailService(['ok-1'], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-1')->andReturn(mailboxImportFetchedEmail('ok-1'));
    });
    bindMailboxImportCalendarService([mailboxImportCalendarEvent('evt-1')]);

    resolve(StartMailboxHistoryImportAction::class)->execute($account);
    workMailboxImportQueueUntilEmpty();

    expect($user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->count())->toBe(1)
        ->and(queuedMailboxImportMailCount())->toBe(1);

    $user->notifications()->delete();

    (new IncrementalCalendarSyncJob($account->fresh()))->handle(resolve(CalendarServiceFactoryInterface::class));
    workMailboxImportQueueUntilEmpty();

    expect($user->notifications()->count())->toBe(0)
        ->and(queuedMailboxImportMailCount())->toBe(1);
});

it('sends no import summary when a mailbox is imported again', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user);

    bindMailboxImportMailService(['ok-1'], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-1')->andReturn(mailboxImportFetchedEmail('ok-1'));
    });

    resolve(StartMailboxHistoryImportAction::class)->execute($account);
    workMailboxImportQueueUntilEmpty();

    $firstBatchId = $account->fresh()->history_import_batch_id;

    bindMailboxImportMailService(['ok-1', 'ok-2'], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-2')->andReturn(mailboxImportFetchedEmail('ok-2'));
    });

    resolve(StartMailboxHistoryImportAction::class)->execute($account->fresh());
    workMailboxImportQueueUntilEmpty();

    expect($account->fresh()->history_import_batch_id)->not->toBe($firstBatchId)
        ->and($account->emails()->count())->toBe(2)
        ->and($user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->count())->toBe(1)
        ->and($user->notifications()->sole()->data['batch_id'])->toBe($firstBatchId)
        ->and(queuedMailboxImportMailCount())->toBe(1);
});

it('sends no recovery notice when a repeated import repairs its calendar failure', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, [
        'capabilities' => ['email' => true, 'calendar' => true],
    ]);

    bindMailboxImportMailService(['ok-1'], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-1')->andReturn(mailboxImportFetchedEmail('ok-1'));
    });
    bindMailboxImportCalendarService([mailboxImportCalendarEvent('evt-1')]);

    resolve(StartMailboxHistoryImportAction::class)->execute($account);
    workMailboxImportQueueUntilEmpty();

    bindMailboxImportCalendarService(fetchDeltaException: new RuntimeException('Calendar API unavailable'));

    resolve(StartMailboxHistoryImportAction::class)->execute($account->fresh());
    workMailboxImportQueueUntilEmpty(tries: 1);

    expect($account->fresh()->showsMailboxHistoryImportFailureSummary())->toBeTrue();

    bindMailboxImportCalendarService([mailboxImportCalendarEvent('evt-2')]);

    (new IncrementalCalendarSyncJob($account->fresh()))->handle(resolve(CalendarServiceFactoryInterface::class));
    workMailboxImportQueueUntilEmpty();

    $notification = $user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->sole();

    expect($account->fresh()->showsMailboxHistoryImportFailureSummary())->toBeFalse()
        ->and($notification->data['kind'])->toBe('complete')
        ->and(queuedMailboxImportMailCount())->toBe(1);
});

it('does not carry calendar failures from a previous import into a new import summary', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, [
        'capabilities' => ['email' => true, 'calendar' => true],
    ]);
    $import = resolve(MailboxHistoryImportService::class);
    $import->recordCalendarFailures((string) $account->getKey(), 5);

    bindMailboxImportMailService(['ok-1'], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-1')->andReturn(mailboxImportFetchedEmail('ok-1'));
    });
    bindMailboxImportCalendarService([mailboxImportCalendarEvent('evt-1')]);

    resolve(StartMailboxHistoryImportAction::class)->execute($account->fresh());
    workMailboxImportQueueUntilEmpty();

    $notification = $user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->sole();
    $imported = __('filament/notifications/mailbox-import-complete.imported_with_calendar', [
        'emails' => trans_choice('filament/notifications/mailbox-import-complete.imported_emails', 1, ['count' => 1]),
        'events' => trans_choice('filament/notifications/mailbox-import-complete.imported_calendar_events', 1, ['count' => 1]),
    ]);

    expect($account->fresh()->history_import_batch_id)->not->toBeNull()
        ->and($notification->data['kind'])->toBe('complete')
        ->and(PresentedMailboxImport::of($notification)['body'])->toBe(__('filament/notifications/mailbox-import-complete.body', [
            'imported' => $imported,
            'email' => $account->email_address,
            'failures' => '',
        ]))
        ->and(PresentedMailboxImport::of($notification)['body'])->not->toContain(trans_choice(
            'filament/notifications/mailbox-import-complete.failed_calendar_events',
            5,
            ['count' => 5],
        ));
});

it('clears calendar failures after a later calendar sync stores the missing events', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, [
        'capabilities' => ['email' => true, 'calendar' => true],
        'sync_cursor' => 'history-done',
        'calendar_sync_cursor' => 'calendar-token',
    ]);
    $batchId = attachHistoryImportBatch($account);
    $import = resolve(MailboxHistoryImportService::class);
    $import->recordCalendarFailures($batchId, 2);
    $import->recordCalendarFailures((string) $account->getKey(), 2);

    $service = Mockery::mock(CalendarServiceInterface::class);
    $service->shouldReceive('fetchDelta')->once()->with('calendar-token')
        ->andReturn(new CalendarSyncResult(events: [mailboxImportCalendarEvent('evt-recovered')], nextSyncToken: 'calendar-done'));
    $factory = Mockery::mock(CalendarServiceFactoryInterface::class);
    $factory->shouldReceive('make')->once()->andReturn($service);
    app()->instance(CalendarServiceFactoryInterface::class, $factory);

    (new IncrementalCalendarSyncJob($account))->handle($factory);
    workMailboxImportQueueUntilEmpty();

    expect($import->calendarFailureCount($batchId))->toBe(0)
        ->and($account->meetings()->count())->toBe(1);

    $notification = $user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->sole();

    expect($notification->data['kind'])->toBe('complete')
        ->and(PresentedMailboxImport::of($notification)['body'])->not->toContain(trans_choice(
            'filament/notifications/mailbox-import-complete.failed_calendar_events',
            2,
            ['count' => 2],
        ));
});

it('sends a recovery notice when a worker finishes during the retry request', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, ['sync_cursor' => 'history-done']);
    $batchId = attachHistoryImportBatch($account);

    bindMailboxImportMailService([], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->once()->ordered()->andThrow(new RuntimeException('Provider unavailable'));
        $service->shouldReceive('fetchMessage')->once()->ordered()->andReturn(mailboxImportFetchedEmail('fail-1'));
    });

    $job = new StoreEmailJob($account, 'fail-1');
    $job->maxExceptions = 1;
    Bus::findBatch($batchId)->add([$job]);
    workMailboxImportQueueOnce();

    expect($user->notifications()->sole()->data['kind'])->toBe('partial');

    $workedDuringRetry = false;
    Event::listen(QueryExecuted::class, function (QueryExecuted $query) use (&$workedDuringRetry): void {
        if ($workedDuringRetry || ! str_contains(strtolower($query->sql), 'insert into') || ! str_contains($query->sql, 'jobs')) {
            return;
        }

        $workedDuringRetry = true;

        Artisan::call('queue:work', [
            'connection' => 'database',
            '--queue' => 'emails-import,emails-sync',
            '--once' => true,
            '--sleep' => 0,
            '--stop-when-empty' => true,
        ]);
    });

    expect(resolve(RetryMailboxHistoryImportFailuresAction::class)->execute($user, $account->fresh(), $batchId))->toBeTrue()
        ->and($workedDuringRetry)->toBeTrue();

    $notifications = $user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->get();

    expect($account->emails()->count())->toBe(1)
        ->and($notifications)->toHaveCount(1)
        ->and($notifications->pluck('data.kind')->all())->toBe(['retry_success'])
        ->and(resolve(MailboxHistoryImportService::class)->hasAwaitingRetrySuccessNotice($batchId))->toBeFalse();
});

it('does not send the import summary after the calendar progress marker expires', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, [
        'capabilities' => ['email' => true, 'calendar' => true],
    ]);

    resolve(StartMailboxHistoryImportAction::class)->execute($account);
    $account->refresh();
    $batchId = (string) $account->history_import_batch_id;

    $account->update(['sync_cursor' => 'history-done']);
    resolve(MailboxHistoryImportService::class)->markHistoryListingFinished($batchId);
    DB::table('job_batches')->where('id', $batchId)->update([
        'total_jobs' => 1,
        'pending_jobs' => 0,
        'failed_jobs' => 0,
        'finished_at' => now()->getTimestamp(),
    ]);

    MailboxSyncTracker::markCalendarFinished($account->fresh());
    $this->travel(31)->minutes();

    expect(MailboxSyncTracker::isCalendarSyncing($account->fresh()))->toBeFalse();

    resolve(CompleteMailboxHistoryImportAction::class)->execute((string) $account->getKey(), $batchId);

    expect($user->notifications()->count())->toBe(0)
        ->and($account->fresh()->calendar_sync_cursor)->toBeNull();

    DB::table('jobs')->delete();
    bindMailboxImportCalendarService([mailboxImportCalendarEvent('evt-1')]);
    (new InitialCalendarSyncJob($account->fresh()))->handle(resolve(CalendarServiceFactoryInterface::class));
    workMailboxImportQueueUntilEmpty();

    expect($account->fresh()->calendar_sync_cursor)->toBe('calendar-done')
        ->and($user->notifications()->sole()->data['kind'])->toBe('complete');
});

it('does not send the import summary while an expired calendar cursor rebuilds', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, [
        'capabilities' => ['email' => true, 'calendar' => true],
        'calendar_sync_cursor' => 'stale-token',
    ]);

    bindMailboxImportMailService(['ok-1'], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-1')->andReturn(mailboxImportFetchedEmail('ok-1'));
    });
    bindMailboxImportCalendarService(
        [mailboxImportCalendarEvent('evt-1')],
        fetchDeltaException: CalendarSyncTokenExpired::forAccount($account->getKey()),
    );

    resolve(StartMailboxHistoryImportAction::class)->execute($account);

    $sawExpiredCursorHandoff = false;

    while (DB::table('jobs')->whereIn('queue', ['emails-import', 'emails-sync'])->exists()) {
        $account->refresh();
        $initialQueued = DB::table('jobs')->whereIn('queue', ['emails-import', 'emails-sync'])->get()->contains(function (object $job): bool {
            $payload = json_decode((string) $job->payload, true);

            return is_array($payload) && str_contains((string) ($payload['displayName'] ?? ''), class_basename(InitialCalendarSyncJob::class));
        });

        if ($account->sync_cursor !== null
            && $account->calendar_sync_cursor === null
            && $initialQueued
            && $user->notifications()->count() === 0) {
            $sawExpiredCursorHandoff = true;
            resolve(CompleteMailboxHistoryImportAction::class)->execute(
                (string) $account->getKey(),
                (string) $account->history_import_batch_id,
            );
            expect($user->notifications()->count())->toBe(0);
        }

        workMailboxImportQueueOnce();
    }

    expect($sawExpiredCursorHandoff)->toBeTrue()
        ->and($account->fresh()->calendar_sync_cursor)->toBe('calendar-done')
        ->and($user->notifications()->sole()->data['kind'])->toBe('complete');
});

it('sends one recovery notice after a calendar-only failure is repaired', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, [
        'capabilities' => ['email' => true, 'calendar' => true],
    ]);

    bindMailboxImportMailService(['ok-1'], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-1')->andReturn(mailboxImportFetchedEmail('ok-1'));
    });
    bindMailboxImportCalendarService(initialSyncException: new RuntimeException('Calendar API unavailable'));

    resolve(StartMailboxHistoryImportAction::class)->execute($account);
    workMailboxImportQueueUntilEmpty(tries: 1);

    expect($user->notifications()->sole()->data['kind'])->toBe('partial')
        ->and($account->fresh()->calendar_sync_cursor)->toBeNull()
        ->and($account->fresh()->status)->toBe(EmailAccountStatus::ACTIVE)
        ->and($account->fresh()->showsMailboxHistoryImportFailureSummary())->toBeTrue();

    bindMailboxImportCalendarService();
    retryMailboxImportFromNotification($account->fresh());

    expect(mailboxImportQueueContains(InitialCalendarSyncJob::class))->toBeTrue()
        ->and(mailboxImportQueueContains(StoreEmailJob::class))->toBeFalse();

    workMailboxImportQueueUntilEmpty(tries: 1);

    $notifications = $user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->get();
    $retrySuccess = $notifications->first(
        fn ($notification): bool => ($notification->data['kind'] ?? null) === 'retry_success',
    );

    expect($account->fresh()->calendar_sync_cursor)->toBe('calendar-done')
        ->and($account->fresh()->showsMailboxHistoryImportFailureSummary())->toBeFalse()
        ->and($notifications)->toHaveCount(1)
        ->and($notifications->pluck('data.kind')->all())->toBe(['retry_success'])
        ->and($retrySuccess)->not->toBeNull()
        ->and(collect(PresentedMailboxImport::of($retrySuccess)['actions'])->pluck('name')->all())->toBe(['openInbox']);
});

it('reports a calendar API failure on re-import when the mailbox already has a cursor', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, [
        'capabilities' => ['email' => true, 'calendar' => true],
        'calendar_sync_cursor' => 'calendar-token',
    ]);

    bindMailboxImportMailService(['ok-1'], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-1')->andReturn(mailboxImportFetchedEmail('ok-1'));
    });
    bindMailboxImportCalendarService(fetchDeltaException: new RuntimeException('Calendar API unavailable'));

    resolve(StartMailboxHistoryImportAction::class)->execute($account);
    workMailboxImportQueueUntilEmpty(tries: 1);

    $notification = $user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->sole();

    expect($notification->data['kind'])->toBe('partial')
        ->and(PresentedMailboxImport::of($notification)['title'])->toBe(__('filament/notifications/mailbox-import-complete.title_with_issues'))
        ->and($account->fresh()->calendar_sync_cursor)->toBe('calendar-token')
        ->and($account->fresh()->status)->toBe(EmailAccountStatus::ACTIVE)
        ->and($account->fresh()->last_error)->toBe('Calendar API unavailable')
        ->and($account->fresh()->showsMailboxHistoryImportFailureSummary())->toBeTrue()
        ->and(resolve(MailboxHistoryImportService::class)->calendarFailureCount((string) $account->fresh()->history_import_batch_id))->toBe(1);
});

it('retries a calendar API failure from the notification without requeueing email jobs', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, [
        'capabilities' => ['email' => true, 'calendar' => true],
        'calendar_sync_cursor' => 'calendar-token',
    ]);

    bindMailboxImportMailService(['ok-1'], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-1')->andReturn(mailboxImportFetchedEmail('ok-1'));
    });
    bindMailboxImportCalendarService(fetchDeltaException: new RuntimeException('Calendar API unavailable'));

    resolve(StartMailboxHistoryImportAction::class)->execute($account);
    workMailboxImportQueueUntilEmpty(tries: 1);

    bindMailboxImportCalendarService();
    retryMailboxImportFromNotification($account->fresh());

    expect(mailboxImportQueueContains(InitialCalendarSyncJob::class))->toBeTrue()
        ->and(mailboxImportQueueContains(StoreEmailJob::class))->toBeFalse()
        ->and(mailboxImportQueueContains(IncrementalCalendarSyncJob::class))->toBeFalse();

    workMailboxImportQueueUntilEmpty(tries: 1);

    $notifications = $user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->get();

    expect($account->fresh()->calendar_sync_cursor)->toBe('calendar-done')
        ->and($account->fresh()->showsMailboxHistoryImportFailureSummary())->toBeFalse()
        ->and($notifications)->toHaveCount(1)
        ->and($notifications->pluck('data.kind')->all())->toBe(['retry_success']);
});

it('queues calendar retry when the dispatched job is not in the database jobs table', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, [
        'capabilities' => ['email' => true, 'calendar' => true],
        'calendar_sync_cursor' => 'calendar-token',
    ]);

    bindMailboxImportMailService(['ok-1'], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-1')->andReturn(mailboxImportFetchedEmail('ok-1'));
    });
    bindMailboxImportCalendarService(fetchDeltaException: new RuntimeException('Calendar API unavailable'));

    resolve(StartMailboxHistoryImportAction::class)->execute($account);
    workMailboxImportQueueUntilEmpty(tries: 1);

    Queue::fake();
    retryMailboxImportFromNotification($account->fresh());

    Queue::assertPushed(InitialCalendarSyncJob::class);
    expect(DB::table('jobs')->whereIn('queue', ['emails-import', 'emails-sync'])->count())->toBe(0)
        ->and($account->fresh()->calendar_sync_cursor)->toBeNull()
        ->and($user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->count())->toBe(1)
        ->and($user->notifications()->sole()->data['kind'])->toBe('partial');
});

it('does not complete a history import retry from a concurrent incremental sync', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, [
        'capabilities' => ['email' => true, 'calendar' => true],
        'calendar_sync_cursor' => 'calendar-token',
    ]);

    bindMailboxImportMailService(['ok-1'], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-1')->andReturn(mailboxImportFetchedEmail('ok-1'));
    });
    bindMailboxImportCalendarService(fetchDeltaException: new RuntimeException('Calendar API unavailable'));

    resolve(StartMailboxHistoryImportAction::class)->execute($account);
    workMailboxImportQueueUntilEmpty(tries: 1);

    bindMailboxImportCalendarService(events: [mailboxImportCalendarEvent('concurrent-delta')]);
    retryMailboxImportFromNotification($account->fresh());

    $batchId = (string) $account->fresh()->history_import_batch_id;
    $factory = Mockery::mock(CalendarServiceFactoryInterface::class);
    $factory->shouldReceive('make')->never();

    (new IncrementalCalendarSyncJob($account->fresh()))->handle($factory);

    expect($account->fresh()->calendar_sync_cursor)->toBeNull()
        ->and(resolve(MailboxHistoryImportService::class)->isCalendarImportPending($batchId))->toBeTrue()
        ->and(mailboxImportQueueContains(InitialCalendarSyncJob::class))->toBeTrue()
        ->and($user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->count())->toBe(1)
        ->and($user->notifications()->sole()->data['kind'])->toBe('partial');
});

it('retries email and calendar together then recovers only after both succeed', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, [
        'capabilities' => ['email' => true, 'calendar' => true],
        'calendar_sync_cursor' => 'calendar-token',
    ]);

    bindMailboxImportMailService(['ok-1', 'fail-1'], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-1')->andReturn(mailboxImportFetchedEmail('ok-1'));
        $service->shouldReceive('fetchMessage')->with('fail-1')->andThrow(new RuntimeException('Provider unavailable'));
    });
    bindMailboxImportCalendarService(fetchDeltaException: new RuntimeException('Calendar API unavailable'));

    resolve(StartMailboxHistoryImportAction::class)->execute($account);
    workMailboxImportQueueUntilEmpty(tries: 1);

    expect($user->notifications()->sole()->data['kind'])->toBe('partial')
        ->and($account->emails()->count())->toBe(1)
        ->and($account->fresh()->showsMailboxHistoryImportFailureSummary())->toBeTrue();

    bindMailboxImportMailService([], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('fail-1')->andReturn(mailboxImportFetchedEmail('fail-1'));
    });
    bindMailboxImportCalendarService(initialSyncException: new RuntimeException('Calendar API unavailable'));

    retryMailboxImportFromNotification($account->fresh());

    expect(mailboxImportQueueContains(StoreEmailJob::class))->toBeTrue()
        ->and(mailboxImportQueueContains(InitialCalendarSyncJob::class))->toBeTrue()
        ->and(mailboxImportQueueContains(IncrementalCalendarSyncJob::class))->toBeFalse();

    workMailboxImportQueueUntilEmpty(tries: 1);

    expect($account->emails()->count())->toBe(2)
        ->and($account->fresh()->calendar_sync_cursor)->toBeNull()
        ->and($account->fresh()->showsMailboxHistoryImportFailureSummary())->toBeTrue()
        ->and($user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->count())->toBe(1);

    bindMailboxImportCalendarService();
    retryMailboxImportFromNotification($account->fresh());

    expect(mailboxImportQueueContains(InitialCalendarSyncJob::class))->toBeTrue()
        ->and(mailboxImportQueueContains(StoreEmailJob::class))->toBeFalse()
        ->and(mailboxImportQueueContains(IncrementalCalendarSyncJob::class))->toBeFalse();

    workMailboxImportQueueUntilEmpty(tries: 1);

    $notifications = $user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->get();

    expect($account->fresh()->showsMailboxHistoryImportFailureSummary())->toBeFalse()
        ->and($notifications)->toHaveCount(1)
        ->and($notifications->pluck('data.kind')->all())->toBe(['retry_success']);
});

it('keeps retry queued when Retry is clicked again while calendar recovery is in flight', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, [
        'capabilities' => ['email' => true, 'calendar' => true],
        'calendar_sync_cursor' => 'calendar-token',
    ]);

    bindMailboxImportMailService(['ok-1'], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-1')->andReturn(mailboxImportFetchedEmail('ok-1'));
    });
    bindMailboxImportCalendarService(fetchDeltaException: new RuntimeException('Calendar API unavailable'));

    resolve(StartMailboxHistoryImportAction::class)->execute($account);
    workMailboxImportQueueUntilEmpty(tries: 1);

    bindMailboxImportCalendarService();
    retryMailboxImportFromNotification($account->fresh());

    expect(DB::table('jobs')->whereIn('queue', ['emails-import', 'emails-sync'])->count())->toBe(1);

    retryMailboxImportFromNotification($account->fresh());

    expect(DB::table('jobs')->whereIn('queue', ['emails-import', 'emails-sync'])->count())->toBe(1)
        ->and($user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->count())->toBe(1);

    workMailboxImportQueueUntilEmpty(tries: 1);

    expect($user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->count())->toBe(1)
        ->and($user->notifications()->sole()->data['kind'])->toBe('retry_success');
});

it('does not retry calendar work when the mailbox needs reconnection', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, [
        'capabilities' => ['email' => true, 'calendar' => true],
        'calendar_sync_cursor' => 'calendar-token',
    ]);

    bindMailboxImportMailService(['ok-1'], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-1')->andReturn(mailboxImportFetchedEmail('ok-1'));
    });
    bindMailboxImportCalendarService(fetchDeltaException: new RuntimeException('invalid_grant'));

    resolve(StartMailboxHistoryImportAction::class)->execute($account);
    workMailboxImportQueueUntilEmpty(tries: 1);

    expect($account->fresh()->status)->toBe(EmailAccountStatus::REAUTH_REQUIRED)
        ->and($account->fresh()->showsMailboxHistoryImportFailureSummary())->toBeTrue();

    expect(resolve(RetryMailboxHistoryImportFailuresAction::class)->execute($user, $account->fresh(), (string) $account->fresh()->history_import_batch_id))->toBeFalse();

    expect(DB::table('jobs')->whereIn('queue', ['emails-import', 'emails-sync'])->count())->toBe(0)
        ->and($account->fresh()->status)->toBe(EmailAccountStatus::REAUTH_REQUIRED)
        ->and($user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->count())->toBe(1);
});

it('keeps the reconnect reason when a calendar sync queued before the token was rejected runs after it', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user, [
        'capabilities' => ['email' => true, 'calendar' => true],
    ]);

    bindMailboxImportMailService(['ok-1'], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-1')->andReturn(mailboxImportFetchedEmail('ok-1'));
    });
    bindMailboxImportCalendarService([mailboxImportCalendarEvent('evt-1')]);

    resolve(StartMailboxHistoryImportAction::class)->execute($account);
    workMailboxImportQueueUntilEmpty();

    $queuedCalendarSync = new IncrementalCalendarSyncJob($account->fresh());
    $reason = 'Microsoft token refresh failed: invalid_grant (no refresh token stored; account must re-authenticate)';

    (new IncrementalEmailSyncJob($account->fresh()))->failed(new RuntimeException($reason));
    $queuedCalendarSync->handle(resolve(CalendarServiceFactoryInterface::class));

    expect($account->fresh())
        ->status->toBe(EmailAccountStatus::REAUTH_REQUIRED)
        ->last_error->toBe($reason);
});

it('does not retry another users mailbox from the notification action', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);

    $owner = mailboxImportNotificationUser();
    $account = mailboxImportNotificationAccount($owner, ['sync_cursor' => 'history-done']);
    $batchId = attachHistoryImportBatch($account);

    bindMailboxImportMailService([], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->andThrow(new RuntimeException('Provider unavailable'));
    });

    $job = new StoreEmailJob($account, 'fail-1');
    $job->maxExceptions = 1;
    Bus::findBatch($batchId)->add([$job]);
    workMailboxImportQueueOnce();

    expect($owner->notifications()->count())->toBe(1);

    Livewire::test(EmailAccessNotificationHandler::class)
        ->dispatch('retry-mailbox-history-import', accountId: (string) $account->getKey(), batchId: $batchId);

    expect(DB::table('jobs')->whereIn('queue', ['emails-import', 'emails-sync'])->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(1);
});

it('keeps delayed mail counts at the snapshot taken when the import finished', function (): void {
    config()->set('queue.default', 'database');
    $user = mailboxImportNotificationUser();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);
    $account = mailboxImportNotificationAccount($user);

    bindMailboxImportMailService(['ok-1'], function (MailServiceInterface $service): void {
        $service->shouldReceive('fetchMessage')->with('ok-1')->andReturn(mailboxImportFetchedEmail('ok-1'));
    });

    resolve(StartMailboxHistoryImportAction::class)->execute($account);
    workMailboxImportQueueUntilEmpty();

    $databaseNotification = $user->notifications()->where('type', MailboxHistoryImportCompletedNotification::class)->sole();
    $queuedMail = new MailboxHistoryImportCompletedNotification(
        $account->fresh(),
        $account->history_import_batch_id,
    );

    Email::factory()->create([
        'connected_account_id' => $account->getKey(),
        'workspace_id' => $account->workspace_id,
        'user_id' => $account->user_id,
        'provider_message_id' => 'later-sync',
    ]);

    $imported = __('filament/notifications/mailbox-import-complete.imported_without_calendar', [
        'emails' => trans_choice('filament/notifications/mailbox-import-complete.imported_emails', 1, ['count' => 1]),
    ]);

    expect($account->fresh()->emails()->count())->toBe(2)
        ->and(PresentedMailboxImport::of($databaseNotification)['body'])->toBe(__('filament/notifications/mailbox-import-complete.body', [
            'imported' => $imported,
            'email' => $account->email_address,
            'failures' => '',
        ]));

    assertMailboxImportMail(
        $user,
        $queuedMail,
        __('filament/notifications/mailbox-import-complete.mail.subject'),
        __('filament/notifications/mailbox-import-complete.mail.line', [
            'imported' => $imported,
            'email' => $account->email_address,
            'failures' => '',
        ]),
    );
});
