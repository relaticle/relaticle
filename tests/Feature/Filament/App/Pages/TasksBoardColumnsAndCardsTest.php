<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Actions\CustomAttributes\DeleteCustomAttribute;
use App\Actions\Views\PlaceBoardCard;
use App\Actions\Views\ReorderBoardStages;
use App\Actions\Views\SetBoardColumnCollapsed;
use App\Actions\Views\SetBoardColumnField;
use App\Actions\Views\SetBoardColumnVisibility;
use App\Actions\Views\SetCardAttributes;
use App\Data\BoardStateData;
use App\Enums\BoardCardSize;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\TaskField;
use App\Enums\OptionColor;
use App\Enums\WorkspaceRole;
use App\Filament\Resources\TaskResource\Pages\TasksBoard;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\Export;
use App\Models\TablePreference;
use App\Models\Task;
use App\Models\User;
use App\Queries\Views\BoardCardAttributesQuery;
use App\Queries\Views\BoardColumnFieldsQuery;
use App\Support\ChecklistHtml;
use App\Support\CurrentWorkspace;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Web\Attributes\Controllers\AttributeController;
use App\Web\Boards\Controllers\BoardCardController;
use App\Web\Boards\Controllers\BoardColumnOrderController;
use App\Web\Boards\Controllers\BoardPageController;
use App\Web\Boards\Controllers\BoardViewController;
use App\Web\Records\Controllers\RecordFormController;
use App\Web\Records\Controllers\RecordTableViewController;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Flowforge\Services\DecimalPosition;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(
    SetCardAttributes::class,
    PlaceBoardCard::class,
    AttributeController::class,
    BoardCardAttributesQuery::class,
    BoardPageController::class,
    ReorderBoardStages::class,
    SetBoardColumnField::class,
    SetBoardColumnCollapsed::class,
    SetBoardColumnVisibility::class,
    BoardColumnFieldsQuery::class,
    RecordFormController::class,
    ChecklistHtml::class,
    BoardCardController::class,
    BoardViewController::class,
    BoardColumnOrderController::class,
    RecordTableViewController::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);

    $this->workspace = $this->user->currentWorkspace;

    $this->statusField = CustomAttribute::query()
        ->forEntity(Task::class)
        ->where('code', TaskField::STATUS)
        ->first();
});

/** @param  list<string>  $options */
function taskSelectField(object $test, string $name, array $options, string $type = 'select'): CustomAttribute
{
    return resolve(CreateCustomAttribute::class)->execute($test->user, ['name' => $name, 'type' => $type, 'entity_type' => 'task', 'options' => array_map(fn (string $option): array => ['name' => $option], $options)]);
}

/**
 * @return list<string>
 */
function taskBoardColumnOrder(Testable $component): array
{
    return $component->instance()->getBoard()->getColumnIdentifiers();
}

function taskPriority(): CustomAttribute
{
    return CustomAttribute::query()->forEntity(Task::class)->where('code', TaskField::PRIORITY)->firstOrFail();
}

function taskValueOf(Task $task, CustomAttribute $field): mixed
{
    return $task->customAttributeValues()->where('custom_attribute_id', $field->getKey())->value($field->getValueColumn());
}

it('makes a column per priority in the same request the attribute is picked', function (): void {
    $priority = taskPriority();
    $high = $priority->options->firstWhere('name', 'High');
    $task = taskInStatus($this, 'Ship it', 'To do');
    $task->saveCustomAttributeValue($priority, $high->getKey());

    $component = livewire(TasksBoard::class)->call('setBoardColumnField', TaskField::PRIORITY->value);

    expect(taskBoardColumnOrder($component))->toBe(statusIds($priority))
        ->and($component->instance()->getBoard()->getBoardRecords((string) $high->getKey())->pluck('id')->all())->toBe([$task->id]);
});

it('writes the priority when a card moves between priority columns', function (): void {
    $priority = taskPriority();
    $task = taskInStatus($this, 'Ship it', 'To do');
    $low = $priority->options->firstWhere('name', 'Low');

    livewire(TasksBoard::class)
        ->call('setBoardColumnField', TaskField::PRIORITY->value)
        ->call('moveCard', (string) $task->id, (string) $low->getKey());

    expect(taskValueOf($task, $priority))->toBe($low->getKey())
        ->and(taskValueOf($task, $this->statusField))->toBe($this->statusField->options->firstWhere('name', 'To do')->getKey());
});

it('creates a card in a priority column with that priority and hides priority in its form', function (): void {
    $priority = taskPriority();
    $low = $priority->options->firstWhere('name', 'Low');

    livewire(TasksBoard::class)
        ->call('setBoardColumnField', TaskField::PRIORITY->value)
        ->call('mountAction', 'addCard', ['column' => (string) $low->getKey()])
        ->assertSchemaComponentDoesNotExist('custom_attributes.priority', 'mountedActionSchema0')
        ->assertSchemaComponentExists('custom_attributes.status', 'mountedActionSchema0')
        ->set('mountedActions.0.data.title', 'Low task')
        ->call('callMountedAction');

    expect(taskValueOf(Task::query()->where('title', 'Low task')->firstOrFail(), $priority))->toBe($low->getKey());
});

it('ignores an attribute that cannot make columns', function (string $case): void {
    $other = User::factory()->withWorkspace()->create();
    $otherField = taskSelectField((object) ['user' => $other], 'Tier', ['Gold']);
    $inactive = taskSelectField($this, 'Dormant', ['A']);
    $inactive->forceFill(['active' => false])->save();
    $encrypted = taskSelectField($this, 'Secret', ['A']);
    $encrypted->settings->encrypted = true;
    $encrypted->save();
    $empty = taskSelectField($this, 'Hollow', ['A']);
    $empty->options()->delete();
    $text = CustomAttribute::query()->forEntity(Task::class)->where('code', TaskField::DESCRIPTION)->firstOrFail();

    $code = match ($case) {
        'another entity' => 'stage',
        'another workspace' => $otherField->code,
        'inactive' => $inactive->code,
        'encrypted' => $encrypted->code,
        'no options' => $empty->code,
        'a text attribute' => $text->code,
        'not a string' => ['x'],
    };

    $component = livewire(TasksBoard::class)->call('setBoardColumnField', $code);

    expect(taskBoardColumnOrder($component))->toBe(statusIds($this->statusField))
        ->and(TablePreference::query()->first()?->board_state->columnField)->toBeNull();
})->with(['another entity', 'another workspace', 'inactive', 'encrypted', 'no options', 'a text attribute', 'not a string']);

