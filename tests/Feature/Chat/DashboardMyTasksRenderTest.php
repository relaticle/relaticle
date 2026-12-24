<?php

declare(strict_types=1);

use App\Actions\Task\CompleteTask;
use App\Actions\Task\NotifyTaskAssignees;
use App\Actions\Task\UpdateTask;
use App\Features\OnboardSeed;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\TaskResource;
use App\Filament\Resources\TaskResource\Pages\ManageTasks;
use App\Models\CustomAttributeValue;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskAssignedNotification;
use Filament\Facades\Filament;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Relaticle\Chat\Services\MyTasksService;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(CompleteTask::class, Dashboard::class, MyTasksService::class, NotifyTaskAssignees::class, UpdateTask::class);

beforeEach(function (): void {
    Feature::define(OnboardSeed::class, false);
});

it('renders the empty state when the user has no qualifying tasks', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);

    livewire(Dashboard::class)
        ->assertSee(__('filament/pages/dashboard.tasks.heading'))
        ->assertSee(__('filament/pages/dashboard.tasks.empty.title'))
        ->assertSee(__('filament/pages/dashboard.tasks.empty.description'));
});

it('renders task rows and the count when the user has qualifying tasks', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;

    $dueFieldId = DB::table('custom_attributes')
        ->where('tenant_id', $workspace->id)
        ->where('entity_type', 'task')
        ->where('code', 'due_date')
        ->value('id');

    $task = Task::factory()->for($workspace)->create(['title' => 'Ship the widget']);
    $task->assignees()->attach($user);
    CustomAttributeValue::query()->create([
        'id' => (string) Str::ulid(),
        'entity_type' => 'task',
        'entity_id' => $task->id,
        'custom_attribute_id' => $dueFieldId,
        'tenant_id' => $workspace->id,
        'datetime_value' => now()->subHour(),
    ]);

    $this->actingAs($user);
    Filament::setTenant($workspace);

    livewire(Dashboard::class)
        ->assertSee('Ship the widget')
        ->assertSeeHtml('role="checkbox"')
        ->assertDontSee(__('filament/pages/dashboard.tasks.empty.title'));
});

it('shows each due date on the viewer calendar and names the year only when it is not this one', function (): void {
    $this->travelTo(Date::parse('2026-06-01 12:00:00', 'UTC'));

    $user = User::factory()->withPersonalWorkspace()->create(['timezone' => 'Asia/Yerevan']);
    $workspace = $user->currentWorkspace;
    $dueFieldId = DB::table('custom_attributes')
        ->where('tenant_id', $workspace->id)
        ->where('entity_type', 'task')
        ->where('code', 'due_date')
        ->value('id');

    foreach (['This year' => '2026-09-15 21:30:00', 'Next year' => '2027-01-15 21:30:00'] as $title => $dueAt) {
        $task = Task::factory()->for($workspace)->create(['title' => $title]);
        $task->assignees()->attach($user);
        CustomAttributeValue::query()->create([
            'id' => (string) Str::ulid(),
            'entity_type' => 'task',
            'entity_id' => $task->id,
            'custom_attribute_id' => $dueFieldId,
            'tenant_id' => $workspace->id,
            'datetime_value' => $dueAt,
        ]);
    }

    $this->actingAs($user);
    Filament::setTenant($workspace);

    livewire(Dashboard::class)
        ->assertSeeHtml('datetime="2026-09-16"')
        ->assertSeeHtml('>Sep 16</time>')
        ->assertSeeHtml('datetime="2027-01-16"')
        ->assertSeeHtml('>Jan 16, 2027</time>');
});

it('mounts the createTask action on the page', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);

    livewire(Dashboard::class)
        ->assertActionExists('createTask');
});

