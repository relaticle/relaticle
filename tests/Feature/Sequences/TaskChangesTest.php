<?php

declare(strict_types=1);

use App\Actions\Task\ChangeTask;
use App\Actions\Task\CompleteTask;
use App\Actions\Task\CreateTask;
use App\Actions\Task\DeleteTask;
use App\Actions\Task\DetachTaskRelationships;
use App\Actions\Task\UpdateTask;
use App\Enums\CustomAttributes\TaskField;
use App\Enums\Plan;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Filament\Resources\PeopleResource\RelationManagers\TasksRelationManager;
use App\Filament\Resources\TaskResource\Pages\ManageTasks;
use App\Filament\Resources\TaskResource\Pages\TasksBoard;
use App\Mcp\Resources\CrmSummaryResource;
use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\Task\ListTasksTool as McpListTasksTool;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Laravel\Sanctum\Sanctum;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\MyTasksService;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Tools\CustomAttribute\SetCustomAttributeOptionsTool;
use Relaticle\Chat\Tools\Task\ListTasksTool;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\RowMatchAction;
use Relaticle\ImportWizard\Store\ImportStore;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\ReconcileTask;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Jobs\RunDueStepJob;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceTask;
use Tests\Helpers\ChatBrowser;
use Tests\Helpers\ImportExecutionFixture;

mutates(ChangeTask::class, ReconcileTask::class);

beforeEach(function (): void {
    $this->travelTo('2027-01-04 14:00:00');
    $this->owner = User::factory()->withWorkspace()->create(['timezone' => 'America/New_York']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->actingAs($this->owner);
    Filament::setTenant($this->workspace);
    $this->status = CustomAttribute::query()->forEntity(Task::class)->where('code', TaskField::STATUS)->sole();
    $this->done = $this->status->optionIdsIn(OptionCategory::Completed)[0];
    $this->first = (string) Str::ulid();
    $this->second = (string) Str::ulid();
    $this->start = function (string $kind = 'task', array $options = [], ?string $address = null): void {
        $sequence = resolve(SaveSequence::class)->execute($this->owner, null, [
            'name' => 'Contract renewal', 'steps' => [
                $options + ['id' => $this->first, 'kind' => $kind, 'title' => 'Check renewal terms'],
                ['id' => $this->second, 'kind' => 'task', 'title' => 'Prepare renewal', 'gap' => 2],
            ],
        ], 0);
        resolve(PublishSequence::class)->execute($this->owner, $sequence, 1);
        resolve(SetSequenceEnabled::class)->execute($this->owner, $sequence, 2, true);
        $this->person = People::factory()->for($this->workspace)->create(['custom_attributes' => ['emails' => array_filter([$address])]]);
        livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->person->id => 'people'])
            ->set("rows.{$this->person->id}.address", $address)->call('start')->assertHasNoErrors();
        $this->artisan('sequences:run-due')->assertSuccessful();
        $this->row = Enrollment::sole();
        $this->task = Task::sole();
    };
});

it('takes the address key before it locks the run of an edited task', function (): void {
    ($this->start)('task', [], 'lee@northwind.test');
    DB::enableQueryLog();
    resolve(ChangeTask::class)->execute($this->owner, $this->task, static fn (Task $task): bool => true);
    $queries = array_column(DB::getQueryLog(), 'query');
    $first = static fn (string $needle): int|false => array_key_first(array_filter($queries, static fn (string $query): bool => str_contains($query, $needle))) ?? false;
    expect($this->row->address)->toBe('lee@northwind.test')
        ->and($first('pg_advisory_xact_lock'))->toBeInt()->toBeLessThan($first('for update'));
});

