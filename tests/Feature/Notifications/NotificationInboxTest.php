<?php

declare(strict_types=1);

use App\Actions\Notifications\ArchiveNotification;
use App\Actions\Task\NotifyTaskAssignees;
use App\Enums\Notifications\NotificationReason;
use App\Enums\Notifications\RequestOutcome;
use App\Enums\Plan;
use App\Features\EmailIntegration;
use App\Features\OnboardSeed;
use App\Models\Notification;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Inbox\Controllers\InboxController;
use App\Web\Inbox\Controllers\InboxNotificationController;
use App\Web\Inbox\Controllers\InboxRequestController;
use App\Web\Inbox\Presenters\Inbox;
use App\Web\Inbox\Presenters\InboxPanel;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\DatabaseNotification as FilamentDatabaseNotification;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Relaticle\Cloud\Billing\Notifications\ManagedInvoiceOverdueNotification;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Notifications\EmailSharedNotification;
use Relaticle\EmailIntegration\Services\EmailSharingService;
use Tests\Helpers\GroupedInboxNotification;

mutates(ArchiveNotification::class, Inbox::class, InboxController::class, InboxNotificationController::class, InboxPanel::class, InboxRequestController::class);

function assignTaskNotification(User $assignee, Workspace $workspace, string $title): void
{
    $actor = User::factory()->create();
    $workspace->users()->attach($actor, ['role' => 'member']);

    $task = Task::factory()->for($workspace)->create(['title' => $title]);
    $task->assignees()->attach($assignee);

    resolve(NotifyTaskAssignees::class)->execute($task, [$assignee->id], $actor);
}

/** @param  list<Action>  $actions */
function insertFilamentNotification(User $user, ?string $workspaceId, string $title, array $actions = []): string
{
    $id = (string) Str::uuid();

    DB::table('notifications')->insert([
        'id' => $id,
        'type' => FilamentDatabaseNotification::class,
        'notifiable_type' => $user->getMorphClass(),
        'notifiable_id' => $user->getKey(),
        'data' => json_encode(FilamentNotification::make()->title($title)->actions($actions)->getDatabaseMessage()),
        'workspace_id' => $workspaceId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

function sharedEmailNotices(User $viewer, Workspace $workspace, int $count): void
{
    $owner = User::factory()->create();
    $workspace->users()->attach($owner, ['role' => 'member']);

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $owner->id,
    ]));

    foreach (range(1, $count) as $number) {
        $email = Email::factory()->private()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $owner->id,
            'connected_account_id' => $account->getKey(),
        ]);

        resolve(EmailSharingService::class)->shareEmail($email, $owner, $viewer, EmailPrivacyTier::FULL);

        Notification::factory()->create([
            'type' => EmailSharedNotification::class,
            'notifiable_type' => $viewer->getMorphClass(),
            'notifiable_id' => $viewer->getKey(),
            'workspace_id' => $workspace->id,
            'actor_id' => $owner->id,
            'reason' => NotificationReason::Shared,
            'subject_type' => $email->getMorphClass(),
            'subject_id' => $email->getKey(),
            'data' => ['email_subject' => $email->subject],
        ]);
    }
}

beforeEach(function (): void {
    Feature::define(OnboardSeed::class, false);
    Feature::for(null)->activate(EmailIntegration::class);

    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspaceA = $this->user->currentWorkspace;
    $this->workspaceB = User::factory()->withPersonalWorkspace()->create()->currentWorkspace;
    $this->workspaceB->users()->attach($this->user, ['role' => 'member']);
    $this->user->switchWorkspace($this->workspaceA);
    $this->actingAs($this->user);

    $this->frame = "/app/{$this->workspaceA->slug}/frame";
    $this->inbox = fn (): TestResponse => $this->getJson("{$this->frame}/inbox")->assertOk();
    $this->titles = fn (?array $inbox = null): array => collect(($inbox ?? ($this->inbox)()->json())['days'])->flatMap(fn (array $day): array => array_column($day['rows'], 'title'))->all();
    $this->row = fn (string $title): array => collect(($this->inbox)()->json('days'))->flatMap(fn (array $day): array => $day['rows'])->firstWhere('title', $title);
});