it('edits a task in place from the dashboard', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;

    $task = Task::factory()->for($workspace)->create(['title' => 'Ship the widget']);
    $task->assignees()->attach($user);

    $this->actingAs($user);
    Filament::setTenant($workspace);

    livewire(Dashboard::class)
        ->assertSeeHtml("mountAction('editTask', { task: '{$task->id}' })")
        ->assertSet('openTaskId', null)
        ->mountAction('editTask', ['task' => $task->id])
        ->assertActionMounted('editTask')
        ->assertSet('openTaskId', $task->id)
        ->assertSchemaStateSet(['title' => 'Ship the widget', 'assignees' => [$user->id]])
        ->setActionData(['title' => 'Ship the gadget'])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertSet('openTaskId', null)
        ->assertSee('Ship the gadget')
        ->assertDontSee('Ship the widget');

    expect($task->refresh()->title)->toBe('Ship the gadget');
});

it('leaves the task link to the tasks page for a viewer who cannot edit', function (): void {
    $owner = User::factory()->withPersonalWorkspace()->create();
    $workspace = $owner->currentWorkspace;
    $viewer = User::factory()->create(['current_workspace_id' => $workspace->id]);
    $workspace->users()->attach($viewer, ['role' => 'viewer']);

    $task = Task::factory()->for($workspace)->create(['title' => 'Ship the widget']);
    $task->assignees()->attach($viewer);

    $this->actingAs($viewer);
    Filament::setTenant($workspace);

    livewire(Dashboard::class)
        ->assertSee('Ship the widget')
        ->assertSeeHtml('href="'.e(TaskResource::getUrl('index', ['task' => $task->id], panel: 'app', tenant: $workspace)).'"')
        ->assertDontSeeHtml("mountAction('editTask'")
        ->mountAction('editTask', ['task' => $task->id])
        ->assertActionNotMounted('editTask');
});

it('notifies only the member newly assigned from the dashboard edit', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $added = User::factory()->create();
    $workspace->users()->attach($added, ['role' => 'member']);

    $task = Task::factory()->for($workspace)->create(['title' => 'Ship the widget']);
    $task->assignees()->attach($user);

    $this->actingAs($user);
    Filament::setTenant($workspace);

    livewire(Dashboard::class)
        ->mountAction('editTask', ['task' => $task->id])
        ->setActionData(['assignees' => [$user->id, $added->id]])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($added->notifications()->count())->toBe(1)
        ->and($user->notifications()->count())->toBe(0);
});

it('does not open a task from another workspace for editing', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $stranger = User::factory()->withPersonalWorkspace()->create();
    $foreign = Task::factory()->for($stranger->currentWorkspace)->create(['title' => 'Not yours']);

    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);

    livewire(Dashboard::class)
        ->mountAction('editTask', ['task' => $foreign->id])
        ->assertActionNotMounted('editTask');

    expect($foreign->refresh()->title)->toBe('Not yours');
});

it('notifies only the assignees submitted through the dashboard create action', function (): void {
    Notification::fake();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $intendedAssignee = User::factory()->create([
        'notification_preferences' => ['task_assigned' => ['email' => true]],
    ]);
    $concurrentAssignee = User::factory()->create([
        'notification_preferences' => ['task_assigned' => ['email' => true]],
    ]);
    $workspace->users()->attach([$intendedAssignee->id, $concurrentAssignee->id], ['role' => 'member']);

    $this->actingAs($user);
    Filament::setTenant($workspace);

    $concurrentAssignmentAdded = false;
    DB::listen(function (QueryExecuted $query) use ($concurrentAssignee, &$concurrentAssignmentAdded): void {
        if ($concurrentAssignmentAdded || ! str_contains($query->sql, 'insert into "task_user"')) {
            return;
        }

        $taskId = DB::table('tasks')->where('title', 'Dashboard notification race')->value('id');

        if (! is_string($taskId)) {
            return;
        }

        $concurrentAssignmentAdded = true;
        DB::table('task_user')->insert([
            'task_id' => $taskId,
            'user_id' => $concurrentAssignee->id,
        ]);
    });

    livewire(Dashboard::class)
        ->callAction('createTask', data: [
            'title' => 'Dashboard notification race',
            'assignees' => [$intendedAssignee->id],
        ])
        ->assertHasNoActionErrors();

    Notification::assertSentTo($intendedAssignee, TaskAssignedNotification::class, fn (TaskAssignedNotification $notification, array $channels): bool => in_array('mail', $channels, true));
    Notification::assertNotSentTo($concurrentAssignee, TaskAssignedNotification::class);
});