it('records a ticked email reminder as sent once and plans the next step from that moment', function (): void {
    ($this->start)('email', ['policy' => 'ask']);
    $this->travelTo('2027-01-06 15:00:00');

    livewire(TasksBoard::class)->call('moveCard', $this->task->id, $this->done)->assertDispatched('kanban-card-moved');
    livewire(TasksBoard::class)->call('moveCard', $this->task->id, $this->done);

    $run = $this->row->run;
    expect([$run->state, $run->step_id, $run->wake_at->toDateTimeString()])->toBe(['waiting', $this->second, '2027-01-08 15:00:00'])
        ->and($run->events()->where('reason', 'sent')->sole()->occurred_at->toDateTimeString())->toBe('2027-01-06 15:00:00');
});

it('keeps a task nobody did in the history of its ended run and out of every task list', function (): void {
    ($this->start)();
    livewire(StepControls::class, ['enrollmentId' => $this->row->id])->set('date', '2027-01-04T09:00')->call('apply', 'contacted')->assertHasNoErrors();
    $row = fn (): array => json_decode(resolve(ListTasksTool::class)->handle(new Request([])), true, flags: JSON_THROW_ON_ERROR)['data'];

    livewire(ManageTasks::class)->assertCanNotSeeTableRecords([$this->task]);
    livewire(TasksRelationManager::class, ['ownerRecord' => $this->person, 'pageClass' => ViewPeople::class])->assertCanNotSeeTableRecords([$this->task]);
    livewire(Recipients::class, ['sequenceId' => $this->row->sequence_id, 'enrollment' => $this->row->id])->assertSee('Check renewal terms');
    RelaticleServer::actingAs($this->owner)->tool(McpListTasksTool::class, [])->assertOk()->assertDontSee('Check renewal terms');
    expect($row())->toBe([])
        ->and(resolve(MyTasksService::class)->forUser($this->owner, $this->workspace))->toBeEmpty();
    Sanctum::actingAs($this->owner);
    $this->getJson('/api/v1/tasks')->assertOk()->assertJsonCount(0, 'data');
    expect($this->task->fresh())->not->toBeNull();
});

it('advances an internal task once when the board marks it Done', function (): void {
    ($this->start)('task');
    livewire(TasksBoard::class)->call('moveCard', $this->task->id, $this->done)->assertDispatched('kanban-card-moved');
    $this->travel(2)->days();
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect($this->row->run->events()->where('reason', 'completed')->count())->toBe(1)
        ->and(SequenceTask::whereNull('closed_at')->sole()->step_id)->toBe($this->second);
});

it('keeps a linked task editable after the hosted plan ends and pauses its run', function (): void {
    withHostedBilling();
    $this->workspace->forceFill(['plan' => Plan::Pro])->save();
    ($this->start)('task');
    $this->workspace->forceFill(['trial_ends_at' => now()->addDay()])->save();

    livewire(TasksBoard::class)->call('moveCard', $this->task->id, $this->done)->assertDispatched('kanban-card-moved');

    $run = $this->row->run()->sole();
    expect($this->task->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($this->status))->toBe($this->done)
        ->and([$run->state, $run->step_id])->toBe(['paused', $this->first]);
});

it('keeps reopened history on the person without changing the current step', function (): void {
    ($this->start)('task');
    resolve(CompleteTask::class)->execute($this->owner, $this->task);
    $this->travel(2)->days();
    $this->artisan('sequences:run-due')->assertSuccessful();
    resolve(UpdateTask::class)->execute($this->owner, $this->task, ['custom_attributes' => ['status' => null]]);
    $next = Task::whereKeyNot($this->task)->sole();
    livewire(ManageTasks::class)->assertCanSeeTableRecords([$next])->assertCanNotSeeTableRecords([$this->task]);
    expect($this->person->tasks()->count())->toBe(2)
        ->and(resolve(MyTasksService::class)->forUser($this->owner, $this->workspace)->pluck('id')->all())->toBe([$next->id]);
    resolve(CompleteTask::class)->execute($this->owner, $this->task);
    expect($this->row->run->step_id)->toBe($this->second)->and($this->row->run->events()->where('reason', 'completed')->count())->toBe(1);
});

