<?php

declare(strict_types=1);

use App\Actions\Views\CreateSavedView;
use App\Actions\Views\DeleteSavedView;
use App\Actions\Views\ReorderBoardStages;
use App\Actions\Views\ReorderViews;
use App\Actions\Views\SaveBoardState;
use App\Actions\Views\UpdateSavedView;
use App\Data\BoardStateData;
use App\Enums\BoardCardSize;
use App\Enums\CrmEntity;
use App\Enums\SavedViewType;
use App\Enums\WorkspaceRole;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Models\User;
use App\Policies\SavedViewPolicy;
use App\Web\Boards\Controllers\BoardColumnOrderController;
use App\Web\Boards\Controllers\BoardController;
use App\Web\Boards\Controllers\BoardPageController;
use App\Web\Boards\Controllers\BoardViewController;
use App\Web\Boards\Support\RequestedBoard;
use App\Web\Records\Controllers\RecordPageController;
use App\Web\Records\Controllers\RecordTableViewController;
use App\Web\Records\Controllers\RecordTableViewOrderController;
use App\Web\Records\Presenters\RecordViewEntries;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(
    RecordPageController::class,
    RecordTableViewController::class,
    RecordTableViewOrderController::class,
    RecordViewEntries::class,
    BoardPageController::class,
    BoardController::class,
    BoardViewController::class,
    BoardColumnOrderController::class,
    RequestedBoard::class,
    SavedViewPolicy::class,
    CreateSavedView::class,
    UpdateSavedView::class,
    ReorderViews::class,
    ReorderBoardStages::class,
    SaveBoardState::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
});

function orderFor(CrmEntity $entity): ?array
{
    return TablePreference::query()->withoutGlobalScopes()->where('entity', $entity)->value('view_order');
}

function boardViewFor(User $owner, array $attributes = []): SavedView
{
    return viewFor($owner, ['entity' => CrmEntity::Opportunity, 'type' => SavedViewType::Board, 'state' => new BoardStateData(grouping: 'company'), ...$attributes]);
}

function boardViewFirst(): SavedView
{
    $view = boardViewFor(test()->user);
    resolve(ReorderViews::class)->execute(test()->user, test()->workspace, CrmEntity::Opportunity, [$view->getKey(), 'list', 'board']);

    return $view;
}

function makeOpportunityBoardInaccessible(): void
{
    test()->switchedOffFields = CustomAttribute::query()->forEntity(Opportunity::class)->where('active', true)->pluck('id')->all();
    CustomAttribute::query()->whereKey(test()->switchedOffFields)->update(['active' => false]);
    Once::flush();
}

function makeOpportunityBoardAccessible(): void
{
    CustomAttribute::query()->whereKey(test()->switchedOffFields)->update(['active' => true]);
    Once::flush();
}

function opportunityStageOptionIds(): array
{
    $field = CustomAttribute::query()->forEntity(Opportunity::class)->where('code', CrmEntity::Opportunity->boardFieldCode())->firstOrFail();

    return CustomAttributeOption::query()->withoutGlobalScopes()->where('custom_attribute_id', $field->getKey())->orderBy('sort_order')->pluck('id')->map(strval(...))->all();
}

/** @return array<string, string> */
function boardNameRule(string $value): array
{
    return ['field' => 'name', 'condition' => 'contains', 'value' => $value];
}

function boardFiltersFor(string $value): array
{
    return ['conditions' => ['match' => 'all', 'rules' => [boardNameRule($value)]], 'trashed' => ['value' => null]];
}

function boardViewStoreWrites(callable $callback): int
{
    $writes = 0;
    DB::listen(function (QueryExecuted $query) use (&$writes): void {
        if (preg_match('/^(update|insert into) "(saved_views|table_preferences)"/', $query->sql) === 1) {
            $writes++;
        }
    });
    $callback();

    return $writes;
}

function plainBoardState(BoardStateData $state): TablePreference
{
    return TablePreference::factory()->create([
        'user_id' => test()->user->getKey(),
        'workspace_id' => test()->workspace->getKey(),
        'entity' => CrmEntity::Opportunity,
        'board_state' => $state,
    ]);
}

function deleteSavedViewAfterNextRead(SavedView $view): void
{
    $done = false;

    DB::listen(function (QueryExecuted $query) use (&$done, $view): void {
        if ($done || ! str_starts_with($query->sql, 'select') || ! str_contains($query->sql, '"saved_views"')) {
            return;
        }

        $done = true;
        DB::table('saved_views')->where('id', $view->getKey())->delete();
    });
}

function boardUrl(array $query = []): string
{
    return tableBaseUrl('opportunities').'/board'.($query === [] ? '' : '?'.http_build_query($query));
}

/**
 * @return array<string, mixed>
 */
function boardPage(array $query = []): array
{
    return test()->get(boardUrl($query))->assertOk()->inertiaProps();
}

/**
 * @return list<string>
 */
function boardCardTitles(array $query = []): array
{
    return collect(boardPage($query)['cards']['cards'])->pluck('title')->sort()->values()->all();
}

/**
 * @return list<string>
 */
function boardStageIds(array $query = []): array
{
    return collect(boardPage($query)['board']['columns'])->where('isNoValue', false)->pluck('id')->map(strval(...))->all();
}

/**
 * @param  array<string, mixed>  $state
 */
function changeBoard(string $path, array $data = [], array $state = [], string $method = 'put'): TestResponse
{
    return test()->{$method}(boardUrl().$path, ['state' => tableState($state), ...$data]);
}

