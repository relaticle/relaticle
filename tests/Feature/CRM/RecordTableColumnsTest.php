<?php

declare(strict_types=1);

use App\Data\TableStateData;
use App\Domain\Records\Actions\OpenRecordTable;
use App\Domain\Records\Actions\SaveRecordTable;
use App\Domain\Records\Support\RecordColumns;
use App\Domain\Records\Support\RecordTable;
use App\Enums\CrmEntity;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Models\User;
use App\Web\Records\Controllers\RecordAttributeController;
use App\Web\Records\Controllers\RecordTableController;
use App\Web\Records\Presenters\RecordTableProps;

mutates(RecordTableController::class, RecordAttributeController::class, OpenRecordTable::class, SaveRecordTable::class, RecordTable::class, RecordColumns::class, RecordTableProps::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
});

/**
 * @return list<array<string, mixed>>
 */
function listColumns(string $records): array
{
    return test()->get(tableListUrl($records))->assertOk()->inertiaProps('table.columns');
}

/**
 * @param  list<array<string, mixed>>  $columns
 * @return list<array{name: string, isToggled: bool}>
 */
function sentColumns(array $columns): array
{
    return array_map(fn (array $column): array => ['name' => $column['name'], 'isToggled' => $column['shown']], $columns);
}

function columnMenuPreferences(): int
{
    return TablePreference::query()->withoutGlobalScopes()->count();
}

function customAttributeCount(): int
{
    return CustomAttribute::query()->withoutGlobalScopes()->where('system_defined', false)->count();
}

it('keeps the order and visibility the member sends on a new visit, the title column anywhere', function (string $records, string $model): void {
    $title = CrmEntity::tryFromModel(new $model)->titleColumn();
    $columns = sentColumns(listColumns($records));
    $hideable = collect(listColumns($records))->first(fn (array $column): bool => $column['hideable'])['name'];
    $sent = array_map(fn (array $column): array => $column['name'] === $hideable ? [...$column, 'isToggled' => false] : $column, array_reverse($columns));

    putTableState($records, ['columns' => $sent])->assertRedirect();
    session()->flush();
    $stored = listColumns($records);

    expect(array_column($stored, 'name'))->toBe(array_column($sent, 'name'))
        ->and(last(array_column($stored, 'name')))->toBe($title)
        ->and(collect($stored)->firstWhere('name', $hideable)['shown'])->toBeFalse();
})->with('table lists');

it('shows every attribute column on a first visit to a new workspace\'s list', function (string $records): void {
    $attributeColumns = array_filter(listColumns($records), fn (array $column): bool => str_starts_with($column['name'], 'custom_attributes.'));

    expect($attributeColumns)->not->toBeEmpty()
        ->and(array_column($attributeColumns, 'shown'))->each->toBeTrue();
})->with('table lists');

it('never writes a custom attribute\'s sort order or its options\' order when a column moves', function (string $records): void {
    $snapshot = fn (): array => [
        CustomAttribute::query()->withoutGlobalScopes()->orderBy('id')->pluck('sort_order', 'id')->all(),
        CustomAttributeOption::query()->withoutGlobalScopes()->orderBy('id')->pluck('sort_order', 'id')->all(),
    ];
    $before = $snapshot();

    putTableState($records, ['columns' => array_reverse(sentColumns(listColumns($records)))])->assertRedirect();

    expect($snapshot())->toBe($before);
})->with('table lists');

it('never hides a column that cannot hide and tells the page which columns hide', function (string $records, string $model): void {
    $title = CrmEntity::tryFromModel(new $model)->titleColumn();
    $columns = collect(listColumns($records));
    $locked = $columns->reject(fn (array $column): bool => $column['hideable'])->pluck('name')->all();

    putTableState($records, ['columns' => array_map(fn (array $column): array => [...$column, 'isToggled' => false], sentColumns($columns->all()))])->assertRedirect();
    $stored = collect(listColumns($records))->keyBy('name');

    expect($locked)->toContain($title)
        ->and($columns->firstWhere('hideable', true))->not->toBeNull();
    foreach ($locked as $name) {
        expect($stored[$name]['shown'])->toBeTrue();
    }
})->with('table lists');