it('completes a task from the dashboard and drops it from the list', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;

    $task = Task::factory()->for($workspace)->create(['title' => 'Ship the widget']);
    $task->assignees()->attach($user);

    $this->actingAs($user);
    Filament::setTenant($workspace);

    livewire(Dashboard::class)
        ->assertSee('Ship the widget')
        ->call('completeTask', $task->id)
        ->assertDontSee('Ship the widget')
        ->assertSee(__('filament/pages/dashboard.tasks.empty.title'));

    $doneId = DB::table('custom_attribute_options as o')
        ->join('custom_attributes as f', 'f.id', '=', 'o.custom_attribute_id')
        ->where('f.tenant_id', $workspace->id)
        ->where('f.entity_type', 'task')
        ->where('f.code', 'status')
        ->where('o.name', 'Done')
        ->value('o.id');

    expect(DB::table('custom_attribute_values')->where('entity_id', $task->id)->value('string_value'))
        ->toBe(trim((string) $doneId));
});

it('puts a ticked task back in the status it had when Undo is used', function (bool $hadStatus): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $statusFieldId = taskStatusFieldId($workspace->id);
    $startedId = taskStatusOptionId($statusFieldId, OptionCategory::Started);
    $task = Task::factory()->for($workspace)->create(['title' => 'Ship the widget']);
    $task->assignees()->attach($user);

    if ($hadStatus) {
        setTaskStatus($task, $statusFieldId, $startedId);
    }

    $this->actingAs($user);
    Filament::setTenant($workspace);

    livewire(Dashboard::class)
        ->call('completeTask', $task->id)
        ->assertNotified(__('filament/pages/dashboard.tasks.completed'))
        ->assertDontSee('Ship the widget')
        ->dispatch('reopen-task', taskId: $task->id, statusId: $hadStatus ? $startedId : '')
        ->assertSee('Ship the widget');

    expect(DB::table('custom_attribute_values')->where('entity_id', $task->id)->where('custom_attribute_id', $statusFieldId)->value('string_value'))
        ->toBe($hadStatus ? $startedId : null);
})->with(['a started task' => [true], 'a task without a status' => [false]]);

it('leaves a task from another workspace untouched', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $stranger = User::factory()->withPersonalWorkspace()->create();
    $foreign = Task::factory()->for($stranger->currentWorkspace)->create(['title' => 'Not yours']);

    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);

    livewire(Dashboard::class)->call('completeTask', $foreign->id);

    expect(DB::table('custom_attribute_values')->where('entity_id', $foreign->id)->count())->toBe(0);
});

it('ignores a task id that no longer resolves', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();

    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);

    livewire(Dashboard::class)
        ->call('completeTask', 'gone')
        ->assertOk()
        ->assertSee(__('filament/pages/dashboard.tasks.empty.title'));
});

it('hides the completion control when the tenant has no Done status option', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;

    $task = Task::factory()->for($workspace)->create(['title' => 'Ship the widget']);
    $task->assignees()->attach($user);

    DB::table('custom_attribute_options')
        ->whereIn('custom_attribute_id', DB::table('custom_attributes')
            ->where('tenant_id', $workspace->id)
            ->where('entity_type', 'task')
            ->where('code', 'status')
            ->select('id'))
        ->where('name', 'Done')
        ->delete();

    $this->actingAs($user);
    Filament::setTenant($workspace);

    livewire(Dashboard::class)
        ->assertSee('Ship the widget')
        ->assertDontSeeHtml('role="checkbox"');
});

