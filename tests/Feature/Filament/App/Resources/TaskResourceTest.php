<?php

declare(strict_types=1);

use App\Actions\Task\NotifyTaskAssignees;
use App\Enums\CustomAttributes\TaskField;
use App\Enums\WorkspaceRole;
use App\Filament\CustomAttributes\RichEditorFieldType;
use App\Filament\CustomAttributes\RichTextColumn;
use App\Filament\Resources\TaskResource;
use App\Filament\Resources\TaskResource\Pages\ManageTasks;
use App\Filament\RichEditor\ChecklistPlugin;
use App\Filament\RichEditor\SlashMenuPlugin;
use App\Filament\RichEditor\TaskItem;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskAssignedNotification;
use App\Support\Locales;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Support\Enums\IconSize;
use Filament\Tables\Columns\Column;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

use function Filament\Support\generate_icon_html;

mutates(
    ManageTasks::class,
    NotifyTaskAssignees::class,
    TaskResource::class,
    ChecklistPlugin::class,
    TaskItem::class,
    RichEditorFieldType::class,
    RichTextColumn::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
});

it('can render the index page', function (): void {
    livewire(ManageTasks::class)
        ->loadTable()
        ->assertOk();
});

it('opens the create form without reading saved values or repeating a field query for each field', function (): void {
    $page = livewire(ManageTasks::class);

    DB::enableQueryLog();
    $page->mountAction('create');

    $queries = collect(DB::getQueryLog())->pluck('query');

    expect($queries->filter(fn (string $sql): bool => str_contains($sql, 'from "custom_attribute_values"')))->toBeEmpty()
        ->and($queries->filter(fn (string $sql): bool => str_starts_with($sql, 'select * from "custom_attributes"'))->countBy()->max())->toBeLessThanOrEqual(2);
});

it('keeps status, priority and due date in that order whatever order the workspace gave its attributes', function (): void {
    foreach ([TaskField::DUE_DATE, TaskField::PRIORITY, TaskField::STATUS] as $position => $field) {
        CustomAttribute::query()->forEntity(Task::class)->where('code', $field)->firstOrFail()->update(['sort_order' => $position]);
    }

    $fields = livewire(ManageTasks::class)->mountAction('create')->instance()->getSchema('mountedActionSchema0')->getFlatFields();
    $row = ['custom_attributes.status', 'custom_attributes.priority', 'custom_attributes.due_date'];

    expect(array_values(array_intersect(array_keys($fields), $row)))->toBe($row);
});

it('shows each block of a rich-text description as its own segment in the list cell', function (): void {
    $description = CustomAttribute::query()->forEntity(Task::class)->where('code', TaskField::DESCRIPTION)->firstOrFail();
    $task = Task::factory()->for($this->workspace, 'workspace')->create();
    $task->saveCustomAttributeValue($description, '<h2>Agenda</h2><p>Walk the buying team</p><ul><li><p>Pricing</p></li><li><p>Timeline</p></li></ul>');

    livewire(ManageTasks::class)
        ->assertTableColumnStateSet('custom_attributes.description', 'Agenda · Walk the buying team · Pricing · Timeline', $task);
});

it('describes an empty list in one line', function (): void {
    livewire(ManageTasks::class)
        ->loadTable()
        ->assertSee('Tasks you add appear here.');
});

// Column metadata is checked against a single mounted table rather than one
// dataset case per column: mounting the page dominates the cost, and Filament's
// assertion messages already name the offending column.
it('heads every column but the task title with an icon', function (): void {
    $hasIcon = fn (Column $column): bool => str_contains((string) $column->getLabel(), '<svg');

    livewire(ManageTasks::class)
        ->loadTable()
        ->assertTableColumnExists('title', fn (Column $column): bool => ! $hasIcon($column))
        ->assertTableColumnExists('relations', $hasIcon)
        ->assertTableColumnExists('assignees.name', $hasIcon)
        ->assertTableColumnExists('created_at', $hasIcon);
});

it('heads the relations column with the link icon', function (): void {
    $linkIcon = generate_icon_html('lucide-link', size: IconSize::Small)->toHtml();

    livewire(ManageTasks::class)
        ->loadTable()
        ->assertTableColumnExists('relations', fn (Column $column): bool => str_contains((string) $column->getLabel(), $linkIcon));
});