it('drops a column the table does not have and adds the ones the member left out', function (string $records): void {
    $columns = sentColumns(listColumns($records));

    putTableState($records, ['columns' => [['name' => 'custom_attributes.gone', 'isToggled' => true], ...array_slice($columns, 1)]])->assertRedirect();

    expect(array_column(listColumns($records), 'name'))->toBe([...array_column(array_slice($columns, 1), 'name'), $columns[0]['name']]);
})->with('table lists');

it('stores a move on the open view and opens a view with the title column where it stored it', function (string $records, string $model): void {
    $entity = CrmEntity::tryFromModel(new $model);
    $columns = sentColumns(listColumns($records));
    [$title, $rest] = collect($columns)->partition(fn (array $column): bool => $column['name'] === $entity->titleColumn());
    $stored = [...$rest->values()->all(), ...$title->values()->all()];
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => $entity,
        'state' => new TableStateData(columns: array_map(fn (array $column): array => ['type' => 'column', ...$column], $stored)),
    ]);

    $this->get(tableListUrl($records, ['view' => $view->getKey()]))->assertRedirect();

    expect(last(array_column(listColumns($records), 'name')))->toBe($entity->titleColumn())
        ->and(array_column($view->refresh()->state->columns, 'name'))->toBe(array_column($stored, 'name'));

    $moved = array_reverse($stored);
    putTableState($records, ['columns' => $moved], $view->getKey())->assertRedirect();

    expect(array_column($view->refresh()->state->columns, 'name'))->toBe(array_column($moved, 'name'));
})->with('table lists');

it('pins shown columns first, the title column too, and keeps them on a new visit', function (string $records, string $model): void {
    $title = CrmEntity::tryFromModel(new $model)->titleColumn();
    $columns = sentColumns(listColumns($records));
    $shown = array_values(array_filter(array_column(array_filter($columns, fn (array $column): bool => $column['isToggled']), 'name'), fn (string $name): bool => $name !== $title));
    $pinned = [$shown[2], $title];

    putTableState($records, ['columns' => $columns, 'pinned' => $pinned])->assertRedirect();
    session()->flush();
    $table = test()->get(tableListUrl($records))->inertiaProps('table');

    expect($table['pinned'])->toEqualCanonicalizing($pinned)
        ->and(array_slice(array_column($table['columns'], 'name'), 0, 2))->toEqualCanonicalizing($pinned);
})->with('table lists');

it('drops a pin of a hidden column and of a column the table does not have', function (string $records, string $model): void {
    $columns = sentColumns(listColumns($records));
    $hideable = collect(listColumns($records))->first(fn (array $column): bool => $column['hideable'] && $column['shown'])['name'];
    $kept = collect($columns)->first(fn (array $column): bool => $column['isToggled'] && $column['name'] !== $hideable)['name'];
    $sent = array_map(fn (array $column): array => $column['name'] === $hideable ? [...$column, 'isToggled' => false] : $column, $columns);

    putTableState($records, ['columns' => $sent, 'pinned' => [$hideable, 'custom_attributes.gone', $kept]])->assertRedirect();

    expect(test()->get(tableListUrl($records))->inertiaProps('table.pinned'))->toBe([$kept]);

    TablePreference::query()->withoutGlobalScopes()->delete();
    TablePreference::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::tryFromModel(new $model),
        'state' => new TableStateData(columns: array_map(fn (array $column): array => ['type' => 'column', ...$column], $columns), pinned: ['custom_attributes.gone', $kept]),
    ]);

    expect(test()->get(tableListUrl($records))->inertiaProps('table.pinned'))->toBe([$kept]);
})->with('table lists');

