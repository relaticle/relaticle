<?php

declare(strict_types=1);

use App\Actions\Views\SaveTablePreference;
use App\Data\TableStateData;
use App\Domain\Records\Actions\OpenRecordTable;
use App\Domain\Records\Actions\SaveRecordTable;
use App\Domain\Records\Support\RecordTable;
use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ColumnWidth;
use App\Web\Records\Controllers\RecordPageController;
use App\Web\Records\Controllers\RecordTableController;
use App\Web\Records\Requests\RecordTableRequest;

mutates(RecordPageController::class, RecordTableController::class, RecordTableRequest::class, OpenRecordTable::class, SaveRecordTable::class, RecordTable::class, SaveTablePreference::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
});

function savedPreferences(): int
{
    return TablePreference::query()->withoutGlobalScopes()->count();
}

/**
 * @return array<string, mixed>
 */
function openedTable(string $records, array $query = ['page' => 1]): array
{
    return test()->get(tableListUrl($records, $query))->assertOk()->inertiaProps('table');
}

/**
 * @return list<array{name: string, isToggled: bool}>
 */
function createdAtHiddenAndFirst(string $records): array
{
    $columns = array_map(fn (array $column): array => ['name' => $column['name'], 'isToggled' => $column['shown']], openedTable($records)['columns']);
    $created = collect($columns)->firstWhere('name', 'created_at');

    return [[...$created, 'isToggled' => false], ...collect($columns)->reject(fn (array $item): bool => $item['name'] === 'created_at')->values()->all()];
}

it('brings back hidden columns, order, sort, filters and page size on a new visit', function (string $records): void {
    putTableState($records, ['columns' => createdAtHiddenAndFirst($records), 'sort' => 'created_at:desc', 'perPage' => 50, 'deleted' => 'only'])->assertRedirect();

    session()->flush();
    $table = openedTable($records);

    expect($table['sort'])->toBe('created_at:desc')
        ->and($table['perPage'])->toBe(50)
        ->and($table['deleted'])->toBe('only')
        ->and($table['columns'][0])->toMatchArray(['name' => 'created_at', 'shown' => false]);
})->with('table lists');

it('writes nothing when a list opens, follows a page or reopens a stored table', function (string $records): void {
    $this->get(tableListUrl($records))->assertOk();
    $this->get(tableListUrl($records, ['page' => 2]))->assertOk();

    expect(savedPreferences())->toBe(0);

    putTableState($records, ['sort' => 'created_at:desc', 'widths' => ['created_at' => 300]])->assertRedirect();
    $updatedAt = TablePreference::query()->withoutGlobalScopes()->value('updated_at');
    $this->travelTo(now()->addHour());
    session()->flush();

    $this->get(tableListUrl($records, []))->assertStatus($records === 'opportunities' ? 302 : 200);
    $this->get(tableListUrl($records))->assertOk();
    $this->get(tableListUrl($records, ['page' => 2]))->assertOk();

    expect(TablePreference::query()->withoutGlobalScopes()->value('updated_at'))->toEqual($updatedAt);
})->with('table lists');

it('writes one row per member, workspace and table', function (): void {
    putTableState('companies', ['sort' => 'created_at:asc'])->assertRedirect();
    putTableState('companies', ['sort' => 'created_at:desc'])->assertRedirect();
    putTableState('people', ['sort' => 'created_at:desc'])->assertRedirect();

    expect(savedPreferences())->toBe(2);
});

it('keeps state apart per workspace', function (): void {
    $first = $this->workspace;
    putTableState('companies', ['sort' => 'created_at:desc'])->assertRedirect();

    $other = Workspace::factory()->create();
    $this->user->workspaces()->attach($other, ['role' => 'admin']);
    $this->actingAs($this->user->fresh());
    $this->workspace = $other;

    expect(openedTable('companies')['sort'])->toBeNull();

    putTableState('companies', ['sort' => 'created_at:asc'])->assertRedirect();
    $this->workspace = $first;
    session()->flush();

    expect(openedTable('companies')['sort'])->toBe('created_at:desc')
        ->and(savedPreferences())->toBe(2);
});