it('refuses an attribute that cannot make columns in the action', function (): void {
    $other = User::factory()->withWorkspace()->create();
    $otherField = taskSelectField((object) ['user' => $other], 'Tier', ['Gold']);

    expect(fn () => resolve(SetBoardColumnField::class)->execute($this->user, $this->workspace, CrmEntity::Task, $otherField->code))
        ->toThrow(fn (HttpException $exception): bool => $exception->getStatusCode() === 403);
    expect(TablePreference::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('falls back to the status columns when the stored attribute is gone', function (): void {
    $tier = taskSelectField($this, 'Tier', ['Gold', 'Silver']);
    rememberedTaskBoard($this, new BoardStateData(columnField: $tier->code));
    resolve(DeleteCustomAttribute::class)->execute($this->user, $tier);

    $component = freshTasksBoard();

    expect(taskBoardColumnOrder($component))->toBe(statusIds($this->statusField))
        ->and(TablePreference::query()->sole()->board_state->columnField)->toBe($tier->code);
});

it('stores null when the default attribute is picked', function (): void {
    livewire(TasksBoard::class)
        ->call('setBoardColumnField', TaskField::PRIORITY->value)
        ->call('setBoardColumnField', TaskField::STATUS->value);

    expect(TablePreference::query()->sole()->board_state->columnField)->toBeNull();
});

it('keeps the status order while priority columns are reordered and the reverse', function (): void {
    $priorityIds = statusIds(taskPriority());
    $statusIds = statusIds($this->statusField);

    livewire(TasksBoard::class)
        ->call('reorderBoardStages', array_reverse($statusIds))
        ->call('setBoardColumnField', TaskField::PRIORITY->value)
        ->call('reorderBoardStages', array_reverse($priorityIds));

    $stored = TablePreference::query()->sole()->board_state;

    expect($stored->orderStages($statusIds))->toBe(array_reverse($statusIds))
        ->and($stored->orderStages($priorityIds))->toBe(array_reverse($priorityIds));

    livewire(TasksBoard::class)
        ->call('setBoardColumnField', TaskField::STATUS->value)
        ->call('reorderBoardStages', $statusIds);

    $stored = TablePreference::query()->sole()->board_state;

    expect($stored->orderStages($statusIds))->toBe($statusIds)
        ->and($stored->orderStages($priorityIds))->toBe(array_reverse($priorityIds));
});

it('lists the attributes that can make columns with the current one checked', function (): void {
    $checked = function (Testable $component, string $code): bool {
        preg_match('/<button[^>]*data-board-column-field="'.$code.'"[^>]*>/', $component->html(), $row);

        return str_contains($row[0] ?? '', 'role="radio"') && str_contains($row[0], 'aria-checked="true"');
    };

    $component = livewire(TasksBoard::class)
        ->assertSeeHtml('data-board-column-field="status"')
        ->assertSeeHtml('data-board-column-field="priority"');

    expect($checked($component, 'status'))->toBeTrue()
        ->and($checked($component, 'priority'))->toBeFalse();

    $component->call('setBoardColumnField', TaskField::PRIORITY->value);

    expect($checked($component, 'priority'))->toBeTrue()
        ->and($checked($component, 'status'))->toBeFalse();
});

it('moves a card between two cards that share a position after regrouping', function (): void {
    $priority = taskPriority();
    $high = $priority->options->firstWhere('name', 'High');
    $first = taskInStatus($this, 'First', 'To do');
    $second = taskInStatus($this, 'Second', 'Done');
    $third = taskInStatus($this, 'Third', 'In progress');

    foreach ([$first, $second, $third] as $task) {
        $task->saveCustomAttributeValue($priority, $high->getKey());
    }

    Task::query()->whereKey([$first->id, $second->id])->update(['order_column' => 1000]);
    $third->forceFill(['order_column' => 3000])->saveQuietly();

    $moved = livewire(TasksBoard::class)
        ->call('setBoardColumnField', TaskField::PRIORITY->value)
        ->instance()
        ->moveCard((string) $third->id, (string) $high->getKey(), (string) $first->id, (string) $second->id);

    expect($moved)->toBeTrue()
        ->and(taskValueOf($third, $priority))->toBe($high->getKey())
        ->and(Task::query()->whereKey([$first->id, $second->id, $third->id])->pluck('order_column')->unique())->toHaveCount(3);
});

it('refuses a field code or ids that do not belong together when stages are reordered', function (string $case): void {
    $other = User::factory()->withWorkspace()->create();
    $otherTier = taskSelectField((object) ['user' => $other], 'Tier', ['Gold']);
    $priorityIds = statusIds(taskPriority());
    $statusIds = statusIds($this->statusField);

    [$ids, $code] = match ($case) {
        'a field of another workspace' => [statusIds($otherTier), $otherTier->code],
        'a field of another entity' => [$statusIds, 'stage'],
        'ids of another field' => [$statusIds, TaskField::PRIORITY->value],
    };

    expect(fn () => resolve(ReorderBoardStages::class)->execute($this->user, $this->workspace, CrmEntity::Task, $ids, null, $code))
        ->toThrow(fn (HttpException $exception): bool => $exception->getStatusCode() === 403)
        ->and(TablePreference::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and($priorityIds)->not->toBe($statusIds);
})->with(['a field of another workspace', 'a field of another entity', 'ids of another field']);

it('lists the board column fields with their options whatever custom attribute tenant is bound', function (?string $tenant): void {
    $other = User::factory()->withWorkspace()->create();
    TenantContextService::setTenantId($tenant === 'other' ? $other->currentWorkspace->getKey() : null);
    resolve(CurrentWorkspace::class)->forget();

    $fields = resolve(BoardColumnFieldsQuery::class)->get($this->user, $this->workspace, CrmEntity::Task);

    expect($fields->keys()->all())->toBe(['status', 'priority'])
        ->and($fields->get('status')->options)->toHaveCount(count(statusIds($this->statusField)));
})->with(['no tenant' => null, 'another workspace' => 'other']);

it('keeps a hidden column in its slot when the visible columns are dragged', function (): void {
    $ids = statusIds($this->statusField);
    $component = livewire(TasksBoard::class)->call('setBoardColumnVisible', $ids[1], false);

    $component->call('reorderBoardStages', [$ids[2], $ids[0]]);

    expect(TablePreference::query()->sole()->board_state->stageOrder)->toBe([$ids[2], $ids[1], $ids[0]])
        ->and(taskBoardColumnOrder($component))->toBe([$ids[2], $ids[0]]);
});

it('draws, counts and offers no hidden column', function (): void {
    $todo = (string) $this->statusField->options->firstWhere('name', 'To do')->getKey();
    taskInStatus($this, 'Hidden task', 'To do');

    $component = livewire(TasksBoard::class)->call('setBoardColumnVisible', $todo, false);

    expect(taskBoardColumnOrder($component))->not->toContain($todo)
        ->and($component->instance()->getBoard()->getBatchedBoardRecordCounts())->not->toHaveKey($todo);

    $other = taskInStatus($this, 'Other task', 'In progress');

    $component->call('mountAction', 'moveTo', [], ['recordKey' => (string) $other->id])
        ->assertMountedActionModalSee(['In progress', 'Done'])
        ->assertMountedActionModalDontSee('To do');
});

it('refuses a card created or moved into a hidden column', function (): void {
    $todo = (string) $this->statusField->options->firstWhere('name', 'To do')->getKey();
    $card = taskInStatus($this, 'Moving task', 'In progress');

    $component = livewire(TasksBoard::class)->call('setBoardColumnVisible', $todo, false);

    $component->call('mountAction', 'addCard', ['column' => $todo])
        ->set('mountedActions.0.data.title', 'Hidden column task')
        ->call('callMountedAction');

    $component->call('moveCard', (string) $card->id, $todo)->assertReturned(false);

    expect(Task::query()->where('title', 'Hidden column task')->exists())->toBeFalse()
        ->and(taskValueOf($card->fresh(), $this->statusField))->toBe($this->statusField->options->firstWhere('name', 'In progress')->getKey());
});

/**
 * @return list<int|string>
 */
function noStatusCardIds(Testable $component): array
{
    return $component->instance()->getBoard()->getBoardRecords(BoardStateData::NO_VALUE_COLUMN)->pluck('id')->all();
}

it('shows a no status column first, holding exactly the tasks with no status, once it is switched on', function (): void {
    taskInStatus($this, 'Write brief', 'To do');
    $bare = Task::factory()->recycle([$this->user, $this->workspace])->create(['title' => 'Bare task']);
    $cleared = taskInStatus($this, 'Cleared task', 'To do');
    $cleared->saveCustomAttributeValue($this->statusField, null);

    $off = livewire(TasksBoard::class);
    expect(taskBoardColumnOrder($off))->not->toContain(BoardStateData::NO_VALUE_COLUMN);

    $on = $off->call('setBoardColumnVisible', BoardStateData::NO_VALUE_COLUMN, true);

    expect(taskBoardColumnOrder($on)[0])->toBe(BoardStateData::NO_VALUE_COLUMN)
        ->and(noStatusCardIds($on))->toEqualCanonicalizing([$bare->id, $cleared->id])
        ->and($on->instance()->getBoard()->getBatchedBoardRecordCounts()[BoardStateData::NO_VALUE_COLUMN])->toBe(2)
        ->and(TablePreference::query()->sole()->board_state->noValueColumns)->toBe(['status']);
    $on->assertSee('No Status');
});

it('clears the status when a task moves into the no status column and sets it when it moves out', function (): void {
    $task = taskInStatus($this, 'Write brief', 'To do');
    $inProgress = (string) $this->statusField->options->firstWhere('name', 'In progress')->getKey();

    $component = livewire(TasksBoard::class)->call('setBoardColumnVisible', BoardStateData::NO_VALUE_COLUMN, true);

    $component->call('moveCard', (string) $task->id, BoardStateData::NO_VALUE_COLUMN)->assertReturned(true);
    expect($task->customAttributeValues()->where('custom_attribute_id', $this->statusField->getKey())->exists())->toBeTrue()
        ->and(taskValueOf($task, $this->statusField))->toBeNull();

    $component->call('moveCard', (string) $task->id, $inProgress)->assertReturned(true);
    expect(taskValueOf($task, $this->statusField))->toBe($inProgress);
});

it('moves a task into the no status column and to another assignee lane in one drop', function (): void {
    $this->withoutDefer();

    [$leaving, $joining] = User::factory()->count(2)->create()->all();
    $this->workspace->users()->attach([$leaving->id, $joining->id], ['role' => 'member']);
    $task = taskInStatus($this, 'Write brief', 'To do');
    $task->assignees()->attach($leaving);
    Task::factory()->recycle([$this->user, $this->workspace])->create()->assignees()->attach($joining);

    livewire(TasksBoard::class, ['groupBy' => 'assignee'])
        ->call('setBoardColumnVisible', BoardStateData::NO_VALUE_COLUMN, true)
        ->call('moveCard', (string) $task->id, BoardStateData::NO_VALUE_COLUMN, null, null, (string) $leaving->id, (string) $joining->id)
        ->assertReturned(true);

    expect(taskValueOf($task, $this->statusField))->toBeNull()
        ->and($task->assignees()->pluck('users.id')->all())->toBe([$joining->id]);
});

it('creates a task with no status from the no status column', function (): void {
    $component = livewire(TasksBoard::class)
        ->call('setBoardColumnVisible', BoardStateData::NO_VALUE_COLUMN, true)
        ->call('mountAction', 'addCard', ['column' => BoardStateData::NO_VALUE_COLUMN])
        ->set('mountedActions.0.data.title', 'Bare task')
        ->call('callMountedAction');

    $created = Task::query()->where('title', 'Bare task')->firstOrFail();

    expect(taskValueOf($created, $this->statusField))->toBeNull()
        ->and((float) $created->order_column)->toBe((float) DecimalPosition::forEmptyColumn())
        ->and(noStatusCardIds($component))->toContain($created->id);
});

it('puts a task created in the no status column above the ones already there', function (): void {
    Task::factory()->recycle([$this->user, $this->workspace])->create(['title' => 'Bare task'])->forceFill(['order_column' => 5000])->saveQuietly();

    livewire(TasksBoard::class)
        ->call('setBoardColumnVisible', BoardStateData::NO_VALUE_COLUMN, true)
        ->call('mountAction', 'addCard', ['column' => BoardStateData::NO_VALUE_COLUMN])
        ->set('mountedActions.0.data.title', 'Fresh task')
        ->call('callMountedAction');

    expect((float) Task::query()->where('title', 'Fresh task')->firstOrFail()->order_column)->toBe((float) DecimalPosition::before('5000'));
});

it('offers the list\'s import, export and new task actions in the board header', function (): void {
    livewire(TasksBoard::class)
        ->assertActionVisible('create')
        ->assertActionVisible('export')
        ->assertActionVisible('import');
});

it('shows a viewer none of the header actions', function (): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer);

    livewire(TasksBoard::class)
        ->assertActionHidden('create')
        ->assertActionHidden('export')
        ->assertActionHidden('import');
});

function headerCreateTask(string $title, array $data = []): void
{
    livewire(TasksBoard::class)
        ->mountAction('create')
        ->setActionData(['title' => $title, ...$data])
        ->callMountedAction()
        ->assertHasNoActionErrors();
}

function headerTaskPosition(string $title): ?float
{
    $position = Task::query()->where('title', $title)->firstOrFail()->order_column;

    return $position === null ? null : (float) $position;
}

it('creates a task from the header into the first visible status', function (): void {
    $ids = statusIds($this->statusField);

    livewire(TasksBoard::class)
        ->call('setBoardColumnVisible', $ids[0], false)
        ->call('setBoardColumnVisible', BoardStateData::NO_VALUE_COLUMN, true)
        ->mountAction('create')
        ->assertSchemaStateSet(['custom_attributes.'.TaskField::STATUS->value => $ids[1]])
        ->setActionData(['title' => 'Header task'])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $cards = livewire(TasksBoard::class)->instance()->getBoard()->getBoardRecords($ids[1]);

    expect($cards->pluck('title')->all())->toContain('Header task');
});

it('puts a task created from the header below the last card of its column', function (): void {
    taskInStatus($this, 'Write brief', 'To do')->forceFill(['order_column' => 3000])->saveQuietly();

    headerCreateTask('Header task');

    expect(headerTaskPosition('Header task'))->toBe((float) DecimalPosition::after('3000'));
});

it('gives the first task created from the header into an empty column the empty column position', function (): void {
    headerCreateTask('Header task');

    expect(headerTaskPosition('Header task'))->toBe((float) DecimalPosition::forEmptyColumn());
});

it('sorts a second task created from the header after the first', function (): void {
    headerCreateTask('First header task');
    headerCreateTask('Second header task');

    expect(headerTaskPosition('Second header task'))->toBeGreaterThan(headerTaskPosition('First header task'));
});

it('positions a task created from the header in the status the form was changed to', function (): void {
    taskInStatus($this, 'Write brief', 'To do')->forceFill(['order_column' => 3000])->saveQuietly();
    taskInStatus($this, 'Ship it', 'In progress')->forceFill(['order_column' => 9000])->saveQuietly();
    $inProgress = (string) $this->statusField->options->firstWhere('name', 'In progress')->getKey();

    headerCreateTask('Header task', ['custom_attributes' => [TaskField::STATUS->value => $inProgress]]);

    expect(headerTaskPosition('Header task'))->toBe((float) DecimalPosition::after('9000'));
});

it('positions a task created from the header with no status in the no status column', function (): void {
    Task::factory()->recycle([$this->user, $this->workspace])->create(['title' => 'Bare task'])->forceFill(['order_column' => 5000])->saveQuietly();

    livewire(TasksBoard::class)
        ->call('setBoardColumnVisible', BoardStateData::NO_VALUE_COLUMN, true)
        ->mountAction('create')
        ->setActionData(['title' => 'Header task', 'custom_attributes' => [TaskField::STATUS->value => null]])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect(headerTaskPosition('Header task'))->toBe((float) DecimalPosition::after('5000'));
});

it('creates no task when a viewer calls the header create action directly', function (): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer);

    livewire(TasksBoard::class)
        ->call('mountAction', 'create')
        ->set('mountedActions.0.data.title', 'Viewer task')
        ->call('callMountedAction');

    expect(Task::query()->where('title', 'Viewer task')->exists())->toBeFalse();
});