it('restores the pins a view was saved with and stores them when they change', function (): void {
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(pinned: ['name', 'creator.name']),
    ]);

    $this->get(tableListUrl('companies', ['view' => $view->getKey()]))->assertRedirect();
    $table = test()->get(tableListUrl('companies'))->inertiaProps('table');

    expect($table['pinned'])->toBe(['name', 'creator.name'])
        ->and(array_slice(array_column($table['columns'], 'name'), 0, 2))->toBe(['name', 'creator.name'])
        ->and($view->refresh()->state->pinned)->toBe(['name', 'creator.name']);

    putTableState('companies', ['columns' => sentColumns($table['columns']), 'pinned' => ['name']], $view->getKey())->assertRedirect();

    expect($view->refresh()->state->pinned)->toBe(['name']);
});

it('renames any column for the member, the title column too, and keeps the label on a new visit', function (string $records, string $model): void {
    $title = CrmEntity::tryFromModel(new $model)->titleColumn();
    $other = collect(listColumns($records))->first(fn (array $column): bool => $column['name'] !== $title)['name'];

    putTableState($records, ['labels' => [$other => '  Owner of record  ', $title => 'Record name']])->assertRedirect();
    session()->flush();
    $columns = collect(listColumns($records))->keyBy('name');

    expect($columns[$other]['label'])->toBe('Owner of record')
        ->and($columns[$title]['label'])->toBe('Record name')
        ->and($columns[$other]['original'])->not->toBe('Owner of record');
})->with('table lists');

it('stores no label for the original name, a cleared label, a column the table does not have or one that is no text', function (): void {
    $original = collect(listColumns('companies'))->firstWhere('name', 'created_at')['original'];

    putTableState('companies', ['labels' => ['created_at' => $original, 'custom_attributes.gone' => 'Gone', 'name' => '', 'creator.name' => ['x']]])->assertRedirect();

    expect(TablePreference::query()->withoutGlobalScopes()->sole()->state->labels)->toBe([]);

    TablePreference::query()->withoutGlobalScopes()->delete();
    TablePreference::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(columns: [['type' => 'column', 'name' => 'name', 'isToggled' => true]], labels: ['custom_attributes.gone' => 'Gone', 'created_at' => 'Added']),
    ]);

    expect((array) test()->get(tableListUrl('companies'))->inertiaProps('table.labels'))->toBe(['created_at' => 'Added']);
});

it('cuts a label to sixty characters', function (): void {
    putTableState('companies', ['labels' => ['created_at' => str_repeat('a', 61)]])->assertRedirect();

    expect(TablePreference::query()->withoutGlobalScopes()->sole()->state->labels)->toBe(['created_at' => str_repeat('a', TableStateData::LABEL_MAX_LENGTH)])
        ->and(TableStateData::LABEL_MAX_LENGTH)->toBe(60);
});

it('carries labels in a saved view and stores a changed one', function (): void {
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(labels: ['created_at' => 'Added']),
    ]);

    $this->get(tableListUrl('companies', ['view' => $view->getKey()]))->assertRedirect();
    $columns = listColumns('companies');

    expect(collect($columns)->firstWhere('name', 'created_at')['label'])->toBe('Added')
        ->and($view->refresh()->state->labels)->toBe(['created_at' => 'Added']);

    putTableState('companies', ['columns' => sentColumns($columns), 'labels' => ['created_at' => 'Joined']], $view->getKey())->assertRedirect();

    expect($view->refresh()->state->labels)->toBe(['created_at' => 'Joined']);
});