it('exposes the expected table columns', function (): void {
    $table = livewire(ManageTasks::class)->loadTable();

    foreach (['title', 'relations', 'assignees.name', 'creator.name', 'created_at', 'updated_at', 'deleted_at'] as $column) {
        $table->assertTableColumnExists($column);
    }

    foreach (['title', 'relations', 'assignees.name', 'creator.name', 'created_at', 'updated_at', 'deleted_at'] as $column) {
        $table->assertTableColumnVisible($column);
    }

    foreach (['title', 'relations', 'creator.name'] as $column) {
        $table->assertCanRenderTableColumn($column);
    }

    foreach (['assignees.name', 'created_at', 'updated_at', 'deleted_at'] as $column) {
        $table->assertCanNotRenderTableColumn($column);
    }
});

it('can sort `:dataset` column', function (string $column): void {
    $records = Task::factory(3)->recycle([$this->user, $this->workspace])->create();

    $sortingKey = data_get($records->first(), $column) instanceof BackedEnum
        ? fn (Model $record) => data_get($record, $column)->value
        : $column;

    livewire(ManageTasks::class)
        ->loadTable()
        ->toggleAllTableColumns()
        ->sortTable($column)
        ->assertCanSeeTableRecords($records->sortBy($sortingKey), inOrder: true)
        ->sortTable($column, 'desc')
        ->assertCanSeeTableRecords($records->sortByDesc($sortingKey), inOrder: true);
})->with(['creator.name', 'created_at', 'updated_at', 'deleted_at']);

it('narrows the list with a contains rule on its title', function (): void {
    $records = Task::factory(3)->recycle([$this->user, $this->workspace])->create();
    $value = $records->first()->title;

    livewire(ManageTasks::class)
        ->loadTable()
        ->call('setFilterRules', [['field' => 'title', 'condition' => 'contains', 'value' => $value]])
        ->assertCanSeeTableRecords($records->filter(fn (Model $record): bool => $record->title === $value))
        ->assertCanNotSeeTableRecords($records->filter(fn (Model $record): bool => $record->title !== $value));
});

it('narrows the list by creator to the records one member holds', function (): void {
    $colleague = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($colleague, ['role' => 'member']);
    $mine = Task::factory()->recycle([$this->user, $this->workspace])->create(['creator_id' => $this->user->getKey()]);
    $theirs = Task::factory()->recycle([$this->user, $this->workspace])->create(['creator_id' => $colleague->getKey()]);

    livewire(ManageTasks::class)
        ->loadTable()
        ->call('setFilterRules', [['field' => 'creator', 'condition' => 'is_any_of', 'value' => [$colleague->getKey()]]])
        ->assertCanSeeTableRecords([$theirs])
        ->assertCanNotSeeTableRecords([$mine]);
});

it('narrows the list to the tasks assigned to a member', function (): void {
    $assigned = Task::factory()->recycle([$this->user, $this->workspace])->create();
    $other = Task::factory()->recycle([$this->user, $this->workspace])->create();
    $assigned->assignees()->attach($this->user);

    livewire(ManageTasks::class)
        ->loadTable()
        ->call('setFilterRules', [['field' => 'assignees', 'condition' => 'is_any_of', 'value' => [$this->user->getKey()]]])
        ->assertCanSeeTableRecords([$assigned])
        ->assertCanNotSeeTableRecords([$other]);
});

it('cannot display trashed records by default', function (): void {
    $records = Task::factory()->count(4)->recycle([$this->user, $this->workspace])->create();
    $trashedRecords = Task::factory()->trashed()->count(6)->recycle([$this->user, $this->workspace])->create();

    livewire(ManageTasks::class)
        ->loadTable()
        ->assertCanSeeTableRecords($records)
        ->assertCanNotSeeTableRecords($trashedRecords)
        ->assertCountTableRecords(4);
});

it('can paginate records', function (): void {
    $records = Task::factory(20)->recycle([$this->user, $this->workspace])->create();

    livewire(ManageTasks::class)
        ->loadTable()
        ->assertCanSeeTableRecords($records->take(10), inOrder: true)
        ->call('gotoPage', 2)
        ->assertCanSeeTableRecords($records->skip(10)->take(10), inOrder: true);
});

it('can bulk delete records', function (): void {
    $records = Task::factory(5)->recycle([$this->user, $this->workspace])->create();

    livewire(ManageTasks::class)
        ->loadTable()
        ->assertCanSeeTableRecords($records)
        ->selectTableRecords($records)
        // NOTE: Using direct action array instead of TestAction::make()->bulk()
        // because TestAction triggers unnecessary form building during bulk actions
        ->callAction([['name' => 'delete', 'context' => ['table' => true, 'bulk' => true]]])
        ->assertNotified()
        ->assertCanNotSeeTableRecords($records);

    $this->assertSoftDeleted($records);
});