it('exports the tasks the bar\'s filters match from the board, hidden statuses and no status included', function (bool $noValueColumn): void {
    taskInStatus($this, 'Acme hidden status', 'To do');
    taskInStatus($this, 'Acme shown status', 'In progress');
    Task::factory()->recycle([$this->user, $this->workspace])->create(['title' => 'Acme no status']);
    taskInStatus($this, 'Globex brief', 'In progress');
    $todo = (string) $this->statusField->options->firstWhere('name', 'To do')->getKey();

    Auth::guard('web')->login($this->user);

    $component = livewire(TasksBoard::class)->call('setBoardColumnVisible', $todo, false);

    if ($noValueColumn) {
        $component->call('setBoardColumnVisible', BoardStateData::NO_VALUE_COLUMN, true);
    }

    $component
        ->call('setFilterRules', [['field' => 'title', 'condition' => 'contains', 'value' => 'Acme']])
        ->callAction('export');

    expect(Export::query()->sole()->total_rows)->toBe(3)
        ->and(Export::query()->sole()->processed_rows)->toBe(3);
})->with([
    'no status column off' => [false],
    'no status column on' => [true],
]);

function taskWithEveryRelation(object $test): Task
{
    $task = tasksBoardCardWithDescription($test, tasksBoardChecklistHtml());
    $task->update(['creator_id' => $test->user->getKey()]);
    $task->assignees()->attach(User::factory()->create());

    return $task;
}