it('saves the final member and date once and preserves the original schedule', function (): void {
    ($this->start)('email', ['policy' => 'expire']);
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => 'member']);
    livewire(ManageTasks::class)->callAction(TestAction::make('edit')->table($this->task), data: [
        'assignees' => [$member->id],
    ])->assertHasNoActionErrors();
    resolve(UpdateTask::class)->execute($this->owner, $this->task, ['custom_attributes' => ['due_date' => '2027-01-05 15:00:00']]);
    $run = $this->row->refresh()->run;
    $plan = $run->steps()->where('step_id', $this->first)->sole();
    expect($this->row->assignments)->toBe([$this->first => $member->id])
        ->and($run->events()->where('reason', 'reassigned')->count())->toBe(1)
        ->and($plan->original_at->toDateTimeString())->toBe('2027-01-04 14:00:00')
        ->and($plan->planned_at->toDateTimeString())->toBe('2027-01-05 15:00:00')
        ->and($run->wake_at->toDateTimeString())->toBe('2027-01-07 15:00:00');
    foreach ([['assignee_ids' => []], ['assignee_ids' => [$member->id, $this->owner->id]], ['custom_attributes' => ['due_date' => null]], ['custom_attributes' => ['due_date' => '2027-01-05 22:00:00']]] as $data) {
        expect(fn (): Task => resolve(UpdateTask::class)->execute($this->owner, $this->task, ['title' => 'Invalid edit', ...$data]))->toThrow(ValidationException::class);
    }
    expect($this->task->refresh()->title)->toBe('Check renewal terms');
});

it('shows invalid reminder edits on the task fields and rolls back the whole form', function (): void {
    ($this->start)();
    foreach (['assignees' => [], 'custom_attributes.due_date' => null] as $field => $value) {
        livewire(ManageTasks::class)->callAction(TestAction::make('edit')->table($this->task), data: [
            'title' => 'Invalid edit', $field => $value,
        ])->assertHasActionErrors([$field])->assertSet("mountedActions.0.data.$field", $value);
    }
    expect($this->task->refresh()->title)->toBe('Check renewal terms')
        ->and($this->task->assignees->modelKeys())->toBe([$this->owner->id]);
});

it('pauses instead of advancing when the same form detaches the person and marks the task Done', function (): void {
    ($this->start)('task');
    livewire(ManageTasks::class)->callAction(TestAction::make('edit')->table($this->task), data: [
        'relations' => [], 'custom_attributes.status' => $this->done,
    ])->assertHasNoActionErrors();
    expect($this->task->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($this->status))->toBe($this->done)
        ->and($this->person->tasks()->exists())->toBeFalse()
        ->and($this->row->run->state)->toBe('paused')
        ->and($this->row->run->events()->where('reason', 'completed')->count())->toBe(0);
});

it('pauses on deletion from the person tasks tab', function (): void {
    ($this->start)();
    livewire(TasksRelationManager::class, ['ownerRecord' => $this->person, 'pageClass' => ViewPeople::class])
        ->callAction(TestAction::make('delete')->table($this->task))->assertHasNoActionErrors();
    $this->assertSoftDeleted($this->task);
    expect($this->row->run->state)->toBe('paused');
});

it('pauses a broken reminder and requires repair before resuming', function (string $change): void {
    ($this->start)();
    if ($change === 'delete') {
        resolve(DeleteTask::class)->execute($this->owner, $this->task);
    } elseif ($change === 'detach') {
        resolve(DetachTaskRelationships::class)->execute($this->owner, $this->task, ['people_ids' => [$this->person->id]]);
    } else {
        $cancelled = $this->status->options()->create(['tenant_id' => $this->workspace->id, 'name' => 'Withdrawn', 'sort_order' => 4,
            'settings' => ['category' => OptionCategory::Cancelled->value]]);
        resolve(UpdateTask::class)->execute($this->owner, $this->task, ['custom_attributes' => ['status' => $cancelled->id]]);
    }
    expect($this->row->run->state)->toBe('paused')->and($this->row->run->wake_at)->toBeNull();
    livewire(StepControls::class, ['enrollmentId' => $this->row->id])->set('date', '2027-01-05T14:00')
        ->call('apply', 'resumed')->assertHasErrors('hold');
    expect(Task::actionable()->count())->toBe(0);
})->with(['delete', 'detach', 'cancel']);