it('bulk deletes the live tasks of a selection that also holds a deleted one', function (): void {
    [$live, $deleted] = Task::factory(2)->recycle([$this->user, $this->workspace])->create()->all();
    $deleted->delete();

    livewire(ManageTasks::class)
        ->loadTable()
        ->filterTable('trashed', true)
        ->selectTableRecords([$deleted, $live])
        ->callAction([['name' => 'delete', 'context' => ['table' => true, 'bulk' => true]]])
        ->assertNotified(__('filament-actions::delete.multiple.notifications.deleted.title'));

    $this->assertSoftDeleted($live);
});

it('bulk deletes the other tasks when one refuses', function (): void {
    [$refused, $live] = Task::factory(2)->recycle([$this->user, $this->workspace])->create()->all();
    Task::deleting(static fn (Task $task): ?bool => $task->is($refused) ? throw new RuntimeException('Refused') : null);

    livewire(ManageTasks::class)
        ->loadTable()
        ->selectTableRecords([$refused, $live])
        ->callAction([['name' => 'delete', 'context' => ['table' => true, 'bulk' => true]]])
        ->assertNotified();

    $this->assertSoftDeleted($live);
    $this->assertNotSoftDeleted($refused);
});

it('can create a task', function (): void {
    livewire(ManageTasks::class)
        ->loadTable()
        ->callAction('create', data: [
            'title' => 'New Task',
        ])
        ->assertHasNoActionErrors();

    $this->assertDatabaseHas(Task::class, [
        'title' => 'New Task',
        'workspace_id' => $this->workspace->id,
    ]);
});

// The create action reads assignee ids straight off submitted form state, and form
// state is client-controlled: nothing stops a hand-crafted Livewire payload naming a
// user from another workspace. The option query is what rejects it, because Filament
// builds the field's `in` rule from that same query.
it('rejects a create payload naming an assignee outside the workspace', function (): void {
    $outsider = User::factory()->withWorkspace()->create();

    livewire(ManageTasks::class)
        ->loadTable()
        ->callAction('create', data: [
            'title' => 'Outsider Task',
            'assignees' => [$outsider->id],
        ])
        ->assertHasActionErrors(['assignees.0']);

    expect(Task::query()->where('title', 'Outsider Task')->exists())->toBeFalse()
        ->and($outsider->notifications()->count())->toBe(0);
});

it('notifies a newly assigned member with a deep-link that opens the task edit modal', function (): void {
    $assignee = User::factory()->create();
    $this->workspace->users()->attach($assignee, ['role' => 'admin']);

    livewire(ManageTasks::class)
        ->loadTable()
        ->callAction('create', data: [
            'title' => 'Assigned Task',
            'assignees' => [$assignee->id],
        ])
        ->assertHasNoActionErrors();

    $task = Task::query()->where('title', 'Assigned Task')->sole();
    $url = TaskAssignedNotification::present($assignee->notifications()->sole())->getActions()[0]->getUrl();

    expect($url)->toEndWith('/tasks?task='.$task->getKey());
});

it('notifies only the assignees submitted through the create action', function (): void {
    Notification::fake();

    $intendedAssignee = User::factory()->create([
        'notification_preferences' => ['task_assigned' => ['email' => true]],
    ]);
    $concurrentAssignee = User::factory()->create([
        'notification_preferences' => ['task_assigned' => ['email' => true]],
    ]);
    $this->workspace->users()->attach([$intendedAssignee->id, $concurrentAssignee->id], ['role' => 'member']);

    $concurrentAssignmentAdded = false;
    DB::listen(function (QueryExecuted $query) use ($concurrentAssignee, &$concurrentAssignmentAdded): void {
        if ($concurrentAssignmentAdded || ! str_contains($query->sql, 'insert into "task_user"')) {
            return;
        }

        $taskId = DB::table('tasks')->where('title', 'Filament notification race')->value('id');

        if (! is_string($taskId)) {
            return;
        }

        $concurrentAssignmentAdded = true;
        DB::table('task_user')->insert([
            'task_id' => $taskId,
            'user_id' => $concurrentAssignee->id,
        ]);
    });

    livewire(ManageTasks::class)
        ->loadTable()
        ->callAction('create', data: [
            'title' => 'Filament notification race',
            'assignees' => [$intendedAssignee->id],
        ])
        ->assertHasNoActionErrors();

    Notification::assertSentTo($intendedAssignee, TaskAssignedNotification::class, fn (TaskAssignedNotification $notification, array $channels): bool => in_array('mail', $channels, true));
    Notification::assertNotSentTo($concurrentAssignee, TaskAssignedNotification::class);
});