it('keeps one member\'s sort from showing for another member of the workspace', function (): void {
    putTableState('companies', ['sort' => 'created_at:desc'])->assertRedirect();

    $colleague = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($colleague, ['role' => 'member']);
    $this->actingAs($colleague);
    session()->flush();

    expect(openedTable('companies')['sort'])->toBeNull();
});

it('brings back a grouping on a new visit', function (): void {
    putTableState('tasks', ['grouping' => 'status_group'])->assertRedirect();
    session()->flush();

    expect(openedTable('tasks')['grouping'])->toBe('status_group');
});

it('lets a sort in the url win over the stored state and writes nothing', function (): void {
    putTableState('companies', ['sort' => 'created_at:desc'])->assertRedirect();
    $updatedAt = TablePreference::query()->withoutGlobalScopes()->value('updated_at');
    $this->travelTo(now()->addHour());

    expect(openedTable('companies', ['sort' => 'name:asc'])['sort'])->toBe('name:asc')
        ->and(TablePreference::query()->withoutGlobalScopes()->value('updated_at'))->toEqual($updatedAt)
        ->and(openedTable('companies')['sort'])->toBe('created_at:desc');
});

it('keeps the sorts in the url the table can apply and drops the rest', function (): void {
    expect(openedTable('companies', ['sort' => 'no_such_column:asc', 'then_sort' => 'name:desc,created_at:sideways,name:asc,,created_at'])['sort'])->toBe('name:desc,created_at:asc');
});

it('keeps the stored sorts whose columns still exist', function (): void {
    TablePreference::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(
            columns: [['type' => 'column', 'name' => 'name', 'isToggled' => true]],
            sort: 'custom_attributes.gone:asc,created_at:desc,name:asc',
        ),
    ]);

    expect(openedTable('companies')['sort'])->toBe('created_at:desc,name:asc');
});

it('opens at the default page size when the stored one is not offered', function (int $perPage): void {
    TablePreference::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(columns: [['type' => 'column', 'name' => 'name', 'isToggled' => true]], perPage: $perPage),
    ]);

    expect(openedTable('companies')['perPage'])->toBe(25);

    putTableState('companies', ['perPage' => $perPage])->assertRedirect();

    expect(openedTable('companies')['perPage'])->toBe(25);
})->with([200, 0, -50]);

it('heals a state naming a column the table no longer has', function (): void {
    $defaults = array_column(openedTable('companies')['columns'], 'name');
    TablePreference::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(
            columns: [['type' => 'column', 'name' => 'custom_attributes.gone', 'isToggled' => true]],
            sort: 'custom_attributes.gone:asc',
        ),
    ]);

    $table = openedTable('companies');

    expect(array_column($table['columns'], 'name'))->not->toContain('custom_attributes.gone')->toBe($defaults)
        ->and($table['sort'])->toBeNull();
});

it('opens a table whose stored columns are missing a name or a visibility', function (): void {
    TablePreference::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(columns: [
            ['type' => 'column', 'name' => 'created_at', 'isToggled' => false],
            ['type' => 'column', 'isToggled' => false],
            ['type' => 'column', 'name' => 'creator.name'],
        ]),
    ]);

    $columns = collect(openedTable('companies')['columns'])->keyBy('name');

    expect($columns['created_at']['shown'])->toBeFalse()
        ->and($columns['creator.name']['shown'])->toBeTrue();
});

it('opens a table with a filter stored for a deleted custom attribute', function (): void {
    TablePreference::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(columns: [['type' => 'column', 'name' => 'name', 'isToggled' => true]], filters: ['custom_attributes.gone' => ['value' => 'x'], 'gone_filter' => ['value' => 'x'], 'trashed' => ['value' => 0]]),
    ]);
    $company = Company::factory()->for($this->workspace)->create();
    $company->delete();

    $table = openedTable('companies');

    expect($table['rules'])->toBe([])
        ->and($table['deleted'])->toBe('only')
        ->and(tableListNames('companies'))->toBe([$company->name]);
});