it('lists an outcome after the task it answers when both fall in one minute', function (): void {
    $this->travelTo('2027-01-04 14:00:40');
    ($this->start)();
    livewire(StepControls::class, ['enrollmentId' => $this->row->id])->set('date', '2027-01-04T09:00')->call('apply', 'completed')->assertHasNoErrors();

    $html = livewire(Recipients::class, ['sequenceId' => $this->row->sequence_id, 'enrollment' => $this->row->id])->html();

    expect(Str::matchAll('/wire:key="event-.*?<span>(.*?)<\/span>/s', $html)->take(3)->all())
        ->toBe([__('sequences::progress.completed'), __('sequences::progress.opened'), __('sequences::progress.started')]);
});

it('opens one new task when a run resumes after its task was permanently deleted', function (bool $departed): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => 'member']);
    ($this->start)('task', ['assignee_id' => $member->id]);
    resolve(DeleteTask::class)->execute($this->owner, $this->task);
    $this->task->forceDelete();
    $controls = livewire(StepControls::class, ['enrollmentId' => $this->row->id]);
    if ($departed) {
        $this->workspace->users()->detach($member);
        $controls->set('assignee', $this->owner->id)->call('apply', 'reassigned')->assertHasNoErrors();
    }

    $controls->set('date', '2027-01-05T14:00')->call('apply', 'resumed')->assertHasNoErrors();
    expect([$this->row->run->state, Task::count()])->toBe(['waiting', 0]);
    $this->travelTo('2027-01-05 19:00:00');
    RunDueStepJob::dispatchSync($this->workspace->id, $this->row->run_id, $this->first);
    RunDueStepJob::dispatchSync($this->workspace->id, $this->row->run_id, $this->first);

    expect(Task::sole()->assignees->modelKeys())->toBe([$departed ? $this->owner->id : $member->id])
        ->and(SequenceTask::sole()->task_id)->toBe(Task::sole()->id)
        ->and($this->row->run->refresh()->state)->toBe('open')
        ->and($this->row->run->expected_event)->toBe("resolve:$this->first")
        ->and($this->row->run->events()->where('reason', 'opened')->count())->toBe(2);
})->with(['the assignee is still a member' => false, 'the assignee left' => true]);

it('restores a deleted reminder from Deleted only before a dated resume', function (): void {
    ($this->start)();
    livewire(ManageTasks::class)->selectTableRecords([$this->task->id])
        ->callAction(TestAction::make('delete')->table()->bulk())->assertHasNoActionErrors();
    $this->assertSoftDeleted($this->task);
    livewire(ManageTasks::class)->call('setDeletedRecordsFilter', 'only')->assertCanSeeTableRecords([$this->task])
        ->selectTableRecords([$this->task->id])->callAction(TestAction::make('restore')->table()->bulk())->assertHasNoActionErrors();
    $this->assertNotSoftDeleted($this->task);
    livewire(ManageTasks::class)->call('setDeletedRecordsFilter', 'included')->assertCanNotSeeTableRecords([$this->task]);
    livewire(StepControls::class, ['enrollmentId' => $this->row->id])->set('date', '2027-01-05T14:00')
        ->call('apply', 'resumed')->assertHasNoErrors();
    livewire(ManageTasks::class)->assertCanSeeTableRecords([$this->task]);
    expect($this->row->run->state)->toBe('open')->and(Task::count())->toBe(1);
});