it('links companies, people and opportunities to a task from the relations picker', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $person = People::factory()->recycle([$this->user, $this->workspace])->create();
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ManageTasks::class)
        ->loadTable()
        ->callAction('create', data: [
            'title' => 'Send the renewal quote',
            'relations' => ["company:{$company->id}", "people:{$person->id}", "opportunity:{$opportunity->id}"],
        ])
        ->assertHasNoActionErrors();

    $task = Task::query()->where('title', 'Send the renewal quote')->sole();

    expect($task->companies->modelKeys())->toBe([$company->id])
        ->and($task->people->modelKeys())->toBe([$person->id])
        ->and($task->opportunities->modelKeys())->toBe([$opportunity->id]);
});

it('can edit a task', function (): void {
    $record = Task::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ManageTasks::class)
        ->loadTable()
        ->callAction(TestAction::make('edit')->table($record), data: [
            'title' => 'Updated Task',
        ])
        ->assertHasNoActionErrors();

    expect($record->refresh()->title)->toBe('Updated Task');
});

it('opens a task read-only for a member who can view but not edit it', function (): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $record = Task::factory()->recycle([$this->user, $this->workspace])->create(['title' => 'Read me']);

    $this->actingAs($viewer);

    livewire(ManageTasks::class)
        ->loadTable()
        ->assertActionHidden(TestAction::make('edit')->table($record))
        ->mountAction(TestAction::make('view')->table($record))
        ->assertActionMounted(TestAction::make('view')->table($record))
        ->assertSchemaStateSet(['title' => 'Read me']);
});

it('keeps the open task in the address bar as ?task= and drops it on close', function (): void {
    $record = Task::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ManageTasks::class)
        ->loadTable()
        ->assertSet('openTaskId', null)
        ->mountAction(TestAction::make('edit')->table($record))
        ->assertSet('openTaskId', $record->getKey())
        ->unmountAction()
        ->assertSet('openTaskId', null);
});

it('keeps a ?task= link to a deleted task so the activity log can open it', function (): void {
    $record = Task::factory()->recycle([$this->user, $this->workspace])->create();
    $record->delete();

    Livewire::withQueryParams(['task' => $record->getKey()])
        ->test(ManageTasks::class)
        ->assertSet('openTaskId', $record->getKey())
        ->loadTable()
        ->mountAction(TestAction::make('edit')->table($record))
        ->assertActionMounted(TestAction::make('edit')->table($record))
        ->assertSet('openTaskId', $record->getKey());
});

it('ignores a ?task= link to a task in another workspace', function (): void {
    $foreign = Task::factory()->create();

    Livewire::withQueryParams(['task' => $foreign->getKey()])
        ->test(ManageTasks::class)
        ->loadTable()
        ->assertSet('openTaskId', null);
});

it('opens the read-only view when a viewer follows a link to edit a task', function (): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $record = Task::factory()->recycle([$this->user, $this->workspace])->create();

    $this->actingAs($viewer);

    Livewire::withQueryParams(['tableAction' => 'edit', 'tableActionRecord' => $record->getKey()])
        ->test(ManageTasks::class)
        ->loadTable()
        ->call('mountDefaultActions')
        ->assertSet('mountedActions.0.name', 'view')
        ->assertSet('mountedActions.0.context.recordKey', $record->getKey());
});

it('keeps a member who can edit on the edit action', function (): void {
    $record = Task::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ManageTasks::class)
        ->loadTable()
        ->assertActionHidden(TestAction::make('view')->table($record))
        ->assertActionVisible(TestAction::make('edit')->table($record));
});

it('notifies only the member newly assigned through the edit action', function (): void {
    $kept = User::factory()->create();
    $added = User::factory()->create();
    $this->workspace->users()->attach([$kept->id, $added->id], ['role' => 'member']);

    $record = Task::factory()->recycle([$this->user, $this->workspace])->create();
    $record->assignees()->attach($kept);

    livewire(ManageTasks::class)
        ->loadTable()
        ->callAction(TestAction::make('edit')->table($record), data: [
            'assignees' => [$kept->id, $added->id],
        ])
        ->assertHasNoActionErrors();

    expect($record->refresh()->assignees->modelKeys())->toEqualCanonicalizing([$kept->id, $added->id])
        ->and($added->notifications()->count())->toBe(1)
        ->and($kept->notifications()->count())->toBe(0);
});