function countTaskBoardQueries(): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    freshTasksBoard()->assertOk();
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    return $queries;
}

it('reads every attribute a card can show without a query per card', function (): void {
    $keys = resolve(BoardCardAttributesQuery::class)->get($this->user, $this->workspace, CrmEntity::Task);
    rememberedTaskCard($this, $keys);

    taskWithEveryRelation($this);
    countTaskBoardQueries();
    $withOneCard = count(countTaskBoardQueries());

    foreach (range(1, 4) as $ignored) {
        taskWithEveryRelation($this);
    }

    expect(countTaskBoardQueries())->toHaveCount($withOneCard);
});

it('loads no card relations for a compact card', function (): void {
    $keys = resolve(BoardCardAttributesQuery::class)->get($this->user, $this->workspace, CrmEntity::Task);
    $preference = TablePreference::factory()->create([
        'user_id' => $this->user->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'entity' => CrmEntity::Task,
        'board_state' => new BoardStateData(cardAttributes: $keys),
    ]);
    taskWithEveryRelation($this);

    $full = implode("\n", countTaskBoardQueries());
    $preference->update(['board_state' => new BoardStateData(cardAttributes: $keys, cardSize: BoardCardSize::Compact)]);
    $compact = implode("\n", countTaskBoardQueries());

    expect($full)->toContain('"task_user"')
        ->and($compact)->not->toContain('"task_user"');
});

it('draws a task card as before when nothing is chosen', function (): void {
    $priority = taskPriority();
    $task = tasksBoardCardWithDescription($this, '<p>Plan the visit</p>'.tasksBoardChecklistHtml());
    $task->saveCustomAttributeValue($priority, $priority->options->firstWhere('name', 'High')->getKey());
    $task->saveCustomAttributeValue(WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'task', 'due_date'), Date::parse('2031-03-04', 'UTC'));
    $task->assignees()->attach($this->user);

    livewire(TasksBoard::class)
        ->assertSeeInOrder(['Plan the visit', '1/2', 'High', 'Mar 4, 2031', $this->user->profile_photo_url]);
});