it('writes the Done option of the task workspace, not the ambient tenant, when the user belongs to both', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $other = User::factory()->withPersonalWorkspace()->create();
    $other->currentWorkspace->users()->attach($user, ['role' => 'member']);

    $task = Task::factory()->for($other->currentWorkspace)->create(['title' => 'Cross-workspace task']);

    $this->actingAs($user);
    Filament::setTenant($user->currentWorkspace);

    resolve(CompleteTask::class)->execute($user, $task);

    $written = DB::table('custom_attribute_values as v')
        ->join('custom_attributes as f', 'f.id', '=', 'v.custom_attribute_id')
        ->where('v.entity_id', $task->id)
        ->where('f.code', 'status')
        ->first(['f.tenant_id', 'v.string_value']);

    $doneOfTaskWorkspace = DB::table('custom_attribute_options as o')
        ->join('custom_attributes as f', 'f.id', '=', 'o.custom_attribute_id')
        ->where('f.tenant_id', $other->currentWorkspace->getKey())
        ->where('f.entity_type', 'task')->where('f.code', 'status')
        ->where('o.name', 'Done')
        ->value('o.id');

    expect($written->tenant_id)->toBe($other->currentWorkspace->getKey())
        ->and($written->string_value)->toBe($doneOfTaskWorkspace);
});

it('completes a task through a renamed completed status option', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;

    $task = Task::factory()->for($workspace)->create(['title' => 'Ship the widget']);
    $task->assignees()->attach($user);

    $completedId = trim((string) DB::table('custom_attribute_options as o')
        ->join('custom_attributes as f', 'f.id', '=', 'o.custom_attribute_id')
        ->where('f.tenant_id', $workspace->id)
        ->where('f.entity_type', 'task')
        ->where('f.code', 'status')
        ->where('o.settings->category', OptionCategory::Completed->value)
        ->value('o.id'));

    DB::table('custom_attribute_options')->where('id', $completedId)->update(['name' => 'Shipped']);

    $this->actingAs($user);
    Filament::setTenant($workspace);

    livewire(Dashboard::class)
        ->assertSee('Ship the widget')
        ->call('completeTask', $task->id)
        ->assertDontSee('Ship the widget')
        ->assertSee(__('filament/pages/dashboard.tasks.empty.title'));

    expect(DB::table('custom_attribute_values')->where('entity_id', $task->id)->value('string_value'))
        ->toBe($completedId);
});

it('hides the completion control when no status option carries the completed category', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;

    $task = Task::factory()->for($workspace)->create(['title' => 'Ship the widget']);
    $task->assignees()->attach($user);

    DB::table('custom_attribute_options')
        ->whereIn('custom_attribute_id', DB::table('custom_attributes')
            ->where('tenant_id', $workspace->id)
            ->where('entity_type', 'task')
            ->where('code', 'status')
            ->select('id'))
        ->update(['settings' => json_encode(['color' => null, 'category' => null])]);

    $this->actingAs($user);
    Filament::setTenant($workspace);

    livewire(Dashboard::class)
        ->assertSee('Ship the widget')
        ->assertDontSeeHtml('role="checkbox"');
});

function taskStatusFieldId(string $teamId): string
{
    return trim((string) DB::table('custom_attributes')
        ->where('tenant_id', $teamId)
        ->where('entity_type', 'task')
        ->where('code', 'status')
        ->value('id'));
}

function taskStatusOptionId(string $statusFieldId, ?OptionCategory $category): string
{
    return trim((string) DB::table('custom_attribute_options')
        ->where('custom_attribute_id', $statusFieldId)
        ->where('settings->category', $category?->value)
        ->value('id'));
}