it('removes one assignee, then clears every assignee, through the edit action', function (): void {
    [$kept, $removed] = User::factory()->count(2)->create()->all();
    $this->workspace->users()->attach([$kept->id, $removed->id], ['role' => 'member']);

    $record = Task::factory()->recycle([$this->user, $this->workspace])->create();
    $record->assignees()->attach([$kept->id, $removed->id]);

    livewire(ManageTasks::class)
        ->loadTable()
        ->callAction(TestAction::make('edit')->table($record), data: ['assignees' => [$kept->id]])
        ->assertHasNoActionErrors();

    expect($record->refresh()->assignees->modelKeys())->toBe([$kept->id]);

    livewire(ManageTasks::class)
        ->loadTable()
        ->callAction(TestAction::make('edit')->table($record), data: ['assignees' => []])
        ->assertHasNoActionErrors();

    expect($record->refresh()->assignees)->toBeEmpty();
});

it('keeps a former member on a task through the edit action, whichever members change', function (): void {
    [$former, $removed, $added] = User::factory()->count(3)->create()->all();
    $this->workspace->users()->attach([$removed->id, $added->id], ['role' => 'member']);
    $record = Task::factory()->recycle([$this->user, $this->workspace])->create();
    $record->assignees()->attach([$former->id, $removed->id]);

    livewire(ManageTasks::class)
        ->loadTable()
        ->callAction(TestAction::make('edit')->table($record), data: ['title' => 'New title'])
        ->assertHasNoActionErrors();

    expect($record->refresh()->title)->toBe('New title')
        ->and($record->assignees->modelKeys())->toEqualCanonicalizing([$former->id, $removed->id]);

    livewire(ManageTasks::class)
        ->loadTable()
        ->callAction(TestAction::make('edit')->table($record), data: ['assignees' => [$added->id]])
        ->assertHasNoActionErrors();

    expect($record->refresh()->assignees->modelKeys())->toEqualCanonicalizing([$former->id, $added->id]);
});

it('rejects an edit payload naming an assignee outside the workspace', function (): void {
    $outsider = User::factory()->withWorkspace()->create();
    $record = Task::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ManageTasks::class)
        ->loadTable()
        ->callAction(TestAction::make('edit')->table($record), data: ['assignees' => [$outsider->id]])
        ->assertHasActionErrors(['assignees.0']);

    expect($record->refresh()->assignees)->toBeEmpty()
        ->and($outsider->notifications()->count())->toBe(0);
});

it('leaves a user from another workspace out of the assignee picker when the payload names one', function (): void {
    $outsider = User::factory()->withWorkspace()->create(['name' => 'Otto Outsider']);
    $record = Task::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ManageTasks::class)
        ->loadTable()
        ->mountAction(TestAction::make('edit')->table($record))
        ->set('mountedActions.0.data.assignees', [$outsider->getKey()])
        ->assertMountedActionModalDontSee('Otto Outsider');
});

it('offers delete for a task in the bulk bar, not on its row', function (): void {
    $record = Task::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ManageTasks::class)
        ->loadTable()
        ->assertActionDoesNotExist(TestAction::make('delete')->table($record))
        ->assertActionExists(TestAction::make('delete')->table()->bulk());
});

it('validates title is required on create', function (): void {
    livewire(ManageTasks::class)
        ->loadTable()
        ->callAction('create', data: [
            'title' => null,
        ])
        ->assertHasActionErrors(['title' => 'required']);
});

it('refuses a title longer than the column holds', function (): void {
    livewire(ManageTasks::class)
        ->callAction('create', data: [
            'title' => str_repeat('a', 256),
        ])
        ->assertHasActionErrors(['title' => 'max']);

    expect(Task::query()->count())->toBe(0);
});

it('has `:dataset` filter', function (string $filter): void {
    livewire(ManageTasks::class)
        ->loadTable()
        ->assertTableFilterExists($filter);
})->with(['conditions', 'trashed']);

it('sets creator_id and workspace_id via observer when creating a task', function (): void {
    livewire(ManageTasks::class)
        ->loadTable()
        ->callAction('create', data: [
            'title' => 'Observer Test Task',
        ])
        ->assertHasNoActionErrors();

    $task = Task::query()->where('title', 'Observer Test Task')->first();

    expect($task->creator_id)->toBe($this->user->id)
        ->and($task->workspace_id)->toBe($this->workspace->id);
});