it('combines matching history dates inline without swallowing the deadline or labelled rows', function (): void {
    $this->travelTo('2026-12-12 12:00:00');
    $task = taskInStatus($this, 'Follow up', 'To do');
    $task->saveCustomAttributeValue(WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'task', 'due_date'), now()->subHour());
    $task->forceFill(['created_at' => now()->subHours(2), 'updated_at' => now()])->save();
    rememberedTaskCard($this, ['updated_at', 'custom_attributes.due_date', 'created_at']);

    livewire(TasksBoard::class)
        ->assertSeeInOrder(['Created and updated Dec 12', 'Overdue Dec 12'])
        ->assertDontSee('Created Dec 12')
        ->call('setCardLabels', true)
        ->assertDontSee('Created and updated Dec 12')
        ->assertSeeInOrder(['Dec 12', 'Overdue Dec 12', 'Dec 12']);

    $this->travel(1)->day();
    $task->touch();
    livewire(TasksBoard::class)->call('setCardLabels', false)
        ->assertSeeInOrder(['Updated Dec 13', 'Overdue Dec 12', 'Created Dec 12']);
});

it('draws a compact task card with its title only', function (): void {
    $priority = taskPriority();
    $task = tasksBoardCardWithDescription($this, '<p>Plan the visit</p>'.tasksBoardChecklistHtml());
    $task->saveCustomAttributeValue($priority, $priority->options->firstWhere('name', 'High')->getKey());
    $task->saveCustomAttributeValue(WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'task', 'due_date'), Date::parse('2031-03-04', 'UTC'));

    livewire(TasksBoard::class)
        ->assertSee('Mar 4, 2031')
        ->call('setBoardCardSize', 'compact')
        ->assertSee($task->title)
        ->assertDontSee('Mar 4, 2031')
        ->assertDontSee('1/2');
});

it('marks the task board collapsed and compact once both toggles are set', function (): void {
    $component = livewire(TasksBoard::class)
        ->call('setBoardColumnsCollapsed', true)
        ->call('setBoardCardSize', 'compact')
        ->assertSeeHtml('data-board-columns="collapsed"')
        ->assertSeeHtml('data-board-card-size="compact"');

    expect($component->html())
        ->toMatch('/data-board-columns-option="collapsed"[^>]*aria-pressed="true"|aria-pressed="true"[^>]*data-board-columns-option="collapsed"/');

    $state = TablePreference::query()->sole()->board_state;

    expect($state->columnsCollapsed)->toBeTrue()
        ->and($state->cardSize)->toBe(BoardCardSize::Compact);
});

it('draws the chosen task attributes in their order', function (): void {
    $task = tasksBoardCardWithDescription($this, '<p>Plan the visit</p>'.tasksBoardChecklistHtml());
    $task->assignees()->attach($this->user);

    rememberedTaskCard($this, ['assignees', 'checklist']);
    $component = livewire(TasksBoard::class);

    expect($component->html())->toMatch('/'.preg_quote($this->user->profile_photo_url, '/').'.*data-checklist-progress/s')
        ->not->toContain('Plan the visit');
});

it('draws an empty task attribute with its label when empty attributes are kept', function (): void {
    tasksBoardCardWithDescription($this, '<p>Plain</p>');
    $component = livewire(TasksBoard::class)->call('setHideEmptyAttributes', false);

    expect($component->html())->toMatch('/fi-sc-text[^>]*>\s*Checklist\s*<.*fi-sc-text[^>]*>\s*Empty\s*</s');
});

it('refuses a key the task card cannot show', function (string $key): void {
    expect(fn () => resolve(SetCardAttributes::class)->execute($this->user, $this->workspace, CrmEntity::Task, [$key]))
        ->toThrow(fn (HttpException $exception): bool => $exception->getStatusCode() === 422);

    expect(TablePreference::query()->withoutGlobalScopes()->count())->toBe(0);
})->with(['company', 'contact', 'bogus', 'custom_attributes.description']);

it('offers no description or checklist while the description attribute is inactive', function (): void {
    CustomAttribute::query()->forEntity(Task::class)->where('code', TaskField::DESCRIPTION)->firstOrFail()->forceFill(['active' => false])->save();
    resolve(WorkspaceCustomAttributes::class)->forget($this->workspace->getKey());

    $keys = resolve(BoardCardAttributesQuery::class)->get($this->user, $this->workspace, CrmEntity::Task);

    expect($keys)->not->toContain('description', 'checklist')
        ->and($keys)->toContain('assignees', 'creator');
});

it('draws neither the description nor the checklist of a stored card once the description attribute is inactive', function (): void {
    tasksBoardCardWithDescription($this, '<p>Plan the visit</p>'.tasksBoardChecklistHtml());
    $preference = TablePreference::factory()->create([
        'user_id' => $this->user->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'entity' => CrmEntity::Task,
        'board_state' => new BoardStateData(cardAttributes: ['description', 'checklist', 'creator'], hideEmpty: false),
    ]);
    $updatedAt = $preference->updated_at;

    freshTasksBoard()->assertSee('Plan the visit')->assertSeeHtml('data-checklist-progress');

    CustomAttribute::query()->forEntity(Task::class)->where('code', TaskField::DESCRIPTION)->firstOrFail()->forceFill(['active' => false])->save();
    resolve(WorkspaceCustomAttributes::class)->forget($this->workspace->getKey());

    $html = freshTasksBoard()->assertOk()->html();

    expect($html)->not->toContain('Plan the visit')
        ->not->toContain('data-checklist-progress')
        ->not->toMatch('/fi-sc-text[^>]*>\s*(Description|Checklist)\s*</')
        ->and($preference->refresh()->updated_at)->toEqual($updatedAt)
        ->and($preference->board_state->cardAttributes)->toBe(['description', 'checklist', 'creator']);
});

function rememberedTaskCard(object $test, array $keys): TablePreference
{
    return TablePreference::factory()->create([
        'user_id' => $test->user->getKey(),
        'workspace_id' => $test->workspace->getKey(),
        'entity' => CrmEntity::Task,
        'board_state' => new BoardStateData(cardAttributes: $keys),
    ]);
}

it('keeps shared assignees visible and skips a lone avatar in its own lane', function (): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => 'member']);
    $task = taskInStatus($this, 'Book demo', 'To do');
    $task->assignees()->attach($member);

    $board = livewire(TasksBoard::class);
    $avatars = fn (): array => (new Crawler($board->html()))->filter('.ff-card img')->extract(['src']);
    expect($avatars())->toContain($member->profile_photo_url);
    $board->call('setBoardGrouping', 'assignee')->assertSee('Book demo');
    expect($avatars())->toBeEmpty();
    $board->call('setBoardGrouping', null);
    expect($avatars())->toContain($member->profile_photo_url);

    $task->assignees()->attach($this->user);
    $board->call('setBoardGrouping', 'assignee');
    expect($avatars())->toContain($member->profile_photo_url, $this->user->profile_photo_url);
});

