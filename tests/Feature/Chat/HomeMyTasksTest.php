<?php

declare(strict_types=1);

use App\Actions\Task\CompleteTask;
use App\Actions\Task\NotifyTaskAssignees;
use App\Actions\Task\UpdateTask;
use App\Domain\Tasks\Actions\ReopenTask;
use App\Features\OnboardSeed;
use App\Models\CustomAttributeValue;
use App\Models\Task;
use App\Models\User;
use App\Web\Home\ViewModels\HomeViewModel;
use App\Web\Records\Controllers\RecordTaskTickController;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Services\MyTasksService;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(
    CompleteTask::class,
    HomeViewModel::class,
    MyTasksService::class,
    NotifyTaskAssignees::class,
    RecordTaskTickController::class,
    ReopenTask::class,
    UpdateTask::class,
);

beforeEach(function (): void {
    Feature::define(OnboardSeed::class, false);

    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    $this->home = route('app.home', $this->workspace);
    $this->tasksUrl = route('app.tasks.index', $this->workspace);

    $this->myTasks = fn (): array => $this->get($this->home)->assertOk()->inertiaProps('tasks');
    $this->titles = fn (): array => array_column(($this->myTasks)()['items'], 'title');
    $this->tick = fn (Task $task): TestResponse => $this->postJson("{$this->tasksUrl}/table/{$task->id}/tick");
    $this->mine = function (string $title): Task {
        $task = Task::factory()->for($this->workspace)->create(['title' => $title]);
        $task->assignees()->attach($this->user);

        return $task;
    };
    $this->status = fn (Task $task): ?string => DB::table('custom_attribute_values')->where('entity_id', $task->id)->where('custom_attribute_id', taskStatusFieldId($task->workspace_id))->value('string_value');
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

it('lists no task when the member has none', function (): void {
    expect(($this->myTasks)()['items'])->toBe([]);
});

it('shows each due date on the calendar of the member and names the year only when it is not this one', function (): void {
    $this->travelTo(Date::parse('2026-06-01 12:00:00', 'UTC'));
    $this->user->update(['timezone' => 'Asia/Yerevan']);

    foreach (['This year' => '2026-09-15 21:30:00', 'Next year' => '2027-01-15 21:30:00'] as $title => $dueAt) {
        CustomAttributeValue::query()->create([
            'id' => (string) Str::ulid(),
            'entity_type' => 'task',
            'entity_id' => ($this->mine)($title)->id,
            'custom_attribute_id' => DB::table('custom_attributes')->where('tenant_id', $this->workspace->id)->where('entity_type', 'task')->where('code', 'due_date')->value('id'),
            'tenant_id' => $this->workspace->id,
            'datetime_value' => $dueAt,
        ]);
    }

    $dues = collect(($this->myTasks)()['items'])->pluck('due', 'title');

    expect($dues['This year'])->toMatchArray(['date' => '2026-09-16', 'text' => 'Sep 16'])
        ->and($dues['Next year'])->toMatchArray(['date' => '2027-01-16', 'text' => 'Jan 16, 2027']);
});

it('edits a task from its row and tells only the member newly assigned', function (): void {
    $added = User::factory()->create();
    $this->workspace->users()->attach($added, ['role' => 'member']);
    $task = ($this->mine)('Ship the widget');

    expect(($this->myTasks)()['items'][0]['url'])->toBe(route('app.tasks.index', ['workspace' => $this->workspace, 'task' => $task->id]));

    $this->putJson("{$this->tasksUrl}/forms/task/{$task->id}", ['title' => 'Ship the gadget', 'relations' => [], 'assignee_ids' => [$this->user->id, $added->id]])->assertOk();

    expect(($this->titles)())->toBe(['Ship the gadget'])
        ->and($added->notifications()->count())->toBe(1)
        ->and($this->user->notifications()->count())->toBe(0);
});

it('leaves a viewer the link to the task and no way to change or tick it', function (): void {
    $viewer = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($viewer, ['role' => 'viewer']);
    $task = Task::factory()->for($this->workspace)->create(['title' => 'Ship the widget']);
    $task->assignees()->attach($viewer);
    $this->actingAs($viewer);

    $this->get($this->home)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('tasks.items.0.title', 'Ship the widget')
        ->where('tasks.items.0.url', route('app.tasks.index', ['workspace' => $this->workspace, 'task' => $task->id]))
        ->where('tasks.canUpdate', false));
    $this->putJson("{$this->tasksUrl}/forms/task/{$task->id}", ['title' => 'Changed', 'relations' => [], 'assignee_ids' => []])->assertForbidden();
    ($this->tick)($task)->assertForbidden();

    expect($task->fresh()->title)->toBe('Ship the widget')
        ->and(($this->status)($task))->toBeNull();
});

it('neither opens, changes nor ticks a task of another workspace, nor one that is gone', function (): void {
    $foreign = Task::factory()->for(User::factory()->withPersonalWorkspace()->create()->currentWorkspace)->create(['title' => 'Not yours']);
    $gone = ($this->mine)('Gone');
    $gone->forceDelete();

    foreach ([$foreign, $gone] as $task) {
        $this->getJson("{$this->tasksUrl}/forms/task/{$task->id}")->assertNotFound();
        $this->putJson("{$this->tasksUrl}/forms/task/{$task->id}", ['title' => 'Mine', 'relations' => [], 'assignee_ids' => []])->assertNotFound();
        ($this->tick)($task)->assertNotFound();
    }

    expect($foreign->fresh()->title)->toBe('Not yours')
        ->and(DB::table('custom_attribute_values')->where('entity_id', $foreign->id)->count())->toBe(0);
});

it('completes a ticked task into the completed status, under any name, and drops it from the list', function (bool $renamed): void {
    $completedId = taskStatusOptionId(taskStatusFieldId($this->workspace->id), OptionCategory::Completed);

    if ($renamed) {
        DB::table('custom_attribute_options')->where('id', $completedId)->update(['name' => 'Shipped']);
    }

    $task = ($this->mine)('Ship the widget');

    expect(($this->myTasks)()['canTick'])->toBeTrue();

    ($this->tick)($task)->assertOk();

    expect(($this->titles)())->toBe([])
        ->and(($this->status)($task))->toBe($completedId);
})->with(['the Done option' => [false], 'a renamed completed option' => [true]]);

it('puts a ticked task back in the status it had when Undo is used', function (bool $hadStatus): void {
    $statusFieldId = taskStatusFieldId($this->workspace->id);
    $startedId = taskStatusOptionId($statusFieldId, OptionCategory::Started);
    $task = ($this->mine)('Ship the widget');

    if ($hadStatus) {
        setTaskStatus($task, $statusFieldId, $startedId);
    }

    $previous = ($this->tick)($task)->assertOk()->json('previous');

    expect(($this->titles)())->toBe([]);

    $this->deleteJson("{$this->tasksUrl}/table/{$task->id}/tick", ['status' => $previous])->assertOk();

    expect(($this->titles)())->toBe(['Ship the widget'])
        ->and(($this->status)($task))->toBe($hadStatus ? $startedId : null);
})->with(['a started task' => [true], 'a task without a status' => [false]]);

it('offers no tick when no status option can complete a task, and refuses one', function (Closure $breakStatus): void {
    $task = ($this->mine)('Ship the widget');
    $breakStatus->call($this, taskStatusFieldId($this->workspace->id));

    $tasks = ($this->myTasks)();

    expect(array_column($tasks['items'], 'title'))->toBe(['Ship the widget'])
        ->and($tasks['canTick'])->toBeFalse()
        ->and(($this->tick)($task)->status())->toBe(422)
        ->and(($this->status)($task))->toBeNull();
})->with([
    'no Done option' => [fn (string $statusFieldId): int => DB::table('custom_attribute_options')->where('custom_attribute_id', $statusFieldId)->where('name', 'Done')->delete()],
    'no option in the completed category' => [fn (string $statusFieldId): int => DB::table('custom_attribute_options')->where('custom_attribute_id', $statusFieldId)->update(['settings' => json_encode(['color' => null, 'category' => null])])],
]);

it('keeps listing a finished task and warns when no status option is categorised', function (): void {
    $statusFieldId = taskStatusFieldId($this->workspace->id);
    $doneId = taskStatusOptionId($statusFieldId, OptionCategory::Completed);

    DB::table('custom_attribute_options')
        ->where('custom_attribute_id', $statusFieldId)
        ->update(['settings' => json_encode(['color' => null, 'category' => null])]);

    setTaskStatus(($this->mine)('Ship the widget'), $statusFieldId, $doneId);

    Log::spy();

    $tasks = ($this->myTasks)();

    expect(array_column($tasks['items'], 'title'))->toBe(['Ship the widget'])
        ->and($tasks['canTick'])->toBeFalse();

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => $context['workspace_id'] === $this->workspace->id
            && $context['field_code'] === 'status');
});