/**
 * @return array<string, string>
 */
function entryLabels(string $url): array
{
    return array_column(test()->get($url)->assertOk()->inertiaProps('views.entries'), 'label', 'key');
}

it('lists the pipeline before the table for opportunities and the table first elsewhere when nothing is ordered', function (): void {
    viewFor($this->user, ['name' => 'Alpha']);
    viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'name' => 'Open']);

    expect(array_values(entryLabels(boardUrl())))->toBe(['Pipeline', 'All opportunities', 'Open'])
        ->and(array_values(entryLabels(tableListUrl('companies'))))->toBe(['All companies', 'Alpha'])
        ->and(array_values(entryLabels(tableListUrl('tasks'))))->toBe(['All tasks', 'Board']);
});

it('stores the order the member gives and keeps it apart from another member', function (): void {
    $first = viewFor($this->user, ['name' => 'First']);
    $second = viewFor($this->user, ['name' => 'Second']);

    $this->put(tableBaseUrl('companies').'/views/order', ['order' => [$second->getKey(), 'list', $first->getKey()]])->assertRedirect();

    expect(orderFor(CrmEntity::Company))->toBe([$second->getKey(), 'list', $first->getKey()]);

    $member = savedViewMember(WorkspaceRole::Member);
    $this->actingAs($member);

    expect(entryLabels(tableListUrl('companies')))->toBe(['list' => 'All companies'])
        ->and(orderFor(CrmEntity::Company))->toBe([$second->getKey(), 'list', $first->getKey()])
        ->and(TablePreference::query()->withoutGlobalScopes()->whereBelongsTo($member)->count())->toBe(0);
});

it('refuses an order that holds a view the member may not use', function (string $case): void {
    $stranger = User::factory()->withWorkspace()->create();
    $own = viewFor($this->user, ['name' => 'Mine']);
    $keys = match ($case) {
        'another member' => viewFor(savedViewMember(WorkspaceRole::Member), ['name' => 'Theirs'])->getKey(),
        'another workspace' => SavedView::factory()->for($stranger)->for($stranger->currentWorkspace)->create()->getKey(),
        'another entity' => viewFor($this->user, ['entity' => CrmEntity::People])->getKey(),
        'a page the entity lacks' => 'cards',
        'an unknown key' => 'nonsense',
    };

    expect(fn () => resolve(ReorderViews::class)->execute($this->user, $this->workspace, CrmEntity::Company, [$own->getKey(), $keys]))
        ->toThrow(HttpException::class)
        ->and(orderFor(CrmEntity::Company))->toBeNull();
})->with(['another member', 'another workspace', 'another entity', 'a page the entity lacks', 'an unknown key']);

it('refuses to order views for a workspace the member does not belong to', function (): void {
    $stranger = User::factory()->withWorkspace()->create();

    expect(fn () => resolve(ReorderViews::class)->execute($this->user, $stranger->currentWorkspace, CrmEntity::Company, ['list']))
        ->toThrow(HttpException::class);
});

it('drops a deleted view from the order and appends a new one at the end', function (): void {
    $gone = viewFor($this->user, ['name' => 'Gone']);
    $kept = viewFor($this->user, ['name' => 'Kept']);
    $this->put(tableBaseUrl('companies').'/views/order', ['order' => [$gone->getKey(), $kept->getKey(), 'list']])->assertRedirect();
    resolve(DeleteSavedView::class)->execute($this->user, $gone);
    viewFor($this->user, ['name' => 'Fresh']);

    expect(array_values(entryLabels(tableListUrl('companies'))))->toBe(['Kept', 'All companies', 'Fresh']);
});

it('opens the board from the opportunities list when the board is first and the list when it is not', function (): void {
    $this->get(tableBaseUrl('opportunities'))->assertRedirect(boardUrl());

    $this->put(tableBaseUrl('opportunities').'/views/order', ['order' => ['list', 'board']])->assertRedirect();

    $this->get(tableBaseUrl('opportunities'))->assertOk()->assertInertia(fn ($page) => $page->component('Records/Index'));
});

it('opens a list view named in the link on the list and never sends it to the board', function (): void {
    $view = viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'name' => 'Open']);

    $this->get(tableListUrl('opportunities', ['view' => $view->getKey()]))->assertRedirect(tableBaseUrl('opportunities'));
    $this->get(tableBaseUrl('opportunities'))->assertOk();

    expect($this->get(tableListUrl('opportunities'))->inertiaProps('views.active'))->toBe($view->getKey());
});

it('opens the first view on the list when it is a saved one and does not send the member to the board', function (): void {
    $view = viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'name' => 'Open', 'state' => hotLeads()]);
    $this->put(tableBaseUrl('opportunities').'/views/order', ['order' => [$view->getKey()]])->assertRedirect();

    $arrival = $this->get(tableBaseUrl('opportunities'))->assertOk();

    expect($arrival->inertiaProps('views.active'))->toBe($view->getKey())
        ->and($arrival->inertiaProps('table.sort'))->toBe('created_at:desc');
});

it('leaves a link that carries any query parameter on the page it names', function (string $records, array $query): void {
    $this->put(tableBaseUrl($records).'/views/order', ['order' => ['board', 'list']])->assertRedirect();

    $this->get(tableBaseUrl($records).'?'.http_build_query($query))->assertOk()->assertInertia(fn ($page) => $page->component('Records/Index'));
})->with([
    'export' => ['opportunities', ['action' => 'export']],
    'filters' => ['opportunities', ['filters' => ['conditions' => ['match' => 'all']]]],
    'task' => ['tasks', ['task' => '01k0000000000000000000000z']],
    'assigned to me' => ['tasks', ['filters' => ['assigned_to_me' => ['isActive' => true]]]],
]);