it('recommends status in priority columns and honors a manual removal until reset', function (): void {
    livewire(TasksBoard::class)
        ->call('setBoardColumnField', 'priority')
        ->assertSeeHtml('data-card-attribute="custom_attributes.status"')
        ->call('addCardAttribute', 'creator')
        ->assertSeeHtml('data-card-attribute="creator"')
        ->assertSeeHtml('data-card-attribute="custom_attributes.status"')
        ->call('removeCardAttribute', 'custom_attributes.status')
        ->assertDontSeeHtml('data-card-attribute="custom_attributes.status"')
        ->call('restoreCardAttributes')
        ->assertSeeHtml('data-card-attribute="custom_attributes.status"')
        ->assertDontSeeHtml('data-card-attribute="custom_attributes.priority"');
});

it('lists the task card attributes in order with the two switches', function (): void {
    livewire(TasksBoard::class)
        ->assertSeeHtmlInOrder([
            'data-board-show-labels',
            'data-board-hide-empty',
            'data-card-attribute="description"',
            'data-card-attribute="checklist"',
            'data-card-attribute="custom_attributes.priority"',
            'data-card-attribute="custom_attributes.due_date"',
            'data-card-attribute="assignees"',
            'data-board-add-attribute',
        ]);
});

it('offers every task attribute the card does not show in the add panel', function (): void {
    livewire(TasksBoard::class)
        ->assertSeeHtml('data-board-add-item="creator"')
        ->assertDontSeeHtml('data-board-add-item="assignees"')
        ->assertDontSeeHtml('data-board-add-item="custom_attributes.'.TaskField::STATUS->value.'"');
});

it('creates an attribute from the task board and puts it on the card', function (): void {
    livewire(TasksBoard::class)
        ->callAction('createTableAttribute', data: ['name' => 'Effort', 'type' => 'text'])
        ->assertHasNoActionErrors()
        ->assertNotified('Effort added to this view');

    expect(TablePreference::query()->sole()->board_state->cardAttributes)->toBe([...CrmEntity::Task->defaultCardAttributes(), 'custom_attributes.effort']);
});

it('offers a viewer the task card settings but no create row', function (): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer);

    livewire(TasksBoard::class)
        ->assertSeeHtml('data-board-add-attribute')
        ->assertDontSeeHtml('data-view-settings-create')
        ->assertDontSeeHtml('createTableAttribute')
        ->assertActionHidden('createTableAttribute');
});

it('keeps the priority on the card across a write while priority makes the columns', function (string $change): void {
    $priority = taskPriority();
    $task = tasksBoardCardWithDescription($this, '<p>Plan</p>');
    $task->saveCustomAttributeValue($priority, $priority->options->firstWhere('name', 'High')->getKey());
    $drawnBefore = substr_count(livewire(TasksBoard::class)->html(), 'High');

    $component = livewire(TasksBoard::class)->call('setBoardColumnField', TaskField::PRIORITY->value);

    match ($change) {
        'create' => $component->callAction('createTableAttribute', data: ['name' => 'Effort', 'type' => 'text']),
        'reorder' => $component->call('reorderCardAttributes', ['assignees', 'custom_attributes.due_date']),
        'remove' => $component->call('removeCardAttribute', 'assignees'),
    };

    $component->call('setBoardColumnField', TaskField::STATUS->value);

    expect(TablePreference::query()->sole()->board_state->cardAttributes)->toContain('custom_attributes.priority')
        ->and(substr_count($component->html(), 'High'))->toBe($drawnBefore);
})->with(['create', 'reorder', 'remove']);

it('says a text attribute was added and a rich text attribute was only created', function (): void {
    livewire(TasksBoard::class)
        ->callAction('createTableAttribute', data: ['name' => 'Effort', 'type' => 'text'])
        ->assertNotified('Effort added to this view')
        ->callAction('createTableAttribute', data: ['name' => 'Plan notes', 'type' => 'rich-editor'])
        ->assertNotified('Plan notes created. This type of attribute does not show on a card.');

    expect(TablePreference::query()->sole()->board_state->cardAttributes)->toContain('custom_attributes.effort')->not->toContain('custom_attributes.plan_notes');
});

it('collapses a task stage for the member and expands it again', function (): void {
    $ids = statusIds($this->statusField);
    $component = livewire(TasksBoard::class)->call('setBoardColumnCollapsed', $ids[1], true);

    expect(TablePreference::query()->sole()->board_state->collapsedColumns)->toBe([$ids[1]])
        ->and($component->instance()->getBoard()->getCollapsedColumns())->toBe([$ids[1]]);

    $component->call('toggleBoardColumnCollapse', $ids[1]);

    expect(TablePreference::query()->sole()->board_state->collapsedColumns)->toBe([])
        ->and($component->instance()->getBoard()->getCollapsedColumns())->toBe([]);
});

it('collapses the task no-value column', function (): void {
    $component = livewire(TasksBoard::class)
        ->call('setBoardColumnVisible', BoardStateData::NO_VALUE_COLUMN, true)
        ->call('setBoardColumnCollapsed', BoardStateData::NO_VALUE_COLUMN, true);

    expect($component->instance()->getBoard()->getCollapsedColumns())->toBe([BoardStateData::NO_VALUE_COLUMN]);
});

it('keeps another member\'s task board expanded', function (): void {
    livewire(TasksBoard::class)->call('setBoardColumnCollapsed', statusIds($this->statusField)[1], true);

    $colleague = User::factory()->create();
    $this->workspace->users()->attach($colleague, ['role' => WorkspaceRole::Member->value]);
    $colleague->switchWorkspace($this->workspace);
    $this->actingAs($colleague);

    expect(livewire(TasksBoard::class)->instance()->getBoard()->getCollapsedColumns())->toBe([]);
});

it('keeps a collapsed task stage across regrouping by another attribute', function (): void {
    $ids = statusIds($this->statusField);
    $component = livewire(TasksBoard::class)->call('setBoardColumnCollapsed', $ids[1], true);

    $component->call('setBoardColumnField', 'priority');
    expect($component->instance()->getBoard()->getCollapsedColumns())->toBe([]);

    $component->call('setBoardColumnField', $this->statusField->code);
    expect($component->instance()->getBoard()->getCollapsedColumns())->toBe([$ids[1]]);
});

