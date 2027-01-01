<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Relaticle\EmailIntegration\Http\Controllers\MailboxController;
use Relaticle\EmailIntegration\Http\Presenters\MailboxCard;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Services\MailboxHistoryImportService;
use Relaticle\EmailIntegration\Services\MailboxSyncTracker;

function mailboxCardOf(User $user): array
{
    return test()->get("/app/{$user->currentWorkspace->slug}/workspace/email")->assertOk()->inertiaProps('mailboxes.0');
}

mutates(
    MailboxController::class,
    MailboxCard::class,
    ConnectedAccount::class,
    MailboxHistoryImportService::class,
    MailboxSyncTracker::class,
);

it('shows the imported count instead of a percent while the mailbox is still being listed', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $user->currentWorkspace->getKey(),
        'user_id' => $user->getKey(),
        'sync_cursor' => null,
    ]));
    setHistoryImportBatchProgress(attachHistoryImportBatch($account), 40, 28);

    expect(mailboxCardOf($user))
        ->isSyncing->toBeTrue()
        ->progress->toBe(['percent' => null, 'text' => trans_choice('filament/pages/email-accounts.importing_count', 12, ['count' => 12]), 'shows' => true]);
});

it('shows in sync after the mailbox cursor is written', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $user->currentWorkspace->getKey(),
        'user_id' => $user->getKey(),
        'sync_cursor' => 'history-1',
        'last_synced_at' => now(),
    ]));

    expect(mailboxCardOf($user))
        ->isSyncing->toBeFalse()
        ->progress->toBeNull()
        ->and(mailboxCardOf($user)['status']['label'])->toBe(__('filament/pages/email-accounts.in_sync'));
});

it('picks up a new batch percent when the accounts list is read again', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $user->currentWorkspace->getKey(),
        'user_id' => $user->getKey(),
        'sync_cursor' => 'history-done',
    ]));
    $batchId = attachHistoryImportBatch($account);
    setHistoryImportBatchProgress($batchId, 387, 387);

    expect(mailboxCardOf($user)['progress']['percent'])->toBe(0);

    DB::table('job_batches')->where('id', $batchId)->update([
        'pending_jobs' => 363,
    ]);

    expect(mailboxCardOf($user)['progress'])->percent->toBe(6)->text->toBe(__('filament/pages/email-accounts.importing_percent', ['percent' => 6]));
});

it('shows no percent before store jobs exist on the history import batch', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $user->currentWorkspace->getKey(),
        'user_id' => $user->getKey(),
        'sync_cursor' => null,
        'initial_sync_imported' => 8,
        'initial_sync_estimated' => 100,
    ]));
    attachHistoryImportBatch($account);

    expect(mailboxCardOf($user))
        ->isSyncing->toBeTrue()
        ->and(mailboxCardOf($user)['progress']['percent'])->toBeNull();
});

it('keeps import progress below 100% while calendar history continues after email listing finishes', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $user->currentWorkspace->getKey(),
        'user_id' => $user->getKey(),
        'capabilities' => ['email' => true, 'calendar' => true],
        'sync_cursor' => 'history-done',
        'calendar_sync_cursor' => null,
        'initial_sync_imported' => 40,
        'initial_sync_estimated' => 40,
    ]));
    $batchId = attachHistoryImportBatch($account);
    setHistoryImportBatchProgress($batchId, 40, 0);
    DB::table('job_batches')->where('id', $batchId)->update([
        'finished_at' => now()->getTimestamp(),
    ]);

    resolve(MailboxHistoryImportService::class)->markCalendarImportPending($batchId);
    MailboxSyncTracker::markCalendarStarted($account);

    expect(mailboxCardOf($user))
        ->isSyncing->toBeTrue()
        ->and(mailboxCardOf($user)['progress'])->percent->toBe(50)->text->toBe(__('filament/pages/email-accounts.importing_percent', ['percent' => 50]));
});