it('serves the opportunities list for an empty view parameter and sends a bare visit to the board', function (): void {
    $this->followingRedirects()->get(tableBaseUrl('opportunities').'?view=')->assertOk()->assertInertia(fn ($page) => $page->component('Records/Index'));
    $this->get(tableBaseUrl('opportunities'))->assertRedirect(boardUrl());
});

it('opens notes on the cards, and on the list when the list or a saved view comes first', function (): void {
    $notes = tableBaseUrl('notes');
    $this->get($notes)->assertOk();

    $this->put("{$notes}/views/order", ['order' => ['list', 'cards']])->assertRedirect();
    $this->get($notes)->assertRedirect(tableListUrl('notes', []));
    $this->get("{$notes}?view=cards")->assertOk();

    $this->put("{$notes}/views/order", ['order' => ['cards', 'list']])->assertRedirect();
    $this->get($notes)->assertOk();

    $view = viewFor($this->user, ['entity' => CrmEntity::Note, 'name' => 'Pinned']);
    $this->put("{$notes}/views/order", ['order' => [$view->getKey(), 'cards', 'list']])->assertRedirect();
    $this->get($notes)->assertRedirect(tableListUrl('notes', []));
});

it('leaves a note edit link on the cards page when the list is first', function (): void {
    $note = Note::factory()->recycle([$this->user, $this->workspace])->create();
    $this->put(tableBaseUrl('notes').'/views/order', ['order' => ['list', 'cards']])->assertRedirect();

    $this->get(tableBaseUrl('notes').'?'.http_build_query(['note' => $note->getKey()]))->assertOk();
});

it('links the cards from the list with the cards named in the address', function (): void {
    $entries = collect($this->get(tableListUrl('notes'))->assertOk()->inertiaProps('views.entries'))->keyBy('key');

    expect($entries['cards']['url'])->toBe(route('app.notes.index', ['workspace' => $this->workspace, 'view' => 'cards']))
        ->and($entries['list']['url'])->toBe(route('app.notes.list', ['workspace' => $this->workspace, 'view' => SavedView::BUILT_IN_LIST_LINK]));
});

it('points the sidebar at the index whatever page the member opened last', function (string $records): void {
    $links = $this->get(tableBaseUrl($records).'/board')->assertOk()->inertiaProps('frame.navigation');

    expect(collect($links)->where('isActive', true)->pluck('url')->all())->toBe([tableBaseUrl($records)]);
})->with(['opportunities', 'tasks']);

it('stores a board view typed by the state it is given', function (): void {
    $state = new BoardStateData(stageOrder: ['b', 'a'], filters: ['conditions' => ['match' => 'all', 'rules' => []]], grouping: 'company');

    $view = resolve(CreateSavedView::class)->execute($this->user, $this->workspace, CrmEntity::Opportunity, 'Pipeline by company', $state);

    expect($view->fresh()->type)->toBe(SavedViewType::Board)
        ->and($view->fresh()->state)->toBeInstanceOf(BoardStateData::class)
        ->and($view->fresh()->boardState()->grouping)->toBe('company')
        ->and(fn () => $view->fresh()->tableState())->toThrow(LogicException::class);
});

it('refuses a state of the other type on a view', function (): void {
    $view = viewFor($this->user);

    expect(fn () => resolve(UpdateSavedView::class)->execute($this->user, $view, ['state' => new BoardStateData]))
        ->toThrow(HttpException::class);
});

it('writes a board state to the member\'s own view and to nobody else\'s', function (): void {
    $mine = viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'type' => SavedViewType::Board, 'state' => new BoardStateData(grouping: 'company')]);
    $other = savedViewMember(WorkspaceRole::Member);
    $theirs = viewFor($other, ['entity' => CrmEntity::Opportunity, 'type' => SavedViewType::Board, 'state' => new BoardStateData]);
    $filters = ['conditions' => ['match' => 'all', 'rules' => []]];

    $saved = resolve(SaveBoardState::class)->execute($this->user, $this->workspace, CrmEntity::Opportunity, ['filters' => $filters], $mine);

    expect($saved->grouping)->toBe('company')
        ->and($mine->fresh()->boardState()->grouping)->toBe('company')
        ->and($mine->fresh()->boardState()->filters)->toEqual($filters)
        ->and(fn () => resolve(SaveBoardState::class)->execute($this->user, $this->workspace, CrmEntity::Opportunity, ['grouping' => null], $theirs))->toThrow(HttpException::class)
        ->and($theirs->fresh()->boardState()->grouping)->toBeNull()
        ->and(fn () => resolve(SaveBoardState::class)->execute($this->user, $this->workspace, CrmEntity::Company, ['grouping' => null]))->toThrow(HttpException::class);
});

