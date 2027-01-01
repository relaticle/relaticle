<?php

declare(strict_types=1);

use App\Domain\Records\Data\RowGroup;
use App\Domain\Records\Queries\RecordTableQuery;
use App\Domain\Records\Support\RecordTable;
use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Controllers\RecordPageController;
use App\Web\Records\Controllers\RecordTaskTickController;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordCells;
use App\Web\Records\Presenters\RecordTableProps;
use App\Web\Records\Presenters\TaskTicks;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(RecordPage::class, RecordPageController::class, RecordTaskTickController::class, RecordTable::class, RecordTableQuery::class, RecordTableProps::class, RecordCells::class, RowGroup::class, TaskTicks::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    $this->url = route('app.tasks.index', $this->workspace);
    $this->status = WorkspaceCustomAttribute::byCode($this->workspace->id, 'task', 'status')->load('options');
    $this->foreign = fn (): Workspace => User::factory()->withWorkspace()->create()->currentWorkspace;
    $this->withStatus = fn (string $title, ?string $status, array $values = []): Task => Task::factory()->for($this->workspace)->create([
        'title' => $title,
        'custom_attributes' => [...$values, 'status' => $status === null ? null : (string) $this->status->options->firstWhere('name', $status)->getKey()],
    ]);
    $this->rows = function (string $query = ''): array {
        $this->get("{$this->url}{$query}")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('rows', fn (Collection $rows): bool => ($this->loaded = $rows->all()) !== []));

        return $this->loaded;
    };
});

it('lists only the tasks of the workspace, each with every record it belongs to', function (): void {
    $task = Task::factory()->for($this->workspace)->create(['title' => 'Send the quote']);
    $linked = [
        'companies' => Company::factory()->for($this->workspace)->create(['name' => 'Acme']),
        'people' => People::factory()->for($this->workspace)->create(['name' => 'Ada']),
        'opportunities' => Opportunity::factory()->for($this->workspace)->create(['name' => 'Acme rollout']),
    ];
    array_walk($linked, fn (object $record, string $relation) => $task->{$relation}()->attach($record));
    Task::factory()->for(($this->foreign)())->create();

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Records/Index')
        ->where('entity', 'task')
        ->where('opensInForm', true)
        ->where('shape', null)
        ->where('urls.back', null));

    $rows = ($this->rows)();
    expect($rows['total'])->toBe(1)
        ->and($rows['data'][0]['cells']['title']['text'])->toBe('Send the quote')
        ->and(array_column($rows['data'][0]['cells']['relations']['records'], 'name'))->toEqualCanonicalizing(['Acme', 'Ada', 'Acme rollout']);
});

it('opens no page of its own for a task and sends an old link to the form', function (): void {
    $task = Task::factory()->for($this->workspace)->create();

    $this->get("{$this->url}/{$task->id}")->assertNotFound();
    $this->get("{$this->url}?tableAction=view&tableActionRecord={$task->id}")->assertRedirect("{$this->url}?task={$task->id}");
});

it('groups tasks by status in the order of the stages, with the ones without a status in a group of their own', function (): void {
    ($this->withStatus)('Second', 'Done');
    ($this->withStatus)('First', 'To do');
    ($this->withStatus)('Third', null);

    $asked = function (string $direction): array {
        ['groups' => $groups, 'data' => $data] = ($this->rows)("?grouping=status_group:{$direction}");

        return array_map(null, $groups, array_map(fn (array $row): string => $row['cells']['title']['text'], $data));
    };

    expect($asked('asc'))->toBe([['Status: To do', 'First'], ['Status: Done', 'Second'], ['Status: No Status', 'Third']])
        ->and(array_column($asked('desc'), 1))->toBe(['Second', 'First', 'Third'])
        ->and(($this->rows)('?grouping=creator_group:asc')['groups'])->toBeNull();
});