function seedBellInbox(User $user, Workspace $current, Workspace $other): void
{
    assignTaskNotification($user, $current, 'Task in A');
    assignTaskNotification($user, $other, 'Task in B');
    insertFilamentNotification($user, null, 'Account level title');
}

it('counts and lists neither archived notifications nor another workspace', function (): void {
    seedBellInbox($this->user, $this->workspaceA, $this->workspaceB);
    $this->user->notifications()->where('workspace_id', $this->workspaceA->id)->update(['archived_at' => now()]);

    $inbox = ($this->inbox)()->assertJsonPath('unread', 1)->json();

    expect(($this->titles)($inbox))->toBe(['Account level title']);
});

it('keeps a notification in place when it is marked read', function (): void {
    $this->travelTo(now()->subHour());
    assignTaskNotification($this->user, $this->workspaceA, 'Older task');
    $this->travelTo(now()->addMinute());
    assignTaskNotification($this->user, $this->workspaceA, 'Newer task');
    $this->travelBack();

    $olderId = $this->user->notifications()->where('data->task_title', 'Older task')->value('id');
    $newerId = $this->user->notifications()->where('data->task_title', 'Newer task')->value('id');
    $order = fn (): array => collect(($this->inbox)()->json('days'))->flatMap(fn (array $day): array => array_column($day['rows'], 'id'))->all();

    $this->putJson("{$this->frame}/inbox/{$olderId}", ['read' => true])->assertOk();

    expect($order())->toBe([$newerId, $olderId])
        ->and(Notification::query()->findOrFail($olderId)->read_at)->not->toBeNull();
});

it('moves a collapsed notification to the top', function (): void {
    $task = Task::factory()->for($this->workspaceA)->create();

    $this->travelTo(now()->subHour());
    $this->user->notifyNow(new GroupedInboxNotification($task, 'task:1', 'first'));
    $this->travelTo(now()->addMinute());
    assignTaskNotification($this->user, $this->workspaceA, 'Newer task');
    $this->travelTo(now()->addMinute());
    $this->user->notifyNow(new GroupedInboxNotification($task, 'task:1', 'second'));
    $this->travelBack();

    $groupedId = $this->user->notifications()->where('group_key', 'task:1')->value('id');
    $ids = collect(($this->inbox)()->json('days'))->flatMap(fn (array $day): array => array_column($day['rows'], 'id'))->all();

    expect($ids[0])->toBe($groupedId)->and($ids)->toHaveCount(2);
});

it('shows a notification stored before this change with its action', function (): void {
    insertFilamentNotification($this->user, $this->workspaceA->id, 'Legacy title', [
        Action::make('open')->label('Open legacy')->url('/legacy')->markAsRead(),
    ]);

    expect(($this->row)('Legacy title')['main'])->label->toBe('Open legacy')->url->toBe('/legacy')->marksRead->toBeTrue();
});

it('names the channel that brings live updates', function (): void {
    ($this->inbox)()->assertJsonPath('channel', "App.Models.User.{$this->user->getKey()}");
});

it('archives a notification, marks it read and hides it', function (): void {
    assignTaskNotification($this->user, $this->workspaceA, 'Task in A');
    $row = $this->user->notifications()->firstOrFail();

    $this->deleteJson("{$this->frame}/inbox/{$row->id}")->assertOk()->assertJsonPath('days', [])->assertJsonPath('unread', 0);

    $row->refresh();

    expect($row->archived_at)->not->toBeNull()
        ->and($row->read_at)->not->toBeNull();
});

it('announces an archived notification by its sentence and record, as plain text', function (Closure $seed, string $ending): void {
    $id = $seed($this->user, $this->workspaceA);

    expect($this->deleteJson("{$this->frame}/inbox/{$id}")->json('announcement'))
        ->toStartWith('Archived: ')
        ->toEndWith($ending)
        ->not->toContain('&amp;', '&#039;');
})->with([
    'a task' => [function (User $user, Workspace $workspace): string {
        assignTaskNotification($user, $workspace, 'Q&A prep');

        return $user->notifications()->firstOrFail()->id;
    }, 'assigned you a task. Q&A prep'],
    'an escaped title' => [fn (User $user, Workspace $workspace): string => insertFilamentNotification($user, $workspace->id, 'Olivia O&#039;Brien shared Q&amp;A'), "Olivia O'Brien shared Q&A"],
]);