it('adds a new attribute as a shown column, at the end of the table the member keeps', function (string $records): void {
    putTableState($records, ['columns' => sentColumns(listColumns($records))])->assertRedirect();
    $before = array_column(listColumns($records), 'name');

    $this->postJson(tableBaseUrl($records).'/attributes', ['name' => 'Lead score', 'type' => 'text'])->assertOk()
        ->assertJsonPath('title', 'Lead score added to this view');

    $after = listColumns($records);
    $added = array_values(array_diff(array_column($after, 'name'), $before));
    TablePreference::query()->withoutGlobalScopes()->delete();

    expect($added)->toHaveCount(1)
        ->and(last($after))->toMatchArray(['name' => $added[0], 'shown' => true])
        ->and(collect(listColumns($records))->firstWhere('name', $added[0]))->toMatchArray(['shown' => true]);
})->with('table lists');

it('shows a new attribute at the end of the open view and writes neither view', function (): void {
    $stored = array_map(fn (array $column): array => ['type' => 'column', ...$column], sentColumns(listColumns('companies')));
    [$viewA, $viewB] = collect(['A view', 'B view'])->map(fn (string $name): SavedView => SavedView::factory()->for($this->user)->for($this->workspace)->create([
        'name' => $name,
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(columns: $stored),
    ]))->all();
    $this->get(tableListUrl('companies', ['view' => $viewA->getKey()]))->assertRedirect();

    $this->postJson(tableBaseUrl('companies').'/attributes', ['name' => 'Lead score', 'type' => 'text'])->assertOk();

    expect(last(listColumns('companies')))->toMatchArray(['label' => 'Lead score', 'shown' => true])
        ->and($viewA->refresh()->state->columns)->toHaveSameSize($stored)
        ->and($viewB->refresh()->state->columns)->toHaveSameSize($stored);
});

it('adds a record attribute linked to companies', function (): void {
    $this->postJson(tableBaseUrl('people').'/attributes', ['name' => 'Employer', 'type' => 'record', 'lookup_type' => 'company'])->assertOk();

    expect(CustomAttribute::query()->where('entity_type', 'people')->where('name', 'Employer')->sole()->targetEntityType())->toBe('company')
        ->and(collect(listColumns('people'))->firstWhere('label', 'Employer'))->not->toBeNull();
});

it('refuses options and a linked entity the chosen type does not take and creates nothing', function (): void {
    $count = customAttributeCount();

    $this->postJson(tableBaseUrl('companies').'/attributes', ['name' => 'Lead score', 'type' => 'text', 'options' => [['name' => 'Gold']], 'lookup_type' => 'company'])
        ->assertJsonValidationErrorFor('lookup_type');

    expect(customAttributeCount())->toBe($count);
});

it('tells the member the attribute limit is reached on the name', function (): void {
    $limit = CustomAttribute::query()->where('entity_type', 'company')->count();
    config(['chat.max_custom_attributes_per_entity' => $limit]);
    $count = customAttributeCount();

    $this->postJson(tableBaseUrl('companies').'/attributes', ['name' => 'Tier', 'type' => 'text'])
        ->assertJsonValidationErrors(['name' => "The attribute limit for this list is {$limit}."]);

    expect(customAttributeCount())->toBe($count);
});

it('refuses a type that cannot be created and creates nothing', function (mixed $type): void {
    $count = customAttributeCount();

    $this->postJson(tableBaseUrl('companies').'/attributes', ['name' => 'Lead score', 'type' => $type])->assertJsonValidationErrorFor('type');

    expect(customAttributeCount())->toBe($count);
})->with(['unknown' => 'nope', 'empty' => '', 'not a string' => [['select']], 'retired' => 'file-upload']);

it('writes no table state for a change that only names unknown columns', function (): void {
    putTableState('companies', ['columns' => [['name' => 'custom_attributes.gone', 'isToggled' => false]], 'labels' => ['custom_attributes.gone' => 'Renamed'], 'pinned' => ['custom_attributes.gone']])->assertRedirect();

    $state = TablePreference::query()->withoutGlobalScopes()->sole()->state;

    expect(array_column($state->columns, 'name'))->not->toContain('custom_attributes.gone')
        ->and($state->labels)->toBe([])
        ->and($state->pinned)->toBe([])
        ->and(columnMenuPreferences())->toBe(1);
});