it('stores collapsed task stages inside an open board view only', function (): void {
    $ids = statusIds($this->statusField);
    $plain = rememberedTaskBoard($this, new BoardStateData(sort: 'title:asc'));
    $view = taskBoardView($this);
    $plainHash = $plain->board_state->hash();

    $component = Livewire::withQueryParams(['view' => $view->getKey()])->test(TasksBoard::class)
        ->call('setBoardColumnCollapsed', $ids[0], true);

    expect($view->refresh()->boardState()->collapsedColumns)->toBe([$ids[0]])
        ->and($component->instance()->getBoard()->getCollapsedColumns())->toBe([$ids[0]])
        ->and($plain->refresh()->board_state->hash())->toBe($plainHash);
});

it('collapses every task column from the bar and keeps it after a reload', function (): void {
    livewire(TasksBoard::class)->call('setBoardColumnsCollapsed', true);

    expect(TablePreference::query()->sole()->board_state->columnsCollapsed)->toBeTrue()
        ->and(freshTasksBoard()->instance()->getBoard()->collapsesAllColumns())->toBeTrue();

    $component = freshTasksBoard()->call('setBoardColumnsCollapsed', false);

    expect($component->instance()->getBoard()->collapsesAllColumns())->toBeFalse();
});

it('renders a collapsed task stage that was then deleted or hidden without error', function (string $case): void {
    $ids = statusIds($this->statusField);
    livewire(TasksBoard::class)->call('setBoardColumnCollapsed', $ids[1], true);

    if ($case === 'deleted') {
        CustomAttributeOption::query()->withoutGlobalScopes()->whereKey($ids[1])->delete();
    } else {
        livewire(TasksBoard::class)->call('setBoardColumnVisible', $ids[1], false);
    }

    $component = freshTasksBoard()->assertOk();

    expect($component->instance()->getBoard()->getCollapsedColumns())->toBe([])
        ->and(taskBoardColumnOrder($component))->not->toContain($ids[1]);

    $component->call('setBoardColumnCollapsed', $ids[0], true)->assertOk();

    expect($component->instance()->getBoard()->getCollapsedColumns())->toBe([$ids[0]]);
})->with(['deleted', 'hidden']);

it('refuses a task collapse of an option of another attribute or workspace', function (string $case): void {
    $foreign = User::factory()->withWorkspace()->create();
    $priority = taskPriority();
    $foreignStatus = CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $foreign->currentWorkspace->getKey())->where('entity_type', 'task')->where('code', TaskField::STATUS)->firstOrFail();

    $optionId = match ($case) {
        'another attribute' => (string) $priority->options->first()->getKey(),
        'another workspace' => statusIds($foreignStatus)[0],
        'unknown' => 'not-an-option',
    };

    expect(fn () => resolve(SetBoardColumnCollapsed::class)->execute($this->user, $this->workspace, CrmEntity::Task, TaskField::STATUS->value, $optionId, true))
        ->toThrow(HttpException::class);

    expect(TablePreference::query()->withoutGlobalScopes()->count())->toBe(0);
})->with(['another attribute', 'another workspace', 'unknown']);

it('reads a stored task board state that still carries the retired column width', function (): void {
    $preference = rememberedTaskBoard($this, new BoardStateData);
    DB::table('table_preferences')->where('id', $preference->getKey())->update(['board_state' => json_encode(['column_width' => 'narrow', 'card_size' => 'compact'])]);

    $component = freshTasksBoard()->assertOk();

    expect($component->instance()->getBoard()->collapsesAllColumns())->toBeFalse();
});

it('keeps the task no-value collapse with the attribute it was set on', function (): void {
    $component = livewire(TasksBoard::class)
        ->call('setBoardColumnVisible', BoardStateData::NO_VALUE_COLUMN, true)
        ->call('setBoardColumnCollapsed', BoardStateData::NO_VALUE_COLUMN, true)
        ->call('setBoardColumnField', 'priority')
        ->call('setBoardColumnVisible', BoardStateData::NO_VALUE_COLUMN, true);

    expect($component->instance()->getBoard()->getCollapsedColumns())->toBe([]);

    $component->call('setBoardColumnField', $this->statusField->code);

    expect($component->instance()->getBoard()->getCollapsedColumns())->toBe([BoardStateData::NO_VALUE_COLUMN]);
});

it('renames a task status from its header menu and names the attribute status', function (): void {
    $id = statusIds($this->statusField)[1];

    $component = livewire(TasksBoard::class)
        ->call('renameBoardColumn', $id, 'Blocked')
        ->assertHasNoErrors();

    expect(CustomAttributeOption::query()->withoutGlobalScopes()->findOrFail($id)->name)->toBe('Blocked')
        ->and($component->html())->toContain('Collapse status')->toContain('Hide status')->not->toContain('Collapse stage');
});

it('renames the Done status without losing its completed category, and refuses a taken name', function (): void {
    $done = $this->statusField->options->firstWhere('name', 'Done');
    $todo = $this->statusField->options->firstWhere('name', 'To do');

    livewire(TasksBoard::class)
        ->call('renameBoardColumn', (string) $done->getKey(), 'Finished')
        ->assertHasNoErrors()
        ->call('renameBoardColumn', (string) $todo->getKey(), 'FINISHED')
        ->assertHasErrors(['boardStageMenu.'.$todo->getKey()]);

    $renamed = CustomAttributeOption::query()->withoutGlobalScopes()->findOrFail((string) $done->getKey());

    expect($renamed->name)->toBe('Finished')
        ->and($renamed->settings->category)->toBe(OptionCategory::Completed)
        ->and(CustomAttributeOption::query()->withoutGlobalScopes()->findOrFail((string) $todo->getKey())->name)->toBe('To do');
});

it('turns confetti on for the Done status and keeps it through a rename of another status', function (): void {
    $done = (string) $this->statusField->options->firstWhere('name', 'Done')->getKey();
    $todo = (string) $this->statusField->options->firstWhere('name', 'To do')->getKey();

    $component = livewire(TasksBoard::class)->call('setBoardColumnCelebrate', $done, true)->assertHasNoErrors();

    expect(CustomAttributeOption::query()->withoutGlobalScopes()->findOrFail($done)->settings->celebrate)->toBeTrue()
        ->and($component->html())->toContain('data-board-celebrate="'.e(json_encode([$done])).'"');

    $component->call('renameBoardColumn', $todo, 'Backlog');

    expect(CustomAttributeOption::query()->withoutGlobalScopes()->findOrFail($done)->settings->celebrate)->toBeTrue()
        ->and(CustomAttributeOption::query()->withoutGlobalScopes()->findOrFail($done)->name)->toBe('Done');

    $component->call('setBoardColumnCelebrate', $done, false);

    expect(CustomAttributeOption::query()->withoutGlobalScopes()->findOrFail($done)->settings->celebrate)->toBeFalse();
});

