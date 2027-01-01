<?php

declare(strict_types=1);

use App\Actions\Views\CreateSavedView;
use App\Actions\Views\DeleteSavedView;
use App\Actions\Views\DuplicateSavedView;
use App\Actions\Views\EnsureSavedViewNameIsFree;
use App\Actions\Views\ReorderViews;
use App\Actions\Views\UpdateSavedView;
use App\Data\TableStateData;
use App\Domain\Records\Actions\CreateTableView;
use App\Domain\Records\Actions\OpenRecordTable;
use App\Domain\Records\Actions\OpenTableView;
use App\Domain\Records\Actions\SaveRecordTable;
use App\Domain\SavedViews\Actions\SaveTableState;
use App\Enums\CrmEntity;
use App\Enums\SavedViewType;
use App\Enums\WorkspaceRole;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Models\User;
use App\Policies\SavedViewPolicy;
use App\Web\Records\Controllers\RecordPageController;
use App\Web\Records\Controllers\RecordTableController;
use App\Web\Records\Controllers\RecordTableViewController;
use App\Web\Records\Controllers\RecordTableViewCopyController;
use App\Web\Records\Controllers\RecordTableViewOrderController;
use App\Web\Records\Presenters\RecordViewEntries;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(
    RecordPageController::class,
    RecordTableController::class,
    RecordTableViewController::class,
    RecordTableViewCopyController::class,
    RecordTableViewOrderController::class,
    RecordViewEntries::class,
    OpenRecordTable::class,
    OpenTableView::class,
    SaveRecordTable::class,
    CreateTableView::class,
    SaveTableState::class,
    SavedViewPolicy::class,
    CreateSavedView::class,
    UpdateSavedView::class,
    DeleteSavedView::class,
    DuplicateSavedView::class,
    ReorderViews::class,
    EnsureSavedViewNameIsFree::class,
);

dataset('view lists', [
    'companies' => ['companies', CrmEntity::Company],
    'people' => ['people', CrmEntity::People],
    'opportunities' => ['opportunities', CrmEntity::Opportunity],
    'tasks' => ['tasks', CrmEntity::Task],
    'notes' => ['notes', CrmEntity::Note],
]);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
});

function viewsPage(string $records = 'companies', array $query = ['page' => 1]): TestResponse
{
    return test()->get(tableListUrl($records, $query))->assertOk();
}

/**
 * @return array<string, mixed>
 */
function shownTable(string $records = 'companies'): array
{
    return viewsPage($records)->inertiaProps('table');
}

function activeView(string $records = 'companies'): string
{
    return viewsPage($records)->inertiaProps('views.active');
}

/**
 * @return array<string, string>
 */
function viewLabels(string $records = 'companies'): array
{
    return array_column(viewsPage($records)->inertiaProps('views.entries'), 'label', 'key');
}

function openView(string $key, string $records = 'companies'): TestResponse
{
    return test()->get(tableListUrl($records, ['view' => $key]))->assertRedirect();
}

function plainArrival(string $records = 'companies'): TestResponse
{
    viewsPage($records);

    return test()->get(tableBaseUrl($records))->assertOk();
}

function orderViews(array $order, string $records = 'companies'): TestResponse
{
    return test()->put(tableBaseUrl($records).'/views/order', ['order' => $order])->assertRedirect();
}

/**
 * @param  array<string, mixed>  $change
 * @return array<string, mixed>
 */
function shownState(array $change = [], string $records = 'companies'): array
{
    $table = shownTable($records);

    return [...tableState([
        'columns' => array_map(static fn (array $column): array => ['name' => $column['name'], 'isToggled' => $column['shown']], $table['columns']),
        'sort' => $table['sort'],
        'rules' => array_map(static fn (array $rule): array => array_intersect_key($rule, array_flip(['field', 'condition', 'value'])), $table['rules']),
        'deleted' => $table['deleted'],
        'grouping' => $table['grouping'],
        'perPage' => $table['perPage'],
        'widths' => (array) $table['widths'],
        'labels' => (array) $table['labels'],
        'pinned' => $table['pinned'],
    ]), ...$change];
}

function sortTableTo(string $sort, ?SavedView $view = null): TestResponse
{
    return putTableState('companies', shownState(['sort' => $sort]), $view?->getKey())->assertRedirect();
}

it('opens a view from a link with its columns, sort, filters and page size and writes nothing to it', function (string $records, CrmEntity $entity): void {
    $view = viewFor($this->user, ['entity' => $entity, 'state' => hotLeads()]);
    $updatedAt = $view->updated_at;
    $this->travelTo(now()->addHour());

    openView($view->getKey(), $records);
    $table = shownTable($records);

    expect($table['sort'])->toBe('created_at:desc')
        ->and($table['perPage'])->toBe(50)
        ->and($table['deleted'])->toBe('only')
        ->and(collect($table['columns'])->firstWhere('name', 'created_at')['shown'])->toBeFalse()
        ->and(activeView($records))->toBe($view->getKey())
        ->and($view->refresh()->updated_at)->toEqual($updatedAt)
        ->and(preferenceRow()->active_view_id)->toBe($view->getKey());
})->with('view lists');