it('authorizes workspace member to view and update own workspace task', function (): void {
    $record = Task::factory()->recycle([$this->user, $this->workspace])->create();

    expect($this->user->can('view', $record))->toBeTrue()
        ->and($this->user->can('update', $record))->toBeTrue()
        ->and($this->user->can('delete', $record))->toBeTrue();
});

it('denies non-workspace-member from viewing another workspace task', function (): void {
    $otherUser = User::factory()->withWorkspace()->create();
    $otherWorkspace = $otherUser->currentWorkspace;

    $this->actingAs($otherUser);
    $record = Task::factory()->for($otherWorkspace)->create();
    $this->actingAs($this->user);

    expect($this->user->can('view', $record))->toBeFalse()
        ->and($this->user->can('update', $record))->toBeFalse()
        ->and($this->user->can('delete', $record))->toBeFalse();
});

/**
 * The picker resolves its timezone from the same TimezoneManager the table columns read,
 * so display and entry cannot drift apart. This asserts the *input* direction, where a
 * regression would silently shift every datetime a user types.
 */
it('stores a datetime typed in the user timezone as utc', function (): void {
    $this->user->forceFill(['timezone' => 'Asia/Tokyo'])->save();

    // A real request has the panel bound by Filament's middleware; the harness does not,
    // and the conversion is deliberately scoped to the app panel.
    Filament::setCurrentPanel(Filament::getPanel('app'));

    $dueField = DB::table('custom_attributes')
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'task')
        ->where('code', 'due_date')
        ->value('id');

    expect($dueField)->not->toBeNull();

    livewire(ManageTasks::class)
        ->loadTable()
        ->callAction(TestAction::make('create'), [
            'title' => 'typed in Tokyo',
            'custom_attributes' => ['due_date' => '2026-08-19 08:30:00'],
        ])
        ->assertHasNoActionErrors();

    $task = Task::query()->where('title', 'typed in Tokyo')->sole();

    $stored = DB::table('custom_attribute_values')
        ->where('entity_id', $task->getKey())
        ->where('entity_type', 'task')
        ->where('custom_attribute_id', $dueField)
        ->value('datetime_value');

    // 08:30 on the 19th in Tokyo is 23:30 the previous evening in UTC.
    expect($stored)->toBe('2026-08-18 23:30:00');
});

/**
 * The other half of the round trip: a due date typed in the user's zone has to come
 * back out of the table reading the same wall clock it was entered with. The list is
 * the primary view of a task, so a shift here is what a customer actually sees.
 */
it('renders a custom-attribute datetime in the user timezone in the table', function (): void {
    $this->user->forceFill(['timezone' => 'Asia/Tokyo'])->save();
    Filament::setCurrentPanel(Filament::getPanel('app'));

    livewire(ManageTasks::class)
        ->loadTable()
        ->callAction(TestAction::make('create'), [
            'title' => 'round trips through Tokyo',
            'custom_attributes' => ['due_date' => '2026-08-19 08:30:00'],
        ])
        ->assertHasNoActionErrors();

    livewire(ManageTasks::class)
        ->loadTable()
        ->assertOk()
        ->assertSee('Aug 19, 2026 08:30')
        ->assertDontSee('Aug 18, 2026 23:30');
});

/**
 * A custom-attribute datetime has to read like the `created_at` next to it, so the column
 * takes the table's format rather than one of its own. The seconds are the tell: the
 * table default carries them, and the literal this class used to hardcode did not.
 */
it('renders a custom-attribute datetime in the same format as the table default', function (): void {
    $this->user->forceFill(['timezone' => 'Asia/Tokyo'])->save();
    Filament::setCurrentPanel(Filament::getPanel('app'));

    livewire(ManageTasks::class)
        ->loadTable()
        ->callAction(TestAction::make('create'), [
            'title' => 'formatted like its neighbours',
            'custom_attributes' => ['due_date' => '2026-08-19 08:30:00'],
        ])
        ->assertHasNoActionErrors();

    $format = Table::make(new ManageTasks)->getDefaultDateTimeDisplayFormat();

    livewire(ManageTasks::class)
        ->loadTable()
        ->assertOk()
        ->assertSee(Date::parse('2026-08-19 08:30:00', 'Asia/Tokyo')->translatedFormat($format));
});