function addTaskStatusOption(string $teamId, string $statusFieldId, string $name, OptionCategory $category, int $sortOrder): string
{
    $id = (string) Str::ulid();

    DB::table('custom_attribute_options')->insert([
        'id' => $id,
        'tenant_id' => $teamId,
        'custom_attribute_id' => $statusFieldId,
        'name' => $name,
        'sort_order' => $sortOrder,
        'settings' => json_encode(['color' => null, 'category' => $category->value]),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

function setTaskStatus(Task $task, string $statusFieldId, string $optionId): void
{
    CustomAttributeValue::query()->create([
        'id' => (string) Str::ulid(),
        'entity_type' => 'task',
        'entity_id' => $task->id,
        'custom_attribute_id' => $statusFieldId,
        'tenant_id' => $task->workspace_id,
        'string_value' => $optionId,
    ]);
}

it('keeps listing a finished task and warns when no status option is categorised', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $statusFieldId = taskStatusFieldId($workspace->id);
    $doneId = taskStatusOptionId($statusFieldId, OptionCategory::Completed);

    DB::table('custom_attribute_options')
        ->where('custom_attribute_id', $statusFieldId)
        ->update(['settings' => json_encode(['color' => null, 'category' => null])]);

    $task = Task::factory()->for($workspace)->create(['title' => 'Ship the widget']);
    $task->assignees()->attach($user);
    setTaskStatus($task, $statusFieldId, $doneId);

    Log::spy();

    $this->actingAs($user);
    Filament::setTenant($workspace);

    livewire(Dashboard::class)
        ->assertSee('Ship the widget')
        ->assertDontSeeHtml('role="checkbox"');

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => $context['workspace_id'] === $workspace->id
            && $context['field_code'] === 'status');
});

it('refuses to complete a task when no status option carries the completed category', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;

    DB::table('custom_attribute_options')
        ->where('custom_attribute_id', taskStatusFieldId($workspace->id))
        ->update(['settings' => json_encode(['color' => null, 'category' => null])]);

    $task = Task::factory()->for($workspace)->create(['title' => 'Ship the widget']);
    $task->assignees()->attach($user);

    $this->actingAs($user);
    Filament::setTenant($workspace);

    expect(fn () => resolve(CompleteTask::class)->execute($user, $task))
        ->toThrow(fn (HttpException $e) => expect($e->getStatusCode())->toBe(422));
});

it('hides a cancelled task from the list without completing it', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $statusFieldId = taskStatusFieldId($workspace->id);
    $wontDoId = addTaskStatusOption($workspace->id, $statusFieldId, "Won't do", OptionCategory::Cancelled, 4);

    $abandoned = Task::factory()->for($workspace)->create(['title' => 'Abandon the widget']);
    $abandoned->assignees()->attach($user);
    setTaskStatus($abandoned, $statusFieldId, $wontDoId);

    $open = Task::factory()->for($workspace)->create(['title' => 'Ship the widget']);
    $open->assignees()->attach($user);

    $this->actingAs($user);
    Filament::setTenant($workspace);

    livewire(Dashboard::class)
        ->assertSee('Ship the widget')
        ->assertDontSee('Abandon the widget');
});

it('excludes both completed statuses and completes into the first by sort order', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $statusFieldId = taskStatusFieldId($workspace->id);
    $doneId = taskStatusOptionId($statusFieldId, OptionCategory::Completed);
    $shippedId = addTaskStatusOption($workspace->id, $statusFieldId, 'Shipped', OptionCategory::Completed, 5);

    $shipped = Task::factory()->for($workspace)->create(['title' => 'Already shipped']);
    $shipped->assignees()->attach($user);
    setTaskStatus($shipped, $statusFieldId, $shippedId);

    $open = Task::factory()->for($workspace)->create(['title' => 'Ship the widget']);
    $open->assignees()->attach($user);

    $this->actingAs($user);
    Filament::setTenant($workspace);

    livewire(Dashboard::class)
        ->assertSee('Ship the widget')
        ->assertDontSee('Already shipped')
        ->call('completeTask', $open->id)
        ->assertDontSee('Ship the widget');

    expect(DB::table('custom_attribute_values')->where('entity_id', $open->id)->value('string_value'))
        ->toBe($doneId);
});

it('links my tasks to the task list narrowed to the tasks assigned to the member', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $mine = Task::factory()->for($workspace)->create(['title' => 'Mine']);
    $mine->assignees()->attach($user);
    $theirs = Task::factory()->for($workspace)->create(['title' => 'Theirs']);

    $this->actingAs($user);
    Filament::setTenant($workspace);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::bootCurrentPanel();

    $link = livewire(Dashboard::class)->instance()->getTasksIndexUrl();
    parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

    expect($query)->toHaveKey('filters')->not->toHaveKey('tableFilters');

    Livewire::withQueryParams($query)->test(ManageTasks::class)
        ->loadTable()
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$theirs]);

    $this->get($link)->assertSuccessful();
});