it('hides the reminder from daily work as soon as its person disappears', function (): void {
    ($this->start)();
    $this->person->delete();
    livewire(ManageTasks::class)->assertCanNotSeeTableRecords([$this->task]);
    expect(resolve(MyTasksService::class)->forUser($this->owner, $this->workspace))->toBeEmpty();
    livewire(StepControls::class, ['enrollmentId' => $this->row->id])->assertNotFound();
});

it('allows a task change after deleting its person without exposing or advancing the run', function (string $change): void {
    ($this->start)('task', ['policy' => 'expire']);
    $run = $this->row->run;
    Sanctum::actingAs($this->owner);
    $this->deleteJson("/api/v1/people/{$this->person->id}")->assertNoContent();
    if ($change === 'edit') {
        $this->putJson("/api/v1/tasks/{$this->task->id}", ['title' => 'Check revised terms'])->assertOk();
        expect($this->task->fresh()->title)->toBe('Check revised terms');
    } else {
        $this->deleteJson("/api/v1/tasks/{$this->task->id}")->assertNoContent();
        $this->assertSoftDeleted($this->task);
    }
    expect($run->refresh()->state)->toBe('paused')->and($run->wake_at)->toBeNull()
        ->and($run->step_id)->toBe($this->first);
})->with(['edit', 'delete']);

it('rolls back the entire imported reminder row if it adds a second assignee', function (): void {
    ($this->start)('task');
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => 'member']);
    $this->user = $this->owner;
    ImportExecutionFixture::readyStore($this, ['Title', 'Assignee', 'Status'], [
        ImportExecutionFixture::row(2, ['Title' => 'Imported edit', 'Assignee' => $member->email, 'Status' => 'Done'], [
            'match_action' => RowMatchAction::Update->value, 'matched_id' => $this->task->id,
            'relationships' => json_encode([['relationship' => 'assignees', 'action' => 'update', 'id' => $member->id, 'name' => null]]),
        ]),
    ], [
        ColumnData::toField(source: 'Title', target: 'title'),
        ColumnData::toEntityLink(source: 'Assignee', matcherKey: 'email', entityLinkKey: 'assignees'),
        ColumnData::toField(source: 'Status', target: 'custom_attributes_status'),
    ], ImportEntityType::Task);
    try {
        ImportExecutionFixture::run($this);
        expect($this->task->fresh()->assignees->modelKeys())->toBe([$this->owner->id])
            ->and($this->task->fresh()->title)->toBe('Check renewal terms')
            ->and($this->task->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($this->status))->toBeNull()
            ->and($this->row->run->state)->toBe('open')->and($this->import->refresh()->failed_rows)->toBe(1);
    } finally {
        ImportStore::delete($this->import->id);
    }
});

it('advances an internal reminder once when an import writes Done', function (): void {
    ($this->start)('task');
    $this->user = $this->owner;
    $ordinary = resolve(CreateTask::class)->execute($this->owner, ['title' => 'Review invoice']);
    ImportExecutionFixture::readyStore($this, ['Status'], [
        ImportExecutionFixture::row(2, ['Status' => 'Done'], ['match_action' => RowMatchAction::Update->value, 'matched_id' => $ordinary->id]),
        ImportExecutionFixture::row(3, ['Status' => 'Done'], ['match_action' => RowMatchAction::Update->value, 'matched_id' => $this->task->id]),
    ], [ColumnData::toField(source: 'Status', target: 'custom_attributes_status')], ImportEntityType::Task);
    try {
        ImportExecutionFixture::run($this);
        expect($this->import->refresh()->updated_rows)->toBe(2)
            ->and($ordinary->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($this->status))->toBe($this->done)
            ->and($this->task->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($this->status))->toBe($this->done)
            ->and($this->row->run->step_id)->toBe($this->second)
            ->and($this->row->run->events()->where('reason', 'completed')->count())->toBe(1);
    } finally {
        ImportStore::delete($this->import->id);
    }
});