it('refuses a forged task status confetti toggle from a member and shows no row', function (): void {
    $id = statusIds($this->statusField)[1];
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $member->switchWorkspace($this->workspace);
    $this->actingAs($member);

    $component = livewire(TasksBoard::class);

    expect($component->html())->not->toContain('data-stage-confetti');

    $component->call('setBoardColumnCelebrate', $id, true)->assertForbidden();

    expect(CustomAttributeOption::query()->withoutGlobalScopes()->findOrFail($id)->settings->celebrate)->toBeNull();
});

it('sets a task status color from the palette', function (): void {
    $id = statusIds($this->statusField)[1];

    livewire(TasksBoard::class)->call('setBoardColumnColor', $id, OptionColor::Cyan->value)->assertHasNoErrors();

    expect(CustomAttributeOption::query()->withoutGlobalScopes()->findOrFail($id)->settings->color)->toBe(OptionColor::Cyan->value);
});

it('refuses a forged task status rename from a member and shows no edit block', function (): void {
    $id = statusIds($this->statusField)[1];
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $member->switchWorkspace($this->workspace);
    $this->actingAs($member);

    livewire(TasksBoard::class)->call('renameBoardColumn', $id, 'Forged')->assertForbidden();
    livewire(TasksBoard::class)->call('setBoardColumnColor', $id, OptionColor::Red->value)->assertForbidden();

    $html = livewire(TasksBoard::class)->html();

    expect($html)->not->toContain('data-stage-edit')->not->toContain('data-stage-swatch')->toContain('Collapse status');
});

it('collapses and hides a task status from the menu actions and refuses the last one', function (): void {
    $ids = statusIds($this->statusField);
    $component = livewire(TasksBoard::class)
        ->callAction(TestAction::make('collapseStage')->arguments(['column' => $ids[0]]))
        ->callAction(TestAction::make('hideStage')->arguments(['column' => $ids[1]]));

    expect($component->instance()->getBoard()->getCollapsedColumns())->toBe([$ids[0]])
        ->and(TablePreference::query()->sole()->board_state->hiddenColumns)->toBe([$ids[1]]);

    foreach (array_slice($ids, 2) as $id) {
        $component->call('setBoardColumnVisible', $id, false);
    }

    $component->callAction(TestAction::make('hideStage')->arguments(['column' => $ids[0]]))
        ->assertNotified(__('filament/pages/boards.stage_menu.last_visible', ['noun' => 'status']));
});

it('deletes a task status, clears its tasks and names the attribute status', function (): void {
    $ids = statusIds($this->statusField);
    $name = CustomAttributeOption::query()->withoutGlobalScopes()->findOrFail($ids[0])->name;
    $task = taskInStatus($this, 'Acme brief', $name);
    $action = TestAction::make('deleteStage')->arguments(['column' => $ids[0]]);

    $component = livewire(TasksBoard::class)->mountAction($action);
    $mounted = $component->instance()->getMountedAction();

    expect($mounted->getModalHeading())->toBe('Delete "'.$name.'"?')
        ->and($mounted->getModalDescription())->toBe('1 task will have no status. It shows in the No Status column when it is on in View settings.');

    $component->callMountedAction();

    expect(CustomAttributeOption::query()->withoutGlobalScopes()->find($ids[0]))->toBeNull()
        ->and($task->refresh()->customAttributeValues()->where('custom_attribute_id', $this->statusField->getKey())->value('string_value'))->toBeNull()
        ->and($component->html())->toContain('Delete status');
});

it('hides delete for the last completed status and refuses a forged delete', function (): void {
    $done = (string) $this->statusField->options->firstWhere('name', 'Done')->getKey();
    $todo = (string) $this->statusField->options->firstWhere('name', 'To do')->getKey();

    $component = livewire(TasksBoard::class)
        ->assertActionHidden(TestAction::make('deleteStage')->arguments(['column' => $done]))
        ->assertActionVisible(TestAction::make('deleteStage')->arguments(['column' => $todo]))
        ->call('mountAction', 'deleteStage', ['column' => $done])
        ->call('callMountedAction');

    expect(CustomAttributeOption::query()->withoutGlobalScopes()->find($done))->not->toBeNull()
        ->and($component->html())->toContain('data-stage-swatch');
});

it('hides delete from a member and refuses a forged task status delete', function (): void {
    $id = statusIds($this->statusField)[1];
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $member->switchWorkspace($this->workspace);
    $this->actingAs($member);
    $action = TestAction::make('deleteStage')->arguments(['column' => $id]);

    $component = livewire(TasksBoard::class)
        ->assertActionHidden($action)
        ->call('mountAction', 'deleteStage', ['column' => $id])
        ->call('callMountedAction');

    expect(CustomAttributeOption::query()->withoutGlobalScopes()->find($id))->not->toBeNull()
        ->and($component->html())->not->toContain('Delete status');
});

it('adds a gray task status after the last one and words the tile status', function (): void {
    $before = statusIds($this->statusField);

    $component = livewire(TasksBoard::class)
        ->assertSee('Add status')
        ->call('addBoardColumn', 'Blocked')
        ->assertHasNoErrors();

    $added = array_values(array_diff(statusIds($this->statusField), $before));

    expect($added)->toHaveCount(1)
        ->and(CustomAttributeOption::query()->withoutGlobalScopes()->findOrFail($added[0])->settings->color)->toBe(OptionColor::Gray->value)
        ->and(statusIds($this->statusField))->toBe([...$before, $added[0]])
        ->and(array_slice($component->instance()->getBoard()->getColumnIdentifiers(), -1))->toBe($added);
});

it('shows a taken task status name under the add input', function (): void {
    $count = count(statusIds($this->statusField));

    livewire(TasksBoard::class)->call('addBoardColumn', 'DONE')->assertHasErrors(['boardNewColumn']);

    expect(statusIds($this->statusField))->toHaveCount($count);
});

it('offers no add tile to a member and refuses a forged task status add', function (): void {
    $count = count(statusIds($this->statusField));
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $member->switchWorkspace($this->workspace);
    $this->actingAs($member);

    $component = livewire(TasksBoard::class)->call('addBoardColumn', 'Forged');

    expect($component->instance()->getBoard()->canAddColumns())->toBeFalse()
        ->and(statusIds($this->statusField))->toHaveCount($count);
});

it('words the task add input placeholder and a taken status name', function (): void {
    $component = livewire(TasksBoard::class)->call('addBoardColumn', 'done');

    expect($component->instance()->getBoard()->getAddColumnPlaceholder())->toBe('New status name')
        ->and($component->errors()->get('boardNewColumn'))->toBe(['A status named "done" already exists.']);
});