it('ticks a task off in the list and gives it the old status back', function (): void {
    $foreign = Task::factory()->for(($this->foreign)())->create();
    $task = ($this->withStatus)('Send the quote', 'In progress', ['due_date' => now()->subDay()->toDateTimeString()]);
    $doing = (string) $this->status->options->firstWhere('name', 'In progress')->getKey();

    expect(($this->rows)()['ticks'])->toBe(['done' => [], 'late' => [$task->id]]);

    $this->postJson("{$this->url}/table/{$task->id}/tick")->assertOk()->assertJsonPath('previous', $doing);
    expect(($this->rows)()['ticks'])->toBe(['done' => [$task->id], 'late' => []]);

    $this->deleteJson("{$this->url}/table/{$task->id}/tick", ['status' => $doing])->assertOk();
    expect((string) $task->fresh(['customAttributeValues.customAttribute'])->getCustomAttributeValue($this->status))->toBe($doing);

    $this->postJson("{$this->url}/table/{$foreign->id}/tick")->assertNotFound();
});

it('shows a checklist with its marks in the description column', function (): void {
    $item = fn (string $checked, string $text): string => "<li data-checked=\"{$checked}\" data-type=\"taskItem\"><label><input type=\"checkbox\"><span></span></label><div><p>{$text}</p></div></li>";
    ($this->withStatus)('Prepare', null, ['description' => "<p>Before Friday</p><ul data-type=\"taskList\">{$item('true', 'Call Bob')}{$item('false', 'Send quote')}</ul>"]);

    expect(collect(($this->rows)()['data'][0]['cells'])->pluck('text'))->toContain('Before Friday · [x] Call Bob · [ ] Send quote');
});

it('refuses a viewer a new task and every change of one', function (): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $task = ($this->withStatus)('Send the quote', 'To do');
    $this->actingAs($viewer);

    $this->getJson("{$this->url}/forms/task")->assertForbidden();
    $this->postJson("{$this->url}/table/{$task->id}/tick")->assertForbidden();
    $this->putJson("{$this->url}/forms/task/{$task->id}", ['title' => 'Changed', 'assignee_ids' => [], 'relations' => []])->assertForbidden();
    $this->postJson("{$this->url}/records/delete", ['ids' => [$task->id]])->assertForbidden();
    expect($task->fresh()->title)->toBe('Send the quote');
});

it('deletes, restores and force deletes only tasks of the workspace', function (): void {
    $task = Task::factory()->for($this->workspace)->create();
    $foreign = Task::factory()->for(($this->foreign)())->create();
    $change = fn (string $change): TestResponse => $this->postJson("{$this->url}/records/{$change}", ['ids' => [$task->id, $foreign->id]])->assertOk();
    $find = fn (Task $record): ?Task => Task::query()->withoutGlobalScopes()->find($record->id);

    $change('delete');
    expect($find($task)->trashed())->toBeTrue()
        ->and($find($foreign)->trashed())->toBeFalse();

    $change('restore');
    expect($find($task)->trashed())->toBeFalse();

    $change('delete');
    $change('force-delete');
    expect($find($task))->toBeNull()
        ->and($find($foreign))->not->toBeNull();
});

it('groups tasks by priority and titles each group with its option', function (): void {
    $priority = WorkspaceCustomAttribute::byCode($this->workspace->id, 'task', 'priority')->load('options');
    $option = $priority->options->first();
    Task::factory()->for($this->workspace)->create(['custom_attributes' => ['priority' => (string) $option->getKey()]]);

    expect(($this->rows)('?grouping=priority_group:asc')['groups'])->toBe(["Priority: {$option->name}"]);
});

it('reopens a finished task into the first open status and refuses a status of another attribute', function (): void {
    $task = ($this->withStatus)('Send the quote', 'To do');
    $foreign = (string) WorkspaceCustomAttribute::byCode($this->workspace->id, 'task', 'priority')->load('options')->options->first()->getKey();
    $current = fn (): string => (string) $task->fresh(['customAttributeValues.customAttribute'])->getCustomAttributeValue($this->status);

    $this->postJson("{$this->url}/table/{$task->id}/tick")->assertOk();
    $this->deleteJson("{$this->url}/table/{$task->id}/tick", ['status' => $foreign])->assertOk();
    expect($current())->toBe($this->status->terminalOptionIds()[0]);

    $this->deleteJson("{$this->url}/table/{$task->id}/tick")->assertOk();
    expect($current())->toBe((string) $this->status->options->first()->getKey());
});