it('opens a view stored with a search without writing it and applies no search', function (string $records, CrmEntity $entity): void {
    $model = $entity->model();
    $column = in_array($records, ['tasks', 'notes'], true) ? 'title' : 'name';
    $model::factory()->for($this->workspace)->create([$column => 'Acme']);
    $model::factory()->for($this->workspace)->create([$column => 'Globex']);
    $view = viewFor($this->user, ['entity' => $entity, 'state' => hotLeads()]);
    DB::table('saved_views')->where('id', $view->getKey())->update(['state' => json_encode([...$view->state->toArray(), 'filters' => [], 'search' => 'acme', 'columnSearches' => [$column => 'acme']])]);
    $updatedAt = $view->refresh()->updated_at;
    $this->travelTo(now()->addHour());

    openView($view->getKey(), $records);

    expect(tableListNames($records))->toContain('Acme', 'Globex')
        ->and($view->refresh()->updated_at)->toEqual($updatedAt);
})->with('view lists');

it('falls back to the default page size when a view holds one the table does not offer', function (): void {
    $view = viewFor($this->user, ['state' => new TableStateData(perPage: 200)]);
    putTableState('companies', shownState(['perPage' => 50]))->assertRedirect();

    openView($view->getKey());

    expect(shownTable()['perPage'])->toBe(25);
});

it('opens a view with its own sort over the sort the member had', function (): void {
    $view = viewFor($this->user, ['state' => new TableStateData(sort: 'name:asc')]);
    sortTableTo('created_at:desc');

    openView($view->getKey());

    expect(shownTable()['sort'])->toBe('name:asc');
});

it('opens a view sorted by several columns with every sort, and stores a new sort order on it', function (): void {
    $view = viewFor($this->user, ['state' => new TableStateData(sort: 'name:desc,created_at:asc')]);

    openView($view->getKey());

    expect(shownTable()['sort'])->toBe('name:desc,created_at:asc')
        ->and($view->refresh()->state->sort)->toBe('name:desc,created_at:asc');

    sortTableTo('created_at:asc,name:desc', $view);

    expect($view->refresh()->state->sort)->toBe('created_at:asc,name:desc');
});

it('saves the current table as a new view without widths and opens it', function (): void {
    $this->post(tableBaseUrl('companies').'/views', ['view' => null, 'name' => 'Hot leads', 'state' => tableState(['sort' => 'created_at:desc', 'widths' => ['created_at' => 300]])])
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.title', '"Hot leads" saved as a new view');

    $view = SavedView::query()->withoutGlobalScopes()->sole();

    expect($view->name)->toBe('Hot leads')
        ->and($view->type)->toBe(SavedViewType::Table)
        ->and($view->user_id)->toBe($this->user->getKey())
        ->and($view->state->sort)->toBe('created_at:desc')
        ->and($view->state->widths)->toBe([])
        ->and(activeView())->toBe($view->getKey())
        ->and((array) shownTable()['widths'])->toBe(['created_at' => 300]);
});