it('refuses a board state the member may not write', function (string $case): void {
    $mine = viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'type' => SavedViewType::Board, 'state' => new BoardStateData(grouping: 'company')]);
    $stranger = User::factory()->withWorkspace()->create();
    $changes = ['grouping' => 'assignee'];

    [$user, $view] = match ($case) {
        'non member' => [$stranger, $mine],
        'view of another entity' => [$this->user, viewFor($this->user, ['entity' => CrmEntity::Task, 'type' => SavedViewType::Board, 'state' => new BoardStateData(grouping: 'company')])],
        'view of another workspace' => [$this->user, SavedView::factory()->for($this->user)->for($stranger->currentWorkspace)->create(['entity' => CrmEntity::Opportunity, 'type' => SavedViewType::Board, 'state' => new BoardStateData(grouping: 'company')])],
        'table view' => [$this->user, viewFor($this->user, ['entity' => CrmEntity::Opportunity])],
        'unknown key' => [$this->user, $mine],
    };

    if ($case === 'unknown key') {
        $changes = ['stageOrder' => []];
    }

    expect(fn () => resolve(SaveBoardState::class)->execute($user, $this->workspace, CrmEntity::Opportunity, $changes, $view))
        ->toThrow(HttpException::class);

    expect($view->fresh()->state->toArray())->toEqual($view->state->toArray())
        ->and($mine->fresh()->boardState()->grouping)->toBe('company')
        ->and(TablePreference::query()->withoutGlobalScopes()->count())->toBe(0);
})->with(['non member', 'view of another entity', 'view of another workspace', 'table view', 'unknown key']);

it('refuses a board state for an entity without a board', function (): void {
    expect(fn () => resolve(CreateSavedView::class)->execute($this->user, $this->workspace, CrmEntity::Company, 'Pipeline', new BoardStateData))
        ->toThrow(HttpException::class);

    expect(SavedView::query()->count())->toBe(0);

    $company = viewFor($this->user, ['type' => SavedViewType::Board, 'state' => new BoardStateData]);
    expect(fn () => resolve(UpdateSavedView::class)->execute($this->user, $company, ['state' => new BoardStateData(grouping: 'company')]))
        ->toThrow(HttpException::class);

    expect($company->fresh()->boardState()->grouping)->toBeNull();
});

it('merges a closure change under the lock and refuses an unknown key from it', function (): void {
    $view = boardViewFor($this->user, ['state' => new BoardStateData(hiddenColumns: ['a'])]);
    $save = fn (Closure $changes): BoardStateData => resolve(SaveBoardState::class)->execute($this->user, $this->workspace, CrmEntity::Opportunity, $changes, $view);

    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query->sql;
    });
    $lockedBeforeClosure = null;

    $state = $save(function (BoardStateData $stored) use (&$queries, &$lockedBeforeClosure): array {
        $lockedBeforeClosure = array_any($queries, fn (string $sql): bool => preg_match('/^select .* from "saved_views" .* for update/', $sql) === 1);

        return ['hidden_columns' => [...$stored->hiddenColumns, 'x']];
    });

    expect($lockedBeforeClosure)->toBeTrue()
        ->and($state->hiddenColumns)->toBe(['a', 'x'])
        ->and($view->refresh()->boardState()->hiddenColumns)->toBe(['a', 'x'])
        ->and(fn (): BoardStateData => $save(fn (BoardStateData $stored): array => ['bogus' => 1]))->toThrow(HttpException::class, '', 422);
});

it('never applies a board view to the list, also when it is first in the order', function (): void {
    $view = boardViewFirst();
    $view->update(['state' => new BoardStateData(filters: boardFiltersFor('zzz'))]);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();
    putTableState('opportunities', ['sort' => 'created_at:desc'])->assertRedirect();
    $before = preferenceRow();
    $this->travelTo(now()->addHour());

    $list = $this->get(tableListUrl('opportunities'))->assertOk();

    expect($list->inertiaProps('views.active'))->toBe('list')
        ->and(collect($list->inertiaProps('rows.data'))->pluck('id')->all())->toBe([$opportunity->getKey()])
        ->and(preferenceRow()->updated_at)->toEqual($before->updated_at)
        ->and(preferenceRow()->active_view_id)->toBeNull()
        ->and(preferenceRow()->state->hash())->toBe($before->state->hash());
});

it('lists a board view with a link to the board, and the list views and the built-in list with a link to the list', function (): void {
    $view = boardViewFor($this->user, ['name' => 'By company']);
    $table = viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'name' => 'Open opportunities']);
    viewFor($this->user, ['entity' => CrmEntity::Company, 'name' => 'Company only']);

    foreach ([tableListUrl('opportunities'), boardUrl()] as $url) {
        $entries = collect($this->get($url)->assertOk()->inertiaProps('views.entries'))->keyBy('key');

        expect($entries->keys()->all())->toBe(['board', 'list', $view->getKey(), $table->getKey()])
            ->and($entries[$view->getKey()])->toMatchArray(['layout' => 'board', 'url' => boardUrl(['view' => $view->getKey()])])
            ->and($entries[$table->getKey()])->toMatchArray(['layout' => 'list', 'url' => tableBaseUrl('opportunities').'?view='.$table->getKey()])
            ->and($entries['list'])->toMatchArray(['label' => 'All opportunities', 'url' => tableBaseUrl('opportunities').'?view='.SavedView::BUILT_IN_LIST_LINK])
            ->and($entries['board'])->toMatchArray(['label' => 'Pipeline', 'layout' => 'board']);
    }

    expect(boardPage()['views']['active'])->toBe('board');
});

it('lists the board, the list and the views in the member\'s order on the board', function (): void {
    $alpha = viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'name' => 'Alpha']);
    viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'name' => 'Beta']);

    expect(array_values(entryLabels(boardUrl())))->toBe(['Pipeline', 'All opportunities', 'Alpha', 'Beta']);

    $this->put(tableBaseUrl('opportunities').'/views/order', ['order' => [$alpha->getKey()]])->assertRedirect();

    expect(array_values(entryLabels(boardUrl())))->toBe(['Alpha', 'Pipeline', 'All opportunities', 'Beta']);
});