it('writes the Done option of the task workspace, not the ambient tenant, when the user belongs to both', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $other = User::factory()->withPersonalWorkspace()->create();
    $other->currentWorkspace->users()->attach($user, ['role' => 'member']);

    $task = Task::factory()->for($other->currentWorkspace)->create(['title' => 'Cross-workspace task']);

    $this->actingAs($user);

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

it('refuses to complete a task when no status option carries the completed category', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;

    DB::table('custom_attribute_options')
        ->where('custom_attribute_id', taskStatusFieldId($workspace->id))
        ->update(['settings' => json_encode(['color' => null, 'category' => null])]);

    $task = Task::factory()->for($workspace)->create(['title' => 'Ship the widget']);
    $task->assignees()->attach($user);

    $this->actingAs($user);

    expect(fn () => resolve(CompleteTask::class)->execute($user, $task))
        ->toThrow(fn (HttpException $e) => expect($e->getStatusCode())->toBe(422));
});

it('hides a cancelled task from the list without completing it', function (): void {
    $wontDoId = addTaskStatusOption($this->workspace->id, taskStatusFieldId($this->workspace->id), "Won't do", OptionCategory::Cancelled, 4);
    $abandoned = ($this->mine)('Abandon the widget');
    setTaskStatus($abandoned, taskStatusFieldId($this->workspace->id), $wontDoId);
    ($this->mine)('Ship the widget');

    expect(($this->titles)())->toBe(['Ship the widget'])
        ->and(($this->status)($abandoned))->toBe($wontDoId);
});

it('excludes both completed statuses and completes into the first by sort order', function (): void {
    $statusFieldId = taskStatusFieldId($this->workspace->id);
    $doneId = taskStatusOptionId($statusFieldId, OptionCategory::Completed);
    $shippedId = addTaskStatusOption($this->workspace->id, $statusFieldId, 'Shipped', OptionCategory::Completed, 5);
    setTaskStatus(($this->mine)('Already shipped'), $statusFieldId, $shippedId);
    $open = ($this->mine)('Ship the widget');

    expect(($this->titles)())->toBe(['Ship the widget']);

    ($this->tick)($open)->assertOk();

    expect(($this->titles)())->toBe([])
        ->and(($this->status)($open))->toBe($doneId);
});

it('links my tasks to the task list narrowed to the tasks assigned to the member', function (): void {
    ($this->mine)('Mine');
    Task::factory()->for($this->workspace)->create(['title' => 'Theirs']);

    $link = $this->get($this->home)->inertiaProps('urls.myTasks');
    parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

    expect($query)->toHaveKey('filters')->not->toHaveKey('tableFilters');

    $this->get($link)->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('rows', fn (Collection $rows): bool => collect($rows['data'])->pluck('cells.title.text')->all() === ['Mine']));
});