it('refuses a view name the member already uses, ignoring case', function (): void {
    viewFor($this->user, ['name' => 'Hot leads']);

    $this->post(tableBaseUrl('companies').'/views', ['view' => null, 'name' => 'hot LEADS ', 'state' => tableState()])->assertSessionHasErrors('name');

    expect(SavedView::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('lets two members use the same view name', function (): void {
    viewFor(savedViewMember(WorkspaceRole::Member), ['name' => 'Hot leads']);

    $this->post(tableBaseUrl('companies').'/views', ['view' => null, 'name' => 'Hot leads', 'state' => tableState()])->assertSessionHasNoErrors();

    expect(SavedView::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('lets any member, a viewer too, save a view', function (): void {
    $this->actingAs(savedViewMember(WorkspaceRole::Viewer));

    $this->post(tableBaseUrl('companies').'/views', ['view' => null, 'name' => 'Viewer view', 'state' => tableState()])->assertSessionHasNoErrors();

    expect(SavedView::query()->withoutGlobalScopes()->sole()->name)->toBe('Viewer view');
});

it('ends on the original state when the page size is changed and set back', function (): void {
    $view = viewFor($this->user, ['state' => hotLeads()]);
    openView($view->getKey());

    putTableState('companies', shownState(['perPage' => 100]), $view->getKey())->assertRedirect();
    putTableState('companies', shownState(['perPage' => 50]), $view->getKey())->assertRedirect();

    $preference = preferenceRow();

    expect($view->refresh()->state->perPage)->toBe(50)
        ->and($view->state->sort)->toBe('created_at:desc')
        ->and($preference->state->withoutWidths()->hash())->toBe($preference->applied_view_hash);
});

it('stores a change on the open view with no save step and keeps it when the view opens again', function (Closure $change, Closure $stored, Closure $shown): void {
    $view = viewFor($this->user, ['state' => new TableStateData(sort: 'name:desc')]);
    openView($view->getKey());

    putTableState('companies', shownState($change()), $view->getKey())->assertRedirect();

    $stored($view->refresh()->state);
    openView(SavedView::BUILT_IN_LIST_LINK);
    openView($view->getKey());

    expect(activeView())->toBe($view->getKey());
    $shown(shownTable());
})->with([
    'a filter' => [
        fn (): array => ['rules' => [['field' => 'name', 'condition' => 'contains', 'value' => 'acme']]],
        fn (TableStateData $state) => expect(data_get($state->filters, 'conditions.rules'))->toHaveCount(1)->and(data_get($state->filters, 'conditions.rules.0'))->toMatchArray(['field' => 'name', 'condition' => 'contains', 'value' => 'acme']),
        fn (array $table) => expect($table['rules'][0]['value'])->toBe('acme'),
    ],
    'a sort' => [
        fn (): array => ['sort' => 'name:asc'],
        fn (TableStateData $state) => expect($state->sort)->toBe('name:asc'),
        fn (array $table) => expect($table['sort'])->toBe('name:asc'),
    ],
    'a hidden column' => [
        fn (): array => ['columns' => array_map(static fn (array $column): array => [...$column, 'isToggled' => $column['name'] === 'created_at' ? false : $column['isToggled']], shownState()['columns'])],
        fn (TableStateData $state) => expect(collect($state->columns)->firstWhere('name', 'created_at')['isToggled'])->toBeFalse(),
        fn (array $table) => expect(collect($table['columns'])->firstWhere('name', 'created_at')['shown'])->toBeFalse(),
    ],
    'a column label' => [
        fn (): array => ['labels' => ['created_at' => 'Joined']],
        fn (TableStateData $state) => expect($state->labels)->toBe(['created_at' => 'Joined']),
        fn (array $table) => expect((array) $table['labels'])->toBe(['created_at' => 'Joined']),
    ],
]);

it('writes a view once per change and nothing for a width or a request that changes nothing', function (): void {
    $view = viewFor($this->user, ['state' => hotLeads()]);
    openView($view->getKey());
    sortTableTo('name:asc', $view);
    $updatedAt = $view->refresh()->updated_at;

    $this->travelTo(now()->addHour());
    sortTableTo('name:asc', $view);
    putTableState('companies', shownState(['widths' => ['created_at' => 300]]), $view->getKey())->assertRedirect();

    expect($view->refresh()->updated_at)->toEqual($updatedAt)
        ->and($view->state->widths)->toBe([])
        ->and((array) shownTable()['widths'])->toBe(['created_at' => 300]);
});

it('writes nothing to a view when it opens, from a link or a plain visit, even with a stale stored hash', function (): void {
    $view = viewFor($this->user, ['state' => hotLeads()]);
    $updatedAt = $view->updated_at;
    $this->travelTo(now()->addHour());

    openView($view->getKey());
    openView($view->getKey());
    viewsPage();
    TablePreference::query()->withoutGlobalScopes()->update(['applied_view_hash' => 'stale']);
    viewsPage();
    plainArrival();

    expect(activeView())->toBe($view->getKey())
        ->and($view->refresh()->updated_at)->toEqual($updatedAt);
});

it('writes no view for a change on the built-in list', function (): void {
    $view = viewFor($this->user, ['state' => hotLeads()]);
    $updatedAt = $view->updated_at;
    $this->travelTo(now()->addHour());

    putTableState('companies', shownState(['sort' => 'name:asc', 'rules' => [['field' => 'name', 'condition' => 'contains', 'value' => 'acme']]]))->assertRedirect();

    expect($view->refresh()->updated_at)->toEqual($updatedAt)
        ->and($view->state->sort)->toBe('created_at:desc')
        ->and(preferenceRow()->state->sort)->toBe('name:asc');
});

it('writes neither view when the member switches from one to the other or back to the built-in list', function (): void {
    $first = viewFor($this->user, ['name' => 'Hot leads', 'state' => hotLeads()]);
    $second = viewFor($this->user, ['name' => 'By name', 'state' => new TableStateData(sort: 'name:asc')]);
    $before = [$first->updated_at, $second->updated_at];
    $this->travelTo(now()->addHour());

    openView($first->getKey());
    openView($second->getKey());
    expect(activeView())->toBe($second->getKey());
    openView(SavedView::BUILT_IN_LIST_LINK);

    expect(activeView())->toBe('list')
        ->and([$first->refresh()->updated_at, $second->refresh()->updated_at])->toEqual($before)
        ->and($first->state->sort)->toBe('created_at:desc')
        ->and($second->state->sort)->toBe('name:asc');
});

it('keeps the table and clears the pointers when the open view is deleted, and writes nothing to another view', function (): void {
    $active = viewFor($this->user, ['name' => 'Hot leads', 'state' => hotLeads()]);
    $other = viewFor($this->user, ['name' => 'By name', 'state' => new TableStateData(sort: 'name:asc')]);
    $updatedAt = $other->updated_at;
    openView($active->getKey());
    orderViews([$active->getKey()]);
    $this->travelTo(now()->addHour());

    $this->delete(tableBaseUrl('companies')."/views/{$active->getKey()}", ['view' => $active->getKey(), 'state' => shownState()])
        ->assertRedirect()
        ->assertInertiaFlash('toast.title', '"Hot leads" deleted');

    expect(activeView())->toBe('list')
        ->and(shownTable()['sort'])->toBe('created_at:desc')
        ->and(preferenceRow()->active_view_id)->toBeNull();

    sortTableTo('created_at:asc')->assertInertiaFlashMissing('toast');

    expect(SavedView::query()->withoutGlobalScopes()->pluck('name')->all())->toBe(['By name'])
        ->and($other->refresh()->updated_at)->toEqual($updatedAt)
        ->and($other->state->sort)->toBe('name:asc');
});

it('stores the view order when another request writes the member\'s first preference row at the same moment', function (): void {
    $view = viewFor($this->user, ['state' => hotLeads()]);
    $raced = false;
    DB::listen(function (QueryExecuted $query) use (&$raced): void {
        if ($raced || ! str_starts_with($query->sql, 'select') || ! str_contains($query->sql, 'table_preferences')) {
            return;
        }

        $raced = true;
        TablePreference::factory()->for($this->user)->for($this->workspace)->create(['entity' => CrmEntity::Company]);
    });

    orderViews([$view->getKey()]);

    expect(TablePreference::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(preferenceRow()->view_order)->toBe([$view->getKey()]);
});

it('brings back the changed view on the next visit and on a plain arrival when it comes first', function (): void {
    $view = viewFor($this->user, ['state' => hotLeads()]);
    openView($view->getKey());
    orderViews([$view->getKey()]);
    sortTableTo('name:asc', $view);

    expect(shownTable()['sort'])->toBe('name:asc')
        ->and(activeView())->toBe($view->getKey());

    $arrival = plainArrival();

    expect($arrival->inertiaProps('table.sort'))->toBe('name:asc')
        ->and($arrival->inertiaProps('views.active'))->toBe($view->getKey())
        ->and($view->refresh()->state->sort)->toBe('name:asc');
});

it('opens a plain arrival on the first view over another open one, and keeps it open after', function (): void {
    $default = viewFor($this->user, ['name' => 'Hot leads', 'state' => hotLeads()]);
    $other = viewFor($this->user, ['name' => 'By name', 'state' => new TableStateData(sort: 'name:asc')]);
    orderViews([$default->getKey()]);
    openView($other->getKey());
    $updatedAt = [$default->refresh()->updated_at, $other->refresh()->updated_at];
    $this->travelTo(now()->addHour());

    expect(plainArrival()->inertiaProps('views.active'))->toBe($default->getKey())
        ->and(activeView())->toBe($default->getKey())
        ->and(shownTable()['sort'])->toBe('created_at:desc')
        ->and([$default->refresh()->updated_at, $other->refresh()->updated_at])->toEqual($updatedAt);
});

it('keeps the last state on a plain arrival for a member whose first entry is the built-in list', function (): void {
    $view = viewFor($this->user, ['state' => hotLeads()]);
    openView($view->getKey());
    sortTableTo('name:asc', $view);

    expect(plainArrival()->inertiaProps('table.sort'))->toBe('name:asc');
});

it('opens on the first view when the member has no saved state, and writes nothing', function (): void {
    $view = viewFor($this->user, ['state' => hotLeads()]);
    TablePreference::factory()->for($this->user)->for($this->workspace)->create(['entity' => CrmEntity::Company, 'view_order' => [$view->getKey()]]);
    $updatedAt = preferenceRow()->updated_at;
    $viewUpdatedAt = $view->updated_at;
    $this->travelTo(now()->addHour());

    $arrival = plainArrival();

    expect($arrival->inertiaProps('table.sort'))->toBe('created_at:desc')
        ->and($arrival->inertiaProps('views.active'))->toBe($view->getKey())
        ->and($view->refresh()->updated_at)->toEqual($viewUpdatedAt)
        ->and(preferenceRow()->updated_at)->toEqual($updatedAt);
});

it('offers only the built-in list when no view is saved', function (): void {
    expect(viewLabels())->toBe(['list' => 'All companies'])
        ->and(activeView())->toBe('list');
});

it('names the built-in list with the plural noun capitalised as the language spells it', function (string $records, string $expected): void {
    $this->user->forceFill(['locale' => 'de'])->save();

    expect(viewLabels($records)['list'])->toBe($expected);
})->with([
    'companies' => ['companies', 'Alle Unternehmen'],
    'people' => ['people', 'Alle Personen'],
    'notes' => ['notes', 'Alle Notizen'],
]);

it('lists the fixed entries each record type has', function (string $records, array $expected): void {
    expect(array_values(viewLabels($records)))->toBe($expected);
})->with([
    'companies' => ['companies', ['All companies']],
    'opportunities' => ['opportunities', ['Pipeline', 'All opportunities']],
    'notes' => ['notes', ['Cards', 'All notes']],
]);

it('lists the built-in list and the saved views in the member\'s order', function (): void {
    $alpha = viewFor($this->user, ['name' => 'Alpha']);
    $beta = viewFor($this->user, ['name' => 'Beta']);

    expect(array_keys(viewLabels()))->toBe(['list', $alpha->getKey(), $beta->getKey()]);

    orderViews([$alpha->getKey(), 'list']);

    expect(array_keys(viewLabels()))->toBe([$alpha->getKey(), 'list', $beta->getKey()]);
});

it('dates a view in the member zone', function (): void {
    $view = viewFor($this->user, ['name' => 'Just me', 'created_at' => '2026-11-03 23:30:00']);
    $this->user->forceFill(['timezone' => 'Asia/Tokyo'])->save();

    expect(collect(viewsPage()->inertiaProps('views.entries'))->firstWhere('key', $view->getKey())['created'])->toBe('Created on Nov 4, 2026');
});

it('sends a view name with markup, quotes and apostrophes as data and never as markup', function (): void {
    $name = 'It\'s "hot" <b>leads</b>';
    $view = viewFor($this->user, ['name' => $name]);

    $page = viewsPage()->assertDontSee('<b>leads</b>', false);

    expect(viewLabels()[$view->getKey()])->toBe($name)
        ->and($page->getContent())->not->toContain('<b>');
});

it('keeps views apart per record type and per workspace', function (): void {
    viewFor($this->user, ['name' => 'People view', 'entity' => CrmEntity::People]);
    SavedView::factory()->for($this->user)->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create(['name' => 'Elsewhere']);

    expect(viewLabels())->toBe(['list' => 'All companies']);
});

it('never offers, opens or copies another member\'s view', function (): void {
    $theirs = viewFor(savedViewMember(WorkspaceRole::Member), ['name' => 'Renewals this month']);

    expect(viewLabels())->not->toContain('Renewals this month');

    openView($theirs->getKey())->assertInertiaFlash('toast.title', 'That view is no longer available.');
    expect(activeView())->toBe('list');

    $this->post(tableBaseUrl('companies')."/views/{$theirs->getKey()}/copy")->assertRedirect()->assertInertiaFlash('toast.title', 'That view is no longer available.');

    expect(SavedView::query()->withoutGlobalScopes()->pluck('name')->all())->toBe(['Renewals this month'])
        ->and($this->user->can('view', $theirs))->toBeFalse()
        ->and($this->user->can('update', $theirs))->toBeFalse()
        ->and(savedViewMember(WorkspaceRole::Admin)->can('delete', $theirs))->toBeFalse();
});

it('refuses a view of another workspace at every entry point', function (): void {
    $stranger = User::factory()->withWorkspace()->create();
    $foreign = SavedView::factory()->for($stranger)->for($stranger->currentWorkspace)->create(['name' => 'Elsewhere']);
    $base = tableBaseUrl('companies');

    openView($foreign->getKey())->assertInertiaFlash('toast.title', 'That view is no longer available.');
    $this->put("{$base}/views/{$foreign->getKey()}", ['name' => 'Mine'])->assertRedirect()->assertInertiaFlash('toast.title', 'That view is no longer available.');
    $this->post("{$base}/views/{$foreign->getKey()}/copy")->assertRedirect()->assertInertiaFlash('toast.title', 'That view is no longer available.');
    $this->delete("{$base}/views/{$foreign->getKey()}", ['view' => null, 'state' => tableState()])->assertRedirect()->assertInertiaFlash('toast.title', 'That view is no longer available.');
    orderViews([$foreign->getKey()]);
    putTableState('companies', tableState(['sort' => 'name:asc']), $foreign->getKey())->assertRedirect()->assertInertiaFlash('toast.title', 'That view is no longer available.');

    expect($foreign->refresh()->name)->toBe('Elsewhere')
        ->and($foreign->state->sort)->not->toBe('name:asc')
        ->and(SavedView::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(preferenceRow()->view_order ?? [])->not->toContain($foreign->getKey())
        ->and(preferenceRow()->active_view_id)->toBeNull()
        ->and(activeView())->toBe('list');
});

it('refuses to update another member\'s view, whatever reaches the action', function (): void {
    $view = viewFor(savedViewMember(WorkspaceRole::Member), ['name' => 'Team', 'state' => hotLeads()]);
    $member = savedViewMember(WorkspaceRole::Member);

    expect(fn () => resolve(UpdateSavedView::class)->execute($member, $view, ['state' => new TableStateData(sort: 'name:asc')]))
        ->toThrow(HttpException::class);

    expect($view->refresh()->state->sort)->toBe('created_at:desc');
});

it('refuses an update from a former member who still owns a view', function (): void {
    $former = savedViewMember(WorkspaceRole::Member);
    $view = viewFor($former, ['name' => 'Team']);
    $this->workspace->users()->detach($former);

    expect(fn () => resolve(UpdateSavedView::class)->execute($former, $view, ['name' => 'Mine']))
        ->toThrow(HttpException::class);

    expect($view->refresh()->name)->toBe('Team');
});

it('renames a view, also to the same name or only another case, and confirms it', function (): void {
    $view = viewFor($this->user, ['name' => 'Renewals']);
    $url = tableBaseUrl('companies')."/views/{$view->getKey()}";

    $this->put($url, ['name' => 'Renewals'])->assertSessionHasNoErrors();
    $this->put($url, ['name' => 'RENEWALS'])->assertSessionHasNoErrors();
    expect($view->refresh()->name)->toBe('RENEWALS');

    $this->put($url, ['name' => 'Renewals due'])->assertSessionHasNoErrors()->assertInertiaFlash('toast.title', 'Renamed to "Renewals due"');
    expect($view->refresh()->name)->toBe('Renewals due');
});

it('manages a view from its own row without switching to it', function (): void {
    $active = viewFor($this->user, ['name' => 'Hot leads', 'state' => hotLeads()]);
    $other = viewFor($this->user, ['name' => 'Renewals']);
    $base = tableBaseUrl('companies');
    openView($active->getKey());

    $this->put("{$base}/views/{$other->getKey()}", ['name' => 'Renewals due'])->assertRedirect();
    orderViews([$other->getKey()]);
    $this->delete("{$base}/views/{$other->getKey()}", ['view' => $active->getKey(), 'state' => shownState()])->assertRedirect();

    expect(activeView())->toBe($active->getKey())
        ->and(shownTable()['sort'])->toBe('created_at:desc')
        ->and(SavedView::query()->withoutGlobalScopes()->pluck('name')->all())->toBe(['Hot leads']);
});

it('refuses a rename that loses the race to a delete', function (): void {
    $view = viewFor($this->user, ['name' => 'Renewals']);
    $staleCopy = SavedView::query()->withoutGlobalScopes()->findOrFail($view->getKey());
    resolve(DeleteSavedView::class)->execute($this->user, $view);

    expect(fn (): SavedView => resolve(UpdateSavedView::class)->execute($this->user, $staleCopy, ['name' => 'Renamed']))
        ->toThrow(ModelNotFoundException::class);
});

it('tells the member the view is gone when it is deleted while they rename it', function (): void {
    $view = viewFor($this->user, ['name' => 'Renewals']);
    DB::listen(function (QueryExecuted $query) use ($view): void {
        if (str_contains($query->sql, 'lower(name) = lower(?)')) {
            DB::table('saved_views')->where('id', $view->getKey())->delete();
        }
    });

    $this->put(tableBaseUrl('companies')."/views/{$view->getKey()}", ['name' => 'Renamed'])
        ->assertRedirect()
        ->assertInertiaFlash('toast.title', 'That view is no longer available.');
});

it('reports one delete when two requests delete the same view at the same moment', function (): void {
    $view = viewFor($this->user, ['name' => 'Renewals']);
    $sameViewInAnotherRequest = SavedView::query()->withoutGlobalScopes()->findOrFail($view->getKey());

    $first = resolve(DeleteSavedView::class)->execute($this->user, $view);
    $second = resolve(DeleteSavedView::class)->execute($this->user, $sameViewInAnotherRequest);

    expect($first)->toBeTrue()->and($second)->toBeFalse();
});

it('tells the member and keeps the change when the open view was deleted elsewhere', function (): void {
    $view = viewFor($this->user, ['state' => hotLeads()]);
    openView($view->getKey());
    $view->delete();

    putTableState('companies', tableState(['sort' => 'name:asc']), $view->getKey())
        ->assertRedirect()
        ->assertInertiaFlash('toast.title', 'That view is no longer available.');

    expect(SavedView::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(preferenceRow()->active_view_id)->toBeNull()
        ->and(preferenceRow()->applied_view_hash)->toBeNull()
        ->and(shownTable()['sort'])->toBe('name:asc');
});

it('tells the member when the view a rename or a delete acts on was deleted elsewhere', function (string $method): void {
    $view = viewFor($this->user, ['name' => 'Renewals']);
    $view->delete();

    $this->{$method}(tableBaseUrl('companies')."/views/{$view->getKey()}", ['name' => 'Renamed', 'view' => null, 'state' => tableState()])
        ->assertRedirect()
        ->assertInertiaFlash('toast.title', 'That view is no longer available.');

    expect(SavedView::query()->withoutGlobalScopes()->count())->toBe(0);
})->with(['put', 'delete']);

it('shows the name error when a rename races another save to the same name', function (): void {
    $view = viewFor($this->user, ['name' => 'Old pipeline']);
    SavedView::updating(function (): void {
        SavedView::withoutEvents(function (): void {
            viewFor(test()->user, ['name' => 'Hot leads']);
        });
    });

    $this->put(tableBaseUrl('companies')."/views/{$view->getKey()}", ['name' => 'Hot leads'])->assertSessionHasErrors('name');

    expect($view->refresh()->name)->toBe('Old pipeline');
});

it('copies a view as a private copy the member owns and confirms it', function (): void {
    $view = viewFor($this->user, ['name' => 'Hot leads', 'state' => hotLeads()]);

    $this->post(tableBaseUrl('companies')."/views/{$view->getKey()}/copy")->assertRedirect()->assertInertiaFlash('toast.title', '"Hot leads copy" created');

    $copy = SavedView::query()->withoutGlobalScopes()->where('name', 'Hot leads copy')->sole();
    expect($copy->user_id)->toBe($this->user->getKey())
        ->and($copy->state->sort)->toBe('created_at:desc')
        ->and($copy->entity)->toBe(CrmEntity::Company);
});

it('numbers a copy when the member already has one', function (): void {
    $view = viewFor($this->user, ['name' => 'Hot leads']);
    viewFor($this->user, ['name' => 'hot leads COPY']);

    $this->post(tableBaseUrl('companies')."/views/{$view->getKey()}/copy")->assertRedirect();

    expect(SavedView::query()->withoutGlobalScopes()->where('name', 'Hot leads copy 2')->exists())->toBeTrue();
});

it('copies a view whose name is at the length limit twice within the limit', function (): void {
    $view = viewFor($this->user, ['name' => str_repeat('a', 255)]);
    $url = tableBaseUrl('companies')."/views/{$view->getKey()}/copy";

    $this->post($url)->assertRedirect();
    $first = SavedView::query()->withoutGlobalScopes()->whereKeyNot($view->getKey())->sole();

    expect(mb_strlen($first->name))->toBeLessThanOrEqual(255)
        ->and($first->name)->toEndWith(' copy')
        ->and($first->name)->toStartWith(str_repeat('a', 200))
        ->and($first->user_id)->toBe($this->user->getKey());

    $this->post($url)->assertRedirect();
    $names = SavedView::query()->withoutGlobalScopes()->whereKeyNot($view->getKey())->pluck('name');

    expect($names)->toHaveCount(2)
        ->and($names->every(fn (string $name): bool => mb_strlen($name) <= 255))->toBeTrue()
        ->and($names->filter(fn (string $name): bool => str_ends_with($name, ' copy 2')))->toHaveCount(1);
});

it('tells the member when the copy name is taken between the check and the write', function (): void {
    $view = viewFor($this->user, ['name' => 'Hot leads']);
    SavedView::creating(function (SavedView $copy): void {
        if ($copy->name === 'Hot leads copy') {
            SavedView::withoutEvents(fn (): SavedView => viewFor($this->user, ['name' => 'Hot leads copy']));
        }
    });

    $this->post(tableBaseUrl('companies')."/views/{$view->getKey()}/copy")->assertRedirect()->assertSessionHasErrors(['name' => 'You already have a view with this name.']);

    expect(SavedView::query()->withoutGlobalScopes()->pluck('name')->all())->toBe(['Hot leads']);
});

it('brings back the member\'s own table after a view and keeps it across a plain arrival', function (): void {
    $view = viewFor($this->user, ['state' => hotLeads()]);
    sortTableTo('name:asc');

    openView($view->getKey());
    expect(shownTable()['sort'])->toBe('created_at:desc')
        ->and(preferenceRow()->own_state->sort)->toBe('name:asc');

    plainArrival();
    openView(SavedView::BUILT_IN_LIST_LINK);

    expect(shownTable()['sort'])->toBe('name:asc')
        ->and(activeView())->toBe('list')
        ->and(preferenceRow()->active_view_id)->toBeNull()
        ->and(preferenceRow()->state->sort)->toBe('name:asc');
});

it('brings back the member\'s own table after changing a view created from it', function (): void {
    sortTableTo('name:asc');
    $this->post(tableBaseUrl('companies').'/views', ['view' => null, 'name' => 'Hot leads', 'state' => shownState()])->assertSessionHasNoErrors();
    $view = SavedView::query()->withoutGlobalScopes()->sole();

    sortTableTo('created_at:desc', $view);
    openView(SavedView::BUILT_IN_LIST_LINK);

    expect(shownTable()['sort'])->toBe('name:asc')
        ->and($view->refresh()->state->sort)->toBe('created_at:desc');
});

it('writes no view when the member changes their own table', function (): void {
    $view = viewFor($this->user, ['state' => hotLeads()]);
    openView($view->getKey());
    openView(SavedView::BUILT_IN_LIST_LINK);

    sortTableTo('name:asc');

    expect($view->refresh()->state->sort)->toBe('created_at:desc')
        ->and(activeView())->toBe('list')
        ->and(preferenceRow()->applied_view_hash)->toBeNull()
        ->and(preferenceRow()->own_state)->toBeNull();
});

it('stores the member\'s own table without widths and keeps their widths when it comes back', function (): void {
    $view = viewFor($this->user, ['state' => hotLeads()]);
    putTableState('companies', shownState(['sort' => 'name:asc', 'widths' => ['created_at' => 300]]))->assertRedirect();

    openView($view->getKey());

    expect(preferenceRow()->own_state->widths)->toBe([])
        ->and(preferenceRow()->own_state->sort)->toBe('name:asc');

    openView(SavedView::BUILT_IN_LIST_LINK);

    expect((array) shownTable()['widths'])->toBe(['created_at' => 300])
        ->and($view->refresh()->state->widths)->toBe([]);
});

it('leaves the member\'s own table alone when another view replaces the open one', function (): void {
    $first = viewFor($this->user, ['name' => 'Hot leads', 'state' => hotLeads()]);
    $second = viewFor($this->user, ['name' => 'By name', 'state' => new TableStateData(sort: 'name:desc')]);
    sortTableTo('name:asc');
    openView($first->getKey());

    openView($second->getKey());

    expect(preferenceRow()->own_state->sort)->toBe('name:asc');

    openView(SavedView::BUILT_IN_LIST_LINK);

    expect(shownTable()['sort'])->toBe('name:asc');
});

it('keeps the member\'s own table when a plain arrival opens their first view', function (): void {
    $default = viewFor($this->user, ['state' => hotLeads()]);
    orderViews([$default->getKey()]);
    sortTableTo('name:asc');
    expect(preferenceRow()->active_view_id)->toBeNull();

    $arrival = plainArrival();

    expect($arrival->inertiaProps('views.active'))->toBe($default->getKey())
        ->and($arrival->inertiaProps('table.sort'))->toBe('created_at:desc')
        ->and(preferenceRow()->own_state->sort)->toBe('name:asc');

    openView(SavedView::BUILT_IN_LIST_LINK);

    expect(shownTable()['sort'])->toBe('name:asc');
});

it('keeps the member\'s own table when a plain arrival opens the first view over a changed one', function (): void {
    $default = viewFor($this->user, ['name' => 'Hot leads', 'state' => hotLeads()]);
    $other = viewFor($this->user, ['name' => 'By name', 'state' => new TableStateData(sort: 'name:desc')]);
    sortTableTo('name:asc');
    openView($other->getKey());
    orderViews([$default->getKey()]);
    sortTableTo('created_at:asc', $other);

    plainArrival();

    expect(preferenceRow()->own_state->sort)->toBe('name:asc');
});

it('makes what the table shows the member\'s own table when the open view is deleted elsewhere', function (): void {
    $view = viewFor($this->user, ['state' => hotLeads()]);
    sortTableTo('name:asc');
    openView($view->getKey());
    expect(preferenceRow()->own_state->sort)->toBe('name:asc');

    resolve(DeleteSavedView::class)->execute($this->user, $view);
    openView(SavedView::BUILT_IN_LIST_LINK)->assertInertiaFlashMissing('toast');

    expect(shownTable()['sort'])->toBe('created_at:desc')
        ->and(activeView())->toBe('list')
        ->and(preferenceRow()->active_view_id)->toBeNull();

    $arrival = plainArrival();

    expect($arrival->inertiaProps('views.active'))->toBe('list')
        ->and($arrival->inertiaProps('table.sort'))->toBe('created_at:desc');
});

it('returns to the table shown after the open view went away, not to the older one', function (): void {
    $view = viewFor($this->user, ['state' => hotLeads()]);
    $other = viewFor($this->user, ['name' => 'By name', 'state' => new TableStateData(sort: 'name:desc')]);
    sortTableTo('name:asc');
    openView($view->getKey());

    resolve(DeleteSavedView::class)->execute($this->user, $view);
    openView($other->getKey());

    expect(preferenceRow()->own_state->sort)->toBe('created_at:desc');

    openView(SavedView::BUILT_IN_LIST_LINK);

    expect(shownTable()['sort'])->toBe('created_at:desc');
});

it('parks no older table on a plain arrival once the open view went away, even with a first view set', function (): void {
    $view = viewFor($this->user, ['state' => hotLeads()]);
    $default = viewFor($this->user, ['name' => 'By name', 'state' => new TableStateData(sort: 'name:desc')]);
    sortTableTo('name:asc');
    orderViews([$default->getKey()]);
    openView($view->getKey());

    resolve(DeleteSavedView::class)->execute($this->user, $view);

    expect(plainArrival()->inertiaProps('views.active'))->toBe($default->getKey())
        ->and(preferenceRow()->own_state->sort)->toBe('created_at:desc');

    openView(SavedView::BUILT_IN_LIST_LINK);

    expect(shownTable()['sort'])->toBe('created_at:desc');
});

it('does not bring back an older own table on a second return to the built-in list', function (): void {
    $view = viewFor($this->user, ['state' => hotLeads()]);
    sortTableTo('name:asc');
    openView($view->getKey());
    openView(SavedView::BUILT_IN_LIST_LINK);
    sortTableTo('name:desc');

    openView(SavedView::BUILT_IN_LIST_LINK);

    expect(shownTable()['sort'])->toBe('name:desc')
        ->and(preferenceRow()->own_state)->toBeNull();
});

it('writes nothing and warns of nothing when a link names the built-in list and no view is open', function (): void {
    sortTableTo('name:asc');
    $updatedAt = preferenceRow()->updated_at;
    $this->travelTo(now()->addHour());

    openView(SavedView::BUILT_IN_LIST_LINK)->assertInertiaFlashMissing('toast');

    expect(shownTable()['sort'])->toBe('name:asc')
        ->and(preferenceRow()->updated_at)->toEqual($updatedAt);
});

it('opens the built-in list from a link and leaves the open view behind', function (): void {
    $view = viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'name' => 'Open pipeline', 'state' => hotLeads()]);
    openView($view->getKey(), 'opportunities');

    $this->get(tableListUrl('opportunities', ['view' => SavedView::BUILT_IN_LIST_LINK]))->assertOk()->assertInertiaFlashMissing('toast');

    expect(activeView('opportunities'))->toBe('list')
        ->and(viewLabels('opportunities')['list'])->toBe('All opportunities')
        ->and(preferenceRow()->active_view_id)->toBeNull();
});

it('warns that a view named in the link is unavailable, and opens nothing and writes nothing', function (string $which): void {
    $stranger = User::factory()->withWorkspace()->create();
    $id = match ($which) {
        'another workspace' => SavedView::factory()->for($stranger)->for($stranger->currentWorkspace)->create()->getKey(),
        'another member\'s view' => viewFor(savedViewMember(WorkspaceRole::Member))->getKey(),
        'another record type' => viewFor($this->user, ['entity' => CrmEntity::People])->getKey(),
        'a view that does not exist' => '01JZZZZZZZZZZZZZZZZZZZZZZZ',
        'a random string' => 'not-a-view',
    };

    openView($id)->assertInertiaFlash('toast.title', 'That view is no longer available.');

    expect(preferenceRow())->toBeNull()
        ->and(activeView())->toBe('list');
})->with(['another workspace', 'another member\'s view', 'another record type', 'a view that does not exist', 'a random string']);

it('writes nothing when a link names the view that is already open and unchanged', function (): void {
    $view = viewFor($this->user, ['state' => hotLeads()]);
    sortTableTo('name:asc');
    openView($view->getKey());
    $updatedAt = preferenceRow()->updated_at;
    $this->travelTo(now()->addHour());

    openView($view->getKey());

    expect(activeView())->toBe($view->getKey())
        ->and(preferenceRow()->updated_at)->toEqual($updatedAt);
});

it('opens a link to a view the member already changed on the view as changed', function (): void {
    $view = viewFor($this->user, ['state' => hotLeads()]);
    openView($view->getKey());
    sortTableTo('name:asc', $view);

    openView($view->getKey());

    expect(shownTable()['sort'])->toBe('name:asc')
        ->and($view->refresh()->state->sort)->toBe('name:asc');
});

it('writes nothing when a list opens without a link', function (): void {
    $view = viewFor($this->user, ['state' => hotLeads()]);
    sortTableTo('name:asc');
    openView($view->getKey());
    $updatedAt = preferenceRow()->updated_at;
    $this->travelTo(now()->addHour());

    viewsPage();
    plainArrival();

    expect(preferenceRow()->own_state->sort)->toBe('name:asc')
        ->and(preferenceRow()->updated_at)->toEqual($updatedAt);
});