it('offers no board views while the board page is not accessible', function (): void {
    $view = boardViewFirst();
    makeOpportunityBoardInaccessible();

    expect(entryLabels(tableListUrl('opportunities')))->not->toHaveKey($view->getKey());
    $this->get(tableBaseUrl('opportunities'))->assertOk();
});

it('keeps a hidden board view in place when the visible rows are reordered', function (): void {
    $view = boardViewFirst();
    $table = viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'name' => 'Open opportunities']);
    makeOpportunityBoardInaccessible();

    $this->put(tableBaseUrl('opportunities').'/views/order', ['order' => [$table->getKey(), 'list']])->assertRedirect();
    makeOpportunityBoardAccessible();

    expect(orderFor(CrmEntity::Opportunity))->toBe([$view->getKey(), $table->getKey(), 'board', 'list']);
});

it('saves the current board as a view with its filters, sort, lanes and stage order and opens it', function (): void {
    $order = array_reverse(opportunityStageOptionIds());
    changeBoard('/columns/order', ['order' => $order])->assertRedirect();

    $created = changeBoard('/views', ['name' => 'Big opportunities', 'type' => 'board'], ['rules' => [boardNameRule('Keep')], 'sort' => 'created_at:desc', 'grouping' => 'company'], 'post');

    $view = SavedView::query()->withoutGlobalScopes()->sole();
    $state = $view->boardState();
    $created->assertRedirect(boardUrl(['view' => $view->getKey()]))->assertInertiaFlash('toast.title', '"Big opportunities" saved as a new view');

    expect($view->type)->toBe(SavedViewType::Board)
        ->and($state->filters['conditions']['rules'][0]['value'])->toBe('Keep')
        ->and($state->sort)->toBe('created_at:desc')
        ->and($state->grouping)->toBe('company')
        ->and($state->stageOrder)->toBe($order)
        ->and(boardPage(['view' => $view->getKey()])['views']['active'])->toBe($view->getKey());
});

it('carries every stored setting of the board into the view it creates', function (): void {
    plainBoardState(new BoardStateData(stageOrder: array_reverse(opportunityStageOptionIds()), cardAttributes: ['company'], collapsedColumns: ['a'], columnsCollapsed: true, cardSize: BoardCardSize::Compact));

    changeBoard('/views', ['name' => 'Dense', 'type' => 'board'], method: 'post')->assertRedirect();

    $state = SavedView::query()->withoutGlobalScopes()->sole()->boardState();
    expect($state->stageOrder)->toBe(array_reverse(opportunityStageOptionIds()))
        ->and($state->cardAttributes)->toBe(['company'])
        ->and($state->collapsedColumns)->toBe(['a'])
        ->and($state->columnsCollapsed)->toBeTrue()
        ->and($state->cardSize)->toBe(BoardCardSize::Compact);
});

it('writes nothing to the plain board when a view is created from it', function (): void {
    $preference = plainBoardState(new BoardStateData(sort: 'name:asc'));
    $updatedAt = $preference->updated_at;
    $this->travelTo(now()->addHour());

    $writes = boardViewStoreWrites(fn () => changeBoard('/views', ['name' => 'Copy', 'type' => 'board'], ['sort' => 'name:asc'], 'post')->assertRedirect());

    expect($writes)->toBe(1)
        ->and($preference->refresh()->updated_at)->toEqual($updatedAt)
        ->and($preference->board_state->sort)->toBe('name:asc');
});