it('brings back a width on a new visit and keeps widths apart per list', function (string $records): void {
    putTableState($records, ['widths' => ['created_at' => 300]])->assertRedirect();
    session()->flush();

    expect((array) openedTable($records)['widths'])->toBe(['created_at' => 300])
        ->and((array) openedTable($records === 'companies' ? 'people' : 'companies')['widths'])->toBe([]);
})->with('table lists');

it('keeps a width within the allowed range and drops one that is no number', function (mixed $sent, array $stored): void {
    putTableState('companies', ['widths' => ['created_at' => $sent]])->assertRedirect();

    expect((array) openedTable('companies')['widths'])->toBe($stored);
})->with([
    'below the minimum' => ['5', ['created_at' => ColumnWidth::MIN]],
    'above the maximum' => ['99999', ['created_at' => ColumnWidth::MAX]],
    'zero' => ['0', ['created_at' => ColumnWidth::MIN]],
    'negative' => ['-5', ['created_at' => ColumnWidth::MIN]],
    'text' => ['abc', []],
]);

it('drops a width for a column the table does not have, sent or stored', function (): void {
    putTableState('companies', ['widths' => ['not_a_column' => 300]])->assertRedirect();

    expect((array) openedTable('companies')['widths'])->toBe([]);

    TablePreference::query()->withoutGlobalScopes()->delete();
    TablePreference::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(columns: [['type' => 'column', 'name' => 'name', 'isToggled' => true]], widths: ['gone' => 300, 'created_at' => 250]),
    ]);

    expect((array) openedTable('companies')['widths'])->toBe(['created_at' => 250]);
});

it('keeps the width of a column hidden and shown again', function (): void {
    putTableState('companies', ['widths' => ['created_at' => 300]])->assertRedirect();
    putTableState('companies', ['columns' => [['name' => 'created_at', 'isToggled' => false]], 'widths' => ['created_at' => 300]])->assertRedirect();
    putTableState('companies', ['columns' => [['name' => 'created_at', 'isToggled' => true]], 'widths' => ['created_at' => 300]])->assertRedirect();

    expect((array) openedTable('companies')['widths'])->toBe(['created_at' => 300]);
});

it('gives the title column its exact default width', function (string $records, string $model): void {
    $title = CrmEntity::tryFromModel(new $model)->titleColumn();

    expect(collect(openedTable($records)['columns'])->firstWhere('name', $title)['width'])->toBe(ColumnWidth::DEFAULT);
})->with('table lists');

it('saves the table without its view when the view is deleted just before the save', function (): void {
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create(['entity' => CrmEntity::Company]);
    $staleCopy = SavedView::query()->withoutGlobalScopes()->findOrFail($view->getKey());
    $view->delete();

    $preference = resolve(SaveTablePreference::class)->execute(
        $this->user,
        $this->workspace,
        CrmEntity::Company,
        new TableStateData(sort: 'name:asc'),
        $staleCopy,
        'hash',
        null,
    );

    expect($preference->active_view_id)->toBeNull()
        ->and($preference->applied_view_hash)->toBeNull()
        ->and($preference->state->sort)->toBe('name:asc');
});

it('stores the table without its view and warns when the open view was deleted elsewhere', function (): void {
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create(['entity' => CrmEntity::Company]);
    $this->get(tableListUrl('companies', ['view' => $view->getKey()]))->assertRedirect();
    $view->delete();

    putTableState('companies', ['sort' => 'name:asc'], $view->getKey())->assertRedirect()
        ->assertInertiaFlash('toast.title', __('filament/panel.tables.views.unavailable'));

    expect(TablePreference::query()->withoutGlobalScopes()->sole())->active_view_id->toBeNull()
        ->and(openedTable('companies')['sort'])->toBe('name:asc');
});