it('combines email and calendar as equal halves of the history import percent', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $user->currentWorkspace->getKey(),
        'user_id' => $user->getKey(),
        'capabilities' => ['email' => true, 'calendar' => true],
        'sync_cursor' => 'history-done',
        'calendar_sync_cursor' => null,
        'initial_calendar_sync_imported' => 25,
    ]));
    $batchId = attachHistoryImportBatch($account);
    setHistoryImportBatchProgress($batchId, 100, 50);
    DB::table('job_batches')->where('id', $batchId)->update([
        'finished_at' => null,
    ]);

    $import = resolve(MailboxHistoryImportService::class);
    $import->markCalendarImportPending($batchId);
    $import->addCalendarDiscovered($batchId, 50);
    MailboxSyncTracker::markCalendarStarted($account);
    MailboxSyncTracker::setCalendarRunTotal($account, 50);

    for ($i = 0; $i < 25; $i++) {
        MailboxSyncTracker::bumpCalendarProcessed($account);
    }

    expect(mailboxCardOf($user))
        ->isSyncing->toBeTrue()
        ->and(mailboxCardOf($user)['progress']['percent'])->toBe(50);
});

it('does not drop history import percent when more calendar events are discovered', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $user->currentWorkspace->getKey(),
        'user_id' => $user->getKey(),
        'capabilities' => ['email' => true, 'calendar' => true],
        'sync_cursor' => 'history-done',
        'calendar_sync_cursor' => null,
    ]));
    $batchId = attachHistoryImportBatch($account);
    setHistoryImportBatchProgress($batchId, 100, 0);
    DB::table('job_batches')->where('id', $batchId)->update([
        'finished_at' => now()->getTimestamp(),
    ]);

    $import = resolve(MailboxHistoryImportService::class);
    $import->markCalendarImportPending($batchId);
    $import->addCalendarDiscovered($batchId, 40);
    MailboxSyncTracker::markCalendarStarted($account);
    MailboxSyncTracker::setCalendarRunTotal($account, 40);

    for ($i = 0; $i < 40; $i++) {
        MailboxSyncTracker::bumpCalendarProcessed($account);
    }

    expect($import->progressPercent($account->fresh()))->toBe(99);

    $import->addCalendarDiscovered($batchId, 60);
    MailboxSyncTracker::addCalendarRunTotal($account, 60);

    expect($import->progressPercent($account->fresh()))->toBe(99);
});

it('counts a failed store job once when reporting import progress', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $user->currentWorkspace->getKey(),
        'user_id' => $user->getKey(),
        'sync_cursor' => 'history-done',
    ]));
    $batchId = attachHistoryImportBatch($account);
    setHistoryImportBatchProgress($batchId, 10, 4);
    DB::table('job_batches')->where('id', $batchId)->update([
        'failed_jobs' => 2,
        'failed_job_ids' => json_encode(['failed-1', 'failed-2']),
    ]);

    expect(mailboxCardOf($user)['progress']['percent'])->toBe(60);
});

it('treats a batch whose only pending jobs failed again after a retry as complete', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $user->currentWorkspace->getKey(),
        'user_id' => $user->getKey(),
        'sync_cursor' => 'history-1',
    ]));
    $batchId = attachHistoryImportBatch($account);
    setHistoryImportBatchProgress($batchId, 10, 3);
    DB::table('job_batches')->where('id', $batchId)->update([
        'failed_jobs' => 7,
        'failed_job_ids' => json_encode(['failed-1', 'failed-2', 'failed-3']),
    ]);

    expect(resolve(MailboxHistoryImportService::class)->isRunning($account->fresh()))->toBeFalse();
});

it('shows the syncing badge and initial import count on the accounts page', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $user->currentWorkspace->getKey(),
        'user_id' => $user->getKey(),
        'sync_cursor' => null,
        'initial_sync_imported' => 57,
        'initial_sync_estimated' => 100,
    ]));

    expect(mailboxCardOf($user))
        ->email->toBe($account->email_address)
        ->isSyncing->toBeTrue()
        ->and(mailboxCardOf($user)['progress']['text'])->toBe(trans_choice('filament/pages/email-accounts.importing_count', 57, ['count' => 57]));
});

it('does not show an importing mailbox on the people or companies list', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $user->currentWorkspace->getKey(),
        'user_id' => $user->getKey(),
        'email_address' => 'sync-status@example.com',
        'sync_cursor' => null,
        'initial_sync_imported' => 643,
        'initial_sync_estimated' => 1128,
    ]));

    $this->get(route('app.people.index', $user->currentWorkspace))
        ->assertOk()
        ->assertDontSee($account->email_address);

    $this->get(route('app.companies.index', $user->currentWorkspace))
        ->assertOk()
        ->assertDontSee($account->email_address);
});