it('refuses the same name for a board view and a list view of one member', function (): void {
    viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'name' => 'Big opportunities']);

    changeBoard('/views', ['name' => 'big OPPORTUNITIES', 'type' => 'board'], method: 'post')->assertSessionHasErrors('name');

    expect(SavedView::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('opens a board view from its link over the filters and lanes in the address, and writes nothing', function (): void {
    $staged = ['custom_attributes' => ['stage' => opportunityStageOptionIds()[0]]];
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Keep me', ...$staged]);
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Drop me', ...$staged]);
    $view = boardViewFor($this->user, ['state' => new BoardStateData(filters: boardFiltersFor('Keep'))]);
    $updatedAt = $view->updated_at;
    $this->travelTo(now()->addHour());
    $query = ['view' => $view->getKey(), 'groupBy' => 'company', 'filters' => ['conditions' => ['match' => 'all', 'rules' => [boardNameRule('Drop')]]]];

    $writes = boardViewStoreWrites(function () use ($query): void {
        $page = boardPage($query);

        expect($page['views']['active'])->toBe($query['view'])
            ->and($page['board']['grouping'])->toBeNull()
            ->and($page['table']['rules'][0]['value'])->toBe('Keep');
    });

    expect($writes)->toBe(0)
        ->and(boardCardTitles($query))->toBe(['Keep me'])
        ->and($view->refresh()->updated_at)->toEqual($updatedAt)
        ->and(preferenceRow())->toBeNull();
});

it('lists the stages in the order a board view stores', function (): void {
    $order = array_reverse(opportunityStageOptionIds());
    $view = boardViewFor($this->user, ['state' => new BoardStateData(stageOrder: $order)]);

    expect(boardStageIds(['view' => $view->getKey()]))->toBe($order)
        ->and(boardStageIds())->toBe(opportunityStageOptionIds());
});

it('stores a change on the open board view and leaves the plain board alone', function (): void {
    $plain = plainBoardState(new BoardStateData(sort: 'name:asc'));
    $seed = $plain->board_state->hash();
    $view = boardViewFor($this->user);
    $this->travelTo(now()->addHour());

    changeBoard('', ['view' => $view->getKey()], ['grouping' => null])->assertRedirect(boardUrl(['view' => $view->getKey()]));

    expect($view->refresh()->boardState()->grouping)->toBeNull()
        ->and($plain->refresh()->board_state->hash())->toBe($seed)
        ->and($plain->updated_at)->toEqual($plain->created_at);
});

it('stores a change on the plain board and leaves a board view alone when none is open', function (): void {
    $view = boardViewFor($this->user);
    $updatedAt = $view->updated_at;
    $this->travelTo(now()->addHour());

    changeBoard('', [], ['grouping' => 'company', 'rules' => [boardNameRule('a')]])->assertRedirect();

    expect($view->refresh()->updated_at)->toEqual($updatedAt)
        ->and(preferenceRow()->board_state->grouping)->toBe('company')
        ->and(preferenceRow()->board_state->filters['conditions']['rules'][0]['value'])->toBe('a');
});

it('reorders stages inside a view without touching the member\'s own order, and the reverse', function (): void {
    $reversed = array_reverse(opportunityStageOptionIds());
    $view = boardViewFor($this->user);

    changeBoard('/columns/order', ['view' => $view->getKey(), 'order' => $reversed], ['grouping' => 'company'])->assertRedirect();

    expect($view->refresh()->boardState()->stageOrder)->toBe($reversed)
        ->and(preferenceRow())->toBeNull();

    $other = boardViewFor($this->user, ['name' => 'Other']);
    changeBoard('/columns/order', ['order' => $reversed])->assertRedirect();

    expect(preferenceRow()->board_state->stageOrder)->toBe($reversed)
        ->and($other->refresh()->boardState()->stageOrder)->toBe([]);
});

it('keeps a view\'s filters when its stages are reordered and its stage order when a filter changes', function (string $first): void {
    $reversed = array_reverse(opportunityStageOptionIds());
    $view = boardViewFor($this->user, ['state' => new BoardStateData(grouping: 'company')]);
    $steps = [
        'reorder' => fn () => changeBoard('/columns/order', ['view' => $view->getKey(), 'order' => $reversed], ['grouping' => 'company', 'rules' => $first === 'filter' ? [boardNameRule('Keep')] : []])->assertRedirect(),
        'filter' => fn () => changeBoard('', ['view' => $view->getKey()], ['grouping' => 'company', 'rules' => [boardNameRule('Keep')]])->assertRedirect(),
    ];

    $steps[$first]();
    $steps[$first === 'reorder' ? 'filter' : 'reorder']();

    $state = $view->refresh()->boardState();

    expect($state->stageOrder)->toBe($reversed)
        ->and($state->filters['conditions']['rules'][0]['value'])->toBe('Keep')
        ->and($state->grouping)->toBe('company')
        ->and(preferenceRow())->toBeNull();
})->with(['reorder first' => 'reorder', 'filter first' => 'filter']);

it('refuses a board view that is not the member\'s at every entry point and writes nothing to it', function (string $case): void {
    $stranger = User::factory()->withWorkspace()->create();
    $theirs = match ($case) {
        'another member' => boardViewFor(savedViewMember(WorkspaceRole::Member), ['name' => 'Theirs']),
        'another workspace' => SavedView::factory()->for($stranger)->for($stranger->currentWorkspace)->create(['entity' => CrmEntity::Opportunity, 'type' => SavedViewType::Board, 'state' => new BoardStateData(grouping: 'company')]),
        'another record type' => viewFor($this->user, ['type' => SavedViewType::Board, 'state' => new BoardStateData(grouping: 'company')]),
        'unknown' => null,
    };
    $id = $theirs?->getKey() ?? '01JZZZZZZZZZZZZZZZZZZZZZZZ';
    $before = $theirs?->updated_at;
    $this->travelTo(now()->addHour());

    $this->get(boardUrl(['view' => $id, 'filters' => ['conditions' => ['match' => 'all', 'rules' => [boardNameRule('Keep')]]]]))
        ->assertRedirect(boardUrl())
        ->assertInertiaFlash('toast.title', 'That view is no longer available.');
    changeBoard('', ['view' => $id], ['rules' => [boardNameRule('Drop')], 'grouping' => null])
        ->assertRedirect(boardUrl())
        ->assertInertiaFlash('toast.title', 'That view is no longer available.');
    changeBoard('/columns/order', ['view' => $id, 'order' => array_reverse(opportunityStageOptionIds())])
        ->assertRedirect(boardUrl())
        ->assertInertiaFlash('toast.title', 'That view is no longer available.');

    expect(preferenceRow())->toBeNull()
        ->and(boardPage()['views']['active'])->toBe('board');

    changeBoard('', [], ['rules' => [boardNameRule('Drop')]])->assertRedirect();

    expect(preferenceRow()->board_state->filters['conditions']['rules'][0]['value'])->toBe('Drop');

    if ($theirs instanceof SavedView) {
        $theirs->refresh();

        expect($theirs->updated_at)->toEqual($before)
            ->and($theirs->boardState()->filters)->toBe([])
            ->and($theirs->boardState()->stageOrder)->toBe([])
            ->and($theirs->boardState()->grouping)->toBe('company');
    }
})->with(['another member', 'another workspace', 'another record type', 'unknown']);

it('ignores a built-in view key on the board', function (string $key): void {
    plainBoardState(new BoardStateData(grouping: 'company'));

    $response = $this->get(boardUrl(['view' => $key]))->assertOk()->assertInertiaFlashMissing('toast');

    expect($response->inertiaProps('views.active'))->toBe('board')
        ->and($response->inertiaProps('board.grouping'))->toBe('company');
})->with(['all', 'board', 'cards']);

it('switches between board views and back to the plain board without writing anything', function (): void {
    $plain = plainBoardState(new BoardStateData(sort: 'created_at:asc'));
    $first = boardViewFor($this->user, ['name' => 'First', 'state' => new BoardStateData(grouping: 'company', sort: 'created_at:desc')]);
    $second = boardViewFor($this->user, ['name' => 'Second', 'state' => new BoardStateData(sort: 'name:asc')]);
    $before = [$plain->updated_at, $first->updated_at, $second->updated_at];
    $this->travelTo(now()->addHour());

    $writes = boardViewStoreWrites(function () use ($first, $second): void {
        $opened = boardPage(['view' => $first->getKey()]);
        expect([$opened['views']['active'], $opened['board']['grouping'], $opened['table']['sort']])->toBe([$first->getKey(), 'company', 'created_at:desc']);

        $opened = boardPage(['view' => $second->getKey()]);
        expect([$opened['views']['active'], $opened['board']['grouping'], $opened['table']['sort']])->toBe([$second->getKey(), null, 'name:asc']);

        $opened = boardPage();
        expect([$opened['views']['active'], $opened['board']['grouping'], $opened['table']['sort']])->toBe(['board', null, 'created_at:asc']);
    });

    expect($writes)->toBe(0)
        ->and([$plain->refresh()->updated_at, $first->refresh()->updated_at, $second->refresh()->updated_at])->toEqual($before);
});

it('sends the member to the plain board as they left it when the open board view is deleted, and writes nothing to it', function (): void {
    $plain = plainBoardState(new BoardStateData(sort: 'name:asc'));
    $seed = $plain->board_state->hash();
    $view = boardViewFor($this->user, ['name' => 'Keepers', 'state' => new BoardStateData(filters: boardFiltersFor('Keep'), grouping: 'company')]);
    $this->travelTo(now()->addHour());

    $this->delete(tableBaseUrl('opportunities')."/views/{$view->getKey()}", ['layout' => 'board', 'view' => $view->getKey(), 'state' => tableState(['rules' => [boardNameRule('Keep')], 'grouping' => 'company'])])
        ->assertRedirect(boardUrl(['sort' => 'name:asc']))
        ->assertInertiaFlash('toast.title', '"Keepers" deleted');

    expect(SavedView::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and($plain->refresh()->board_state->hash())->toBe($seed)
        ->and($plain->updated_at)->toEqual($plain->created_at);
});

it('copies a board view from the board as a board view', function (): void {
    $view = boardViewFor($this->user, ['name' => 'Old name']);

    $this->post(tableBaseUrl('opportunities')."/views/{$view->getKey()}/copy", ['layout' => 'board', 'view' => $view->getKey()])->assertRedirect(boardUrl(['view' => $view->getKey()]));

    expect(SavedView::query()->withoutGlobalScopes()->pluck('type')->unique()->all())->toBe([SavedViewType::Board])
        ->and(SavedView::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('keeps the open board view when a list view is deleted from the board', function (): void {
    $open = boardViewFor($this->user, ['name' => 'Open one']);
    $table = viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'name' => 'Open opportunities']);
    $updatedAt = $open->updated_at;
    $this->travelTo(now()->addHour());

    $this->delete(tableBaseUrl('opportunities')."/views/{$table->getKey()}", ['layout' => 'board', 'view' => $open->getKey(), 'state' => tableState()])
        ->assertRedirect(boardUrl(['view' => $open->getKey()]));

    expect(SavedView::query()->withoutGlobalScopes()->whereKey($table->getKey())->exists())->toBeFalse()
        ->and($open->refresh()->updated_at)->toEqual($updatedAt);
});

it('creates a board view from the list with only its filters and sends the member to it', function (): void {
    $this->post(tableBaseUrl('opportunities').'/views', ['view' => null, 'type' => 'board', 'name' => 'Open pipeline', 'state' => tableState(['rules' => [boardNameRule('Keep')], 'sort' => 'name:asc', 'deleted' => 'included'])])
        ->assertRedirect(boardUrl(['view' => ($view = SavedView::query()->withoutGlobalScopes()->sole())->getKey()]));

    expect($view->type)->toBe(SavedViewType::Board)
        ->and($view->boardState()->filters['conditions']['rules'])->toHaveCount(1)
        ->and($view->boardState()->filters['trashed']['value'] ?? null)->toBeNull()
        ->and($view->boardState()->sort)->toBeNull()
        ->and($view->boardState()->grouping)->toBeNull()
        ->and($view->boardState()->stageOrder)->toBe([]);
});

it('creates a list view from the board with only its filters, and opens it with the default columns without writing it', function (): void {
    changeBoard('/views', ['name' => 'From board', 'type' => 'table'], ['rules' => [boardNameRule('Keep')], 'sort' => 'created_at:desc', 'grouping' => 'company'], 'post');
    $view = SavedView::query()->withoutGlobalScopes()->sole();
    $shown = fn (array $table): array => collect($table['columns'])->where('shown', true)->pluck('name')->all();
    $plain = $shown($this->get(tableListUrl('opportunities'))->inertiaProps('table'));

    expect($view->type)->toBe(SavedViewType::Table)
        ->and($view->tableState()->filters['conditions']['rules'])->toHaveCount(1)
        ->and($view->tableState()->sort)->toBeNull()
        ->and($view->tableState()->grouping)->toBeNull()
        ->and($view->tableState()->columns)->toBe([]);

    $writes = 0;
    DB::listen(function (QueryExecuted $query) use (&$writes): void {
        $writes += preg_match('/^(update|insert into) "saved_views"/', $query->sql);
    });
    $this->get(tableListUrl('opportunities', ['view' => $view->getKey()]))->assertRedirect();
    $table = $this->get(tableListUrl('opportunities'))->assertOk()->inertiaProps('table');

    expect($shown($table))->toBe($plain)
        ->and($plain)->not->toBe([])
        ->and($table['rules'])->toHaveCount(1)
        ->and($this->get(tableListUrl('opportunities'))->inertiaProps('views.active'))->toBe($view->getKey())
        ->and($writes)->toBe(0);
});

it('writes nothing to the page left or to the open view when the other type is created', function (string $from, bool $withView): void {
    $open = match (true) {
        ! $withView => null,
        $from === 'list' => viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'state' => hotLeads()]),
        default => boardViewFor($this->user),
    };
    $preference = TablePreference::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Opportunity,
        'board_state' => new BoardStateData(sort: 'name:asc'),
    ]);
    if ($open instanceof SavedView && $from === 'list') {
        $this->get(tableListUrl('opportunities', ['view' => $open->getKey()]))->assertRedirect();
    }
    $viewState = $open?->refresh()->getRawOriginal('state');
    $viewUpdatedAt = $open?->updated_at;
    $preferenceUpdatedAt = $preference->refresh()->updated_at;
    $this->travelTo(now()->addHour());

    $writes = boardViewStoreWrites(fn () => $from === 'list'
        ? $this->post(tableBaseUrl('opportunities').'/views', ['view' => $open?->getKey(), 'type' => 'board', 'name' => 'Elsewhere', 'state' => tableState()])->assertRedirect()
        : changeBoard('/views', ['view' => $open?->getKey(), 'name' => 'Elsewhere', 'type' => 'table'], method: 'post')->assertRedirect());

    expect($writes)->toBe(1)
        ->and($preference->refresh()->updated_at)->toEqual($preferenceUpdatedAt)
        ->and($preference->board_state->sort)->toBe('name:asc')
        ->and($preference->active_view_id)->toBe($from === 'list' ? $open?->getKey() : null);

    if ($open instanceof SavedView) {
        expect($open->refresh()->updated_at)->toEqual($viewUpdatedAt)
            ->and($open->getRawOriginal('state'))->toBe($viewState);
    }
})->with([
    'from the list' => ['list', false],
    'from the board' => ['board', false],
    'from a list view' => ['list', true],
    'from a board view' => ['board', true],
]);