it('keeps the original read time when archiving a read notification', function (): void {
    assignTaskNotification($this->user, $this->workspaceA, 'Task in A');
    $row = $this->user->notifications()->firstOrFail();
    $this->travelTo(now()->subDay());
    $row->markAsRead();
    $readAt = $row->fresh()->read_at;
    $this->travelBack();

    $this->deleteJson("{$this->frame}/inbox/{$row->id}")->assertOk();

    expect($row->fresh()->read_at->equalTo($readAt))->toBeTrue();
});

it('groups notifications into today, yesterday and earlier by the reader\'s timezone', function (): void {
    $this->user->forceFill(['timezone' => 'Pacific/Kiritimati'])->save();

    $this->travelTo(CarbonImmutable::parse('2026-10-21 05:00:00', 'UTC'));
    assignTaskNotification($this->user, $this->workspaceA, 'Task three days');
    $this->travelTo(CarbonImmutable::parse('2026-10-22 05:00:00', 'UTC'));
    assignTaskNotification($this->user, $this->workspaceA, 'Task yesterday');
    $this->travelTo(CarbonImmutable::parse('2026-10-22 11:00:00', 'UTC'));
    assignTaskNotification($this->user, $this->workspaceA, 'Task today');
    $this->travelTo(CarbonImmutable::parse('2026-10-22 12:00:00', 'UTC'));

    $days = fn (): array => collect(($this->inbox)()->json('days'))->map(fn (array $day): array => [$day['label'], count($day['rows'])])->all();

    expect($days())->toBe([['Today', 1], ['Yesterday', 1], ['Earlier', 1]]);

    $this->user->forceFill(['timezone' => 'UTC'])->save();
    $this->actingAs($this->user->refresh());

    expect($days())->toBe([['Today', 2], ['Yesterday', 1]]);
});

it('lists the pending email access requests of the current workspace only', function (): void {
    pendingEmailAccessRequest($this->user, $this->workspaceA, 'Confidential Thread', 'Dana Whitfield');
    pendingEmailAccessRequest($this->user, $this->workspaceB, 'Elsewhere Thread', 'Priya Natarajan');

    $requests = ($this->inbox)()->assertJsonPath('pending', 1)->json('requests');

    expect($requests)->toHaveCount(1)
        ->and($requests[0])->title->toBe('Dana Whitfield requested the email and attachments')->body->toBe('Confidential Thread');
});

it('drops a request someone else already decided instead of recording an outcome', function (bool $approve, EmailAccessRequestStatus $decidedAs): void {
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Confidential Thread', 'Dana Whitfield', $decidedAs);

    $this->putJson("{$this->frame}/requests/email_access/{$request->id}", ['approve' => $approve])
        ->assertOk()
        ->assertJsonPath('decided', null)
        ->assertJsonPath('inbox.requests', []);

    expect($request->fresh()->status)->toBe($decidedAs);
})->with([
    'approve' => [true, EmailAccessRequestStatus::DENIED],
    'deny' => [false, EmailAccessRequestStatus::APPROVED],
]);

it('says the request was already decided when another member decides it mid-click', function (bool $approve): void {
    NotificationFacade::fake();
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Confidential Thread', 'Dana Whitfield', attributes: ['tier_requested' => 'subject']);

    denyRequestMidDecision($request);

    $this->putJson("{$this->frame}/requests/email_access/{$request->id}", ['approve' => $approve])
        ->assertOk()
        ->assertJsonPath('decided.outcome.label', RequestOutcome::AlreadyDecided->label())
        ->assertJsonPath('decided.outcome.isGood', false)
        ->assertJsonPath('inbox.announcement', 'This request was already decided: Dana Whitfield requested the subject');

    expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::DENIED);
    NotificationFacade::assertNothingSent();
})->with(['approve' => true, 'deny' => false]);

it('does not decide a request from another workspace', function (bool $approve): void {
    $request = pendingEmailAccessRequest($this->user, $this->workspaceB, 'Elsewhere Thread', 'Priya Natarajan', attributes: ['tier_requested' => 'subject']);

    $this->putJson("{$this->frame}/requests/email_access/{$request->id}", ['approve' => $approve])->assertNotFound();

    expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING);
})->with(['approve' => true, 'deny' => false]);