it('reconciles reminders when an approved status change makes their option terminal', function (bool $replace): void {
    ($this->start)('task');
    livewire(TasksBoard::class)->call('moveCard', $this->task->id, $this->status->optionIdsIn(OptionCategory::Started)[0]);
    $conversation = ChatBrowser::seedConversation($this->owner, $this->workspace->id, 'Update task statuses');
    $tool = resolve(SetCustomAttributeOptionsTool::class);
    $tool->setConversationId($conversation);
    $change = $replace
        ? ['options' => [['name' => 'To do'], ['name' => 'Done']], 'replacements' => ['In progress' => 'Done']]
        : ['options' => [['name' => 'To do'], ['name' => 'Withdrawn', 'current' => 'In progress', 'category' => 'cancelled'], ['name' => 'Done']]];
    $result = $tool->handle(new Request(['records' => [['entity_type' => 'task', 'code' => 'status', ...$change]]]));
    $this->assertArrayHasKey('pending_action_id', json_decode($result, true), $result);
    resolve(PendingActionService::class)->approve(PendingAction::where('conversation_id', $conversation)->sole(), $this->owner);
    expect($this->row->run->state)->toBe($replace ? 'waiting' : 'paused')
        ->and($this->row->run->step_id)->toBe($replace ? $this->second : $this->first)
        ->and($this->row->run->events()->where('reason', 'completed')->count())->toBe((int) $replace);
})->with([true, false]);

it('rejects a broken reminder edit that also clears its date or member', function (string $change, string $field): void {
    ($this->start)();
    $cancelled = $this->status->options()->create(['tenant_id' => $this->workspace->id, 'name' => 'Withdrawn', 'sort_order' => 4,
        'settings' => ['category' => OptionCategory::Cancelled->value]]);
    $data = $change === 'detach' ? ['relations' => []] : ['custom_attributes.status' => $cancelled->id];
    livewire(ManageTasks::class)->callAction(TestAction::make('edit')->table($this->task), data: [
        ...$data, $field => $field === 'assignees' ? [] : null,
    ])->assertHasActionErrors([$field]);
    expect($this->task->fresh()->assignees->modelKeys())->toBe([$this->owner->id])
        ->and($this->person->tasks()->exists())->toBeTrue()->and($this->row->run->state)->toBe('open')
        ->and($this->task->fresh('customAttributeValues.customAttribute')->customAttributeValues->firstWhere('customAttribute.code', 'due_date')->datetime_value->toDateTimeString())->toBe('2027-01-04 14:00:00');
})->with(['detach', 'cancel'])->with(['assignees', 'custom_attributes.due_date']);

it('drops paused reminders from the CRM summary after cache expiry while preserving record totals', function (): void {
    ($this->start)();
    $this->travel(1)->day();
    resolve(CreateTask::class)->execute($this->owner, ['title' => 'Review invoice', 'custom_attributes' => ['due_date' => '2027-01-05 15:00:00']]);
    RelaticleServer::actingAs($this->owner)->resource(CrmSummaryResource::class)->assertOk()->assertSee('"overdue": 1');
    livewire(StepControls::class, ['enrollmentId' => $this->row->id])->set('reason', 'Review terms')->call('apply', 'paused')->assertHasNoErrors();
    $this->travel(61)->seconds();
    RelaticleServer::actingAs($this->owner)->resource(CrmSummaryResource::class)->assertOk()->assertSee('"overdue": 0')->assertSee('"due_this_week": 1')->assertSee('"total": 2');
});