it('refuses a view type the page does not offer', function (string $path, string $type): void {
    $this->post(tableBaseUrl('opportunities').$path, ['view' => null, 'type' => $type, 'name' => 'Nope', 'state' => tableState()])->assertSessionHasErrors('type');

    expect(SavedView::query()->withoutGlobalScopes()->count())->toBe(0);
})->with([
    'cards on the list' => ['/views', 'cards'],
    'nonsense on the board' => ['/board/views', 'nonsense'],
]);

it('creates no board view for a record type without a board', function (): void {
    $this->post(tableBaseUrl('companies').'/views', ['view' => null, 'type' => 'board', 'name' => 'Plain', 'state' => tableState()]);

    expect(SavedView::query()->withoutGlobalScopes()->where('type', SavedViewType::Board)->count())->toBe(0);
});

it('sends the member to the plain board with a warning when the open view was deleted elsewhere, and writes nothing', function (): void {
    $view = boardViewFor($this->user, ['state' => new BoardStateData(filters: boardFiltersFor('Keep'), grouping: 'company')]);
    $view->delete();
    $this->travelTo(now()->addHour());

    $writes = boardViewStoreWrites(fn () => $this->get(boardUrl(['view' => $view->getKey()]))->assertRedirect(boardUrl())->assertInertiaFlash('toast.title', 'That view is no longer available.'));

    expect($writes)->toBe(0)
        ->and(preferenceRow())->toBeNull()
        ->and(boardStageIds())->toBe(opportunityStageOptionIds());
});

it('treats a board view deleted while a change is saved as gone and writes nothing', function (string $path): void {
    $view = boardViewFor($this->user);
    deleteSavedViewAfterNextRead($view);

    changeBoard($path, ['view' => $view->getKey(), 'order' => array_reverse(opportunityStageOptionIds())], ['rules' => [boardNameRule('Keep')]])
        ->assertRedirect(boardUrl())
        ->assertInertiaFlash('toast.title', 'That view is no longer available.');

    expect(preferenceRow())->toBeNull();
})->with(['a filter' => '', 'a stage order' => '/columns/order']);

it('reads the member table preference once when a list renders', function (): void {
    $this->get(tableListUrl('companies'))->assertOk();
    $reads = 0;
    DB::listen(function (QueryExecuted $query) use (&$reads): void {
        $reads += preg_match('/^select .* from "table_preferences"/', $query->sql);
    });

    $this->get(tableListUrl('companies'))->assertOk();

    expect($reads)->toBe(1);
});