it('counts unread notifications and pending requests in the trigger label', function (): void {
    ($this->inbox)()->assertJsonPath('label', 'Open inbox');

    assignTaskNotification($this->user, $this->workspaceA, 'Task in A');
    pendingEmailAccessRequest($this->user, $this->workspaceA, 'Confidential Thread', 'Dana Whitfield');

    ($this->inbox)()->assertJsonPath('label', 'Open inbox, 2 items need your attention');
});

it('links the notification settings of the workspace', function (): void {
    ($this->inbox)()->assertJsonPath('settingsUrl', route('app.settings.notifications', $this->workspaceA));
});

it('announces a notification that arrives after the last read, not one marked unread again', function (): void {
    $this->travelTo(now()->subHour());
    assignTaskNotification($this->user, $this->workspaceA, 'Old task');
    $this->travelBack();
    $old = $this->user->notifications()->firstOrFail();
    $old->markAsRead();
    $newest = ($this->inbox)()->json('newest');
    $since = fn (): TestResponse => $this->getJson("{$this->frame}/inbox?since=".urlencode((string) $newest));

    $this->putJson("{$this->frame}/inbox/{$old->id}", ['read' => false])->assertOk();
    $since()->assertJsonPath('announcement', null);

    $this->travelTo(now()->addMinute());
    assignTaskNotification($this->user, $this->workspaceA, 'Fresh task');

    $since()->assertJsonPath('announcement', '1 new notification');
});

it('announces a decision', function (): void {
    NotificationFacade::fake();
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Confidential Thread', 'Dana Whitfield', attributes: ['tier_requested' => 'subject']);

    $this->putJson("{$this->frame}/requests/email_access/{$request->id}", ['approve' => true])
        ->assertJsonPath('inbox.announcement', 'Shared: Dana Whitfield requested the subject');
});

it('offers every link action of a notice, and one alone as a hint', function (array $actions, bool $isHint, array $labels): void {
    insertFilamentNotification($this->user, $this->workspaceA->id, 'Export ready', $actions);

    $row = ($this->row)('Export ready');

    expect($row['isHint'])->toBe($isHint)
        ->and(array_column($row['actions'], 'label'))->toBe($labels)
        ->and($row['main']['url'])->toBe('/exports/1.csv');
})->with([
    'two links' => [fn (): array => [Action::make('csv')->label('Download CSV')->url('/exports/1.csv'), Action::make('xlsx')->label('Download XLSX')->url('/exports/1.xlsx')], false, ['Download CSV', 'Download XLSX']],
    'one link' => [fn (): array => [Action::make('csv')->label('Download CSV')->url('/exports/1.csv')], true, []],
]);

it('says when older notifications are not shown', function (int $count, ?string $note): void {
    Notification::factory()->count($count)->create([
        'notifiable_type' => $this->user->getMorphClass(),
        'notifiable_id' => $this->user->getKey(),
        'workspace_id' => $this->workspaceA->id,
    ]);

    ($this->inbox)()->assertJsonPath('older', $note);
})->with([
    'more than fit' => [51, 'Showing the latest 50 notifications.'],
    'all fit' => [1, null],
]);

it('reads shared email rows without per-row queries', function (): void {
    $queries = function (): int {
        ($this->inbox)();
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->inbox)();

        return count(DB::getQueryLog());
    };

    sharedEmailNotices($this->user, $this->workspaceA, 5);
    $withFive = $queries();

    sharedEmailNotices($this->user, $this->workspaceA, 45);

    expect($queries())->toBe($withFive);
});

it('reads managed invoice rows without per-row queries', function (): void {
    withHostedBilling();

    $overdueWorkspaces = function (int $count): void {
        Workspace::factory()->count($count)->create(['user_id' => $this->user->getKey(), 'personal_workspace' => false])
            ->each(fn (Workspace $workspace) => $this->user->notify(new ManagedInvoiceOverdueNotification($workspace, Plan::Enterprise)));
    };
    $queries = function (): int {
        ($this->inbox)();
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->inbox)();

        return count(DB::getQueryLog());
    };

    $overdueWorkspaces(2);
    $withTwo = $queries();

    $overdueWorkspaces(6);

    expect($queries())->toBe($withTwo);
});