it('shows a due date in the task form the way tables and record pages write it', function (): void {
    $page = livewire(ManageTasks::class)
        ->loadTable()
        ->mountAction('create')
        ->instance();

    $picker = collect($page->getSchema($page->getMountedActionSchemaName())->getFlatComponents(withHidden: true))
        ->first(fn (Component $component): bool => $component instanceof DateTimePicker);

    expect(Date::parse('2026-10-09 19:56:31')->format($picker->getDisplayFormat()))->toBe('Oct 9, 2026 19:56');
});

it('gives the task description the borderless document canvas', function (): void {
    $page = livewire(ManageTasks::class)
        ->loadTable()
        ->mountAction('create')
        ->instance();

    $editor = collect($page->getSchema($page->getMountedActionSchemaName())->getFlatComponents(withHidden: true))
        ->first(fn (Component $component): bool => $component instanceof RichEditor);

    expect($editor->getExtraAttributes())->toHaveKey('data-slash-menu')
        ->and($editor->getExtraAttributes()['class'])->toContain('fi-fo-rich-editor-seamless');
});

function taskResourceChecklistHtml(): string
{
    return '<ul data-type="taskList">'
        .'<li data-checked="true" data-type="taskItem"><label><input type="checkbox" checked="checked"><span></span></label><div><p>Call Bob</p></div></li>'
        .'<li data-checked="false" data-type="taskItem"><label><input type="checkbox"><span></span></label><div><p>Send quote</p></div></li>'
        .'</ul><p>Notes</p><table><tbody><tr><td><p>Cell one</p></td><td><p>Cell two</p></td></tr></tbody></table>';
}

function taskResourceDescriptionField(): CustomAttribute
{
    return CustomAttribute::query()->where('entity_type', 'task')->where('code', 'description')->firstOrFail();
}

it('keeps a checklist and its ticks when a task is saved from the edit form', function (): void {
    $record = Task::factory()->recycle([$this->user, $this->workspace])->create();
    $record->saveCustomAttributeValue(taskResourceDescriptionField(), taskResourceChecklistHtml());

    livewire(ManageTasks::class)
        ->loadTable()
        ->callAction(TestAction::make('edit')->table($record), data: ['title' => 'Renamed'])
        ->assertHasNoActionErrors();

    $description = $record->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue(taskResourceDescriptionField());

    expect(substr_count($description, 'data-checked="true"'))->toBe(1)
        ->and(substr_count($description, 'data-checked="false"'))->toBe(1)
        ->and($description)->toContain('Call Bob', 'Send quote', '<p>Notes</p>', '<table');
});

it('shows a viewer the checklist with its ticks', function (): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $record = Task::factory()->recycle([$this->user, $this->workspace])->create();
    $record->saveCustomAttributeValue(taskResourceDescriptionField(), taskResourceChecklistHtml());

    $this->actingAs($viewer);

    $page = livewire(ManageTasks::class)
        ->loadTable()
        ->mountAction(TestAction::make('view')->table($record))
        ->instance();

    $editor = collect($page->getSchema($page->getMountedActionSchemaName())->getFlatComponents(withHidden: true))
        ->first(fn (Component $component): bool => $component instanceof RichEditor);

    expect($editor->getState())->toContain('data-checked="true"', 'Send quote');
});

it('offers the checklist in the task description slash menu', function (): void {
    $page = livewire(ManageTasks::class)
        ->loadTable()
        ->mountAction('create')
        ->instance();

    $editor = collect($page->getSchema($page->getMountedActionSchemaName())->getFlatComponents(withHidden: true))
        ->first(fn (Component $component): bool => $component instanceof RichEditor);

    $menu = json_decode(base64_decode(SlashMenuPlugin::attributes($editor)['data-slash-menu']), associative: true);
    $item = collect($menu['items'])->firstWhere('id', 'taskList');

    expect($item)->not->toBeNull()
        ->and($item['shortcut'])->toBe('[ ]')
        ->and($item['group'])->toBe('Lists')
        ->and($menu['maxDocSize'])->toBe(200_000);
});

it('keeps the checklist and the document canvas out of a custom rich-text field on a task', function (): void {
    CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'task',
        'code' => 'agenda',
        'name' => 'Agenda',
        'type' => 'rich-editor',
        'active' => true,
        'system_defined' => false,
    ]);

    $page = livewire(ManageTasks::class)
        ->loadTable()
        ->mountAction('create')
        ->instance();

    $agenda = collect($page->getSchema($page->getMountedActionSchemaName())->getFlatComponents(withHidden: true))
        ->first(fn (Component $component): bool => $component instanceof RichEditor && str_ends_with($component->getStatePath(), 'agenda'));

    $menu = json_decode(base64_decode(SlashMenuPlugin::attributes($agenda)['data-slash-menu']), associative: true);

    expect(collect($menu['items'])->pluck('id')->all())->not->toContain('taskList')
        ->and(collect($agenda->getPlugins())->contains(fn (object $plugin): bool => $plugin instanceof ChecklistPlugin))->toBeFalse()
        ->and($agenda->getExtraAttributes()['class'] ?? '')->not->toContain('fi-fo-rich-editor-seamless');
});