it('discards a queued digest across local midnight and delivers the next morning once', function (): void {
    ($this->start)();
    $this->owner->update(['last_login_at' => now()]);
    $this->travelTo('2027-01-05 13:00:00');
    config(['mail.default' => 'array', 'queue.default' => 'database']);
    $this->artisan('notifications:send-task-digest')->expectsOutput('Queued 1 task digest email(s).')->assertSuccessful();
    $this->assertDatabaseCount('jobs', 1);
    $this->travelTo('2027-01-06 05:01:00');
    $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();
    $this->assertDatabaseCount('jobs', 0);
    $this->assertDatabaseCount('failed_jobs', 0);
    expect(Mail::mailer('array')->getSymfonyTransport()->messages())->toBeEmpty();
    $this->travelTo('2027-01-06 13:00:00');
    $this->artisan('notifications:send-task-digest')->expectsOutput('Queued 1 task digest email(s).')->assertSuccessful();
    $this->artisan('notifications:send-task-digest')->expectsOutput('Queued 0 task digest email(s).')->assertSuccessful();
    $this->artisan('queue:work', ['connection' => 'database', '--once' => true])->assertSuccessful();
    expect(Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage()->getHtmlBody())->toContain('Check renewal terms');
});

it('leaves a stopped run alone when its leftover task is marked as done', function (): void {
    ($this->start)('task');
    livewire(StepControls::class, ['enrollmentId' => $this->row->id])->set('reason', 'Not renewing')
        ->call('apply', 'stopped')->assertHasNoErrors();
    resolve(CompleteTask::class)->execute($this->owner, $this->task);
    expect($this->row->run->state)->toBe('stopped')->and($this->row->run->wake_at)->toBeNull()
        ->and($this->row->run->events()->where('reason', 'completed')->exists())->toBeFalse()
        ->and(Task::actionable()->exists())->toBeFalse();
});

it('suppresses a queued assignment when the run pauses', function (): void {
    ($this->start)();
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => 'member']);
    config(['mail.default' => 'array']);
    Queue::fake([SendQueuedNotifications::class]);
    resolve(UpdateTask::class)->execute($this->owner, $this->task, ['assignee_ids' => [$member->id]]);
    $jobs = Queue::pushed(SendQueuedNotifications::class);
    expect($jobs)->not->toBeEmpty();
    livewire(StepControls::class, ['enrollmentId' => $this->row->id])->set('reason', 'Review terms')->call('apply', 'paused')->assertHasNoErrors();
    foreach ($jobs as $job) {
        app()->call([unserialize(serialize($job)), 'handle']);
    }
    expect($member->notifications()->count())->toBe(0)
        ->and(Mail::mailer('array')->getSymfonyTransport()->messages())->toBeEmpty();
});

it('rebuilds the queued 08:00 digest after a stop', function (bool $mixed): void {
    ($this->start)();
    $this->owner->update(['last_login_at' => now()]);
    $this->travelTo('2027-01-05 13:00:00');
    if ($mixed) {
        resolve(CreateTask::class)->execute($this->owner, ['title' => 'Review invoice', 'assignee_ids' => [$this->owner->id],
            'custom_attributes' => ['due_date' => '2027-01-05 15:00:00']]);
    }
    config(['mail.default' => 'array']);
    Queue::fake([SendQueuedMailable::class]);
    $this->artisan('notifications:send-task-digest')->expectsOutput('Queued 1 task digest email(s).')->assertSuccessful();
    $this->artisan('notifications:send-task-digest')->expectsOutput('Queued 0 task digest email(s).')->assertSuccessful();
    $job = unserialize(serialize(Queue::pushed(SendQueuedMailable::class)->sole()));
    expect($job->mailable->digest->overdueCount())->toBe(1)->and($job->mailable->digest->upcomingCount())->toBe((int) $mixed);
    livewire(StepControls::class, ['enrollmentId' => $this->row->id])->set('reason', 'Not renewing')->call('apply', 'stopped')->assertHasNoErrors();
    app()->call([$job, 'handle']);
    $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount((int) $mixed);
    if ($mixed) {
        $mail = $messages->sole()->getOriginalMessage();
        expect($mail->getSubject())->toContain('1 task due today')->not->toContain('overdue')
            ->and($mail->getHtmlBody())->toContain('Review invoice', '1 task due today')->not->toContain('Check renewal terms');
    }
})->with([true, false]);