it('groups tasks by a select custom attribute and titles each group with its option label', function (string $code): void {
    $field = CustomAttribute::query()->where('code', $code)->firstOrFail();
    $option = $field->options()->firstOrFail();
    $task = Task::factory()->for($this->workspace, 'workspace')->create();
    $task->saveCustomAttributeValue($field, $option->getKey());

    livewire(ManageTasks::class)
        ->loadTable()
        ->set('tableGrouping', "{$code}_group")
        ->assertOk()
        ->assertSee($option->name);
})->with(['status', 'priority']);

it('labels the task title and date columns, filter fields and form in the user language', function (string $locale, array $expected): void {
    $this->user->forceFill(['locale' => $locale])->save();
    Locales::apply($locale);

    $page = livewire(ManageTasks::class)->loadTable();
    $columns = collect($page->instance()->getTable()->getColumns())
        ->map(fn (Column $column): string => trim(strip_tags((string) $column->getLabel())))
        ->all();
    $filterFields = collect($page->instance()->getFilterBarData()['fields'])->pluck('label', 'key');

    $page->mountAction('create');
    $title = collect($page->instance()->getSchema($page->instance()->getMountedActionSchemaName())->getFlatComponents(withHidden: true))
        ->first(fn (Component $component): bool => $component instanceof TextInput && $component->getName() === 'title');

    expect($columns)->toContain(...array_values($expected))
        ->and($filterFields['title'])->toBe($expected['title'])
        ->and($filterFields['created_at'])->toBe($expected['created_at'])
        ->and($filterFields['updated_at'])->toBe($expected['updated_at'])
        ->and($title->getLabel())->toBe($expected['title']);
})->with([
    'de' => ['de', ['title' => 'Titel', 'created_at' => 'Erstellt am', 'updated_at' => 'Aktualisiert am', 'deleted_at' => 'Gelöscht am']],
    'es' => ['es', ['title' => 'Título', 'created_at' => 'Creada el', 'updated_at' => 'Actualizada el', 'deleted_at' => 'Eliminada el']],
    'fr' => ['fr', ['title' => 'Titre', 'created_at' => 'Créé le', 'updated_at' => 'Mis à jour le', 'deleted_at' => 'Supprimé le']],
]);

it('reopens a finished task into the first open status and refuses a status of another attribute', function (): void {
    $task = Task::factory()->recycle([$this->user, $this->workspace])->create();
    $status = CustomAttribute::query()->with('options')->forEntity(Task::class)->where('code', 'status')->sole();
    $foreign = CustomAttribute::query()->with('options')->forEntity(Task::class)->where('code', 'priority')->sole()->options->first();
    $current = fn (): string => (string) $task->fresh(['customAttributeValues.customAttribute'])->getCustomAttributeValue($status);

    $page = livewire(ManageTasks::class)->loadTable()
        ->call('completeTask', (string) $task->getKey())
        ->call('reopenTask', (string) $task->getKey(), (string) $foreign->getKey());
    expect($current())->toBe($status->terminalOptionIds()[0]);

    $page->call('reopenTask', (string) $task->getKey());
    expect($current())->toBe((string) $status->options->first()->getKey());
});

it('completes a task from its row only for a member who may edit it', function (WorkspaceRole $role, bool $completes): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => $role->value]);
    $member->switchWorkspace($this->workspace);
    $task = Task::factory()->recycle([$this->user, $this->workspace])->create();
    $status = CustomAttribute::query()->forEntity(Task::class)->where('code', 'status')->sole();

    $this->actingAs($member->refresh());
    $page = livewire(ManageTasks::class)->loadTable()->call('completeTask', (string) $task->getKey());

    $completes ? $page->assertOk() : $page->assertForbidden();
    expect(in_array((string) $task->fresh()->getCustomAttributeValue($status), $status->terminalOptionIds(), true))->toBe($completes);
})->with([
    'member' => [WorkspaceRole::Member, true],
    'viewer' => [WorkspaceRole::Viewer, false],
]);
