<?php

declare(strict_types=1);

use App\Actions\CustomFields\CreateCustomField;
use App\Actions\Views\CreateSavedView;
use App\Actions\Views\DeleteSavedView;
use App\Actions\Views\DuplicateSavedView;
use App\Actions\Views\EnsureSavedViewNameIsFree;
use App\Actions\Views\ReorderViews;
use App\Actions\Views\SaveBoardState;
use App\Actions\Views\UpdateSavedView;
use App\Data\BoardStateData;
use App\Data\TableStateData;
use App\Enums\BoardCardSize;
use App\Enums\CrmEntity;
use App\Enums\SavedViewType;
use App\Enums\WorkspaceRole;
use App\Filament\Concerns\HasBoardStageOrder;
use App\Filament\Concerns\HasBoardViews;
use App\Filament\Concerns\HasViewSwitcher;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Filament\Resources\NoteResource;
use App\Filament\Resources\NoteResource\Pages\ManageNotes;
use App\Filament\Resources\OpportunityResource;
use App\Filament\Resources\OpportunityResource\Pages\ListOpportunities;
use App\Filament\Resources\OpportunityResource\Pages\OpportunitiesBoard;
use App\Filament\Resources\TaskResource;
use App\Filament\Resources\TaskResource\Pages\ManageTasks;
use App\Filament\Tables\Concerns\HasSavedViews;
use App\Filament\Tables\Concerns\PersistsTableState;
use App\Models\CustomField;
use App\Models\CustomFieldOption;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Models\User;
use App\Policies\SavedViewPolicy;
use Filament\Facades\Filament;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(
    HasSavedViews::class,
    PersistsTableState::class,
    SavedViewPolicy::class,
    CreateSavedView::class,
    UpdateSavedView::class,
    DeleteSavedView::class,
    DuplicateSavedView::class,
    ReorderViews::class,
    EnsureSavedViewNameIsFree::class,
    SaveBoardState::class,
    OpportunitiesBoard::class,
    HasBoardViews::class,
    HasBoardStageOrder::class,
    HasViewSwitcher::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::bootCurrentPanel();
});

function orderFor(CrmEntity $entity): ?array
{
    return TablePreference::query()->withoutGlobalScopes()->where('entity', $entity)->value('view_order');
}

it('lists the pipeline before the table for opportunities and the table first elsewhere when nothing is ordered', function (): void {
    viewFor($this->user, ['name' => 'Alpha']);
    viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'name' => 'Open']);

    livewire(OpportunitiesBoard::class)->assertSeeHtmlInOrder(['Pipeline', 'All opportunities', 'Open']);
    livewire(ListCompanies::class)->loadTable()->assertSeeHtmlInOrder(['All companies', 'Alpha']);
    livewire(ManageTasks::class)->loadTable()->assertSeeHtmlInOrder(['All tasks', 'Board']);
});

it('stores the order the member gives and keeps it apart from another member', function (): void {
    $first = viewFor($this->user, ['name' => 'First']);
    $second = viewFor($this->user, ['name' => 'Second']);

    resolve(ReorderViews::class)->execute($this->user, $this->workspace, CrmEntity::Company, [$second->getKey(), 'list', $first->getKey()]);

    expect(orderFor(CrmEntity::Company))->toBe([$second->getKey(), 'list', $first->getKey()]);

    $this->actingAs(savedViewMember(WorkspaceRole::Member));

    livewire(ListCompanies::class)->loadTable()->assertSeeHtmlInOrder(['All companies']);
    expect(orderFor(CrmEntity::Company))->toBe([$second->getKey(), 'list', $first->getKey()])
        ->and(TablePreference::query()->withoutGlobalScopes()->whereBelongsTo(auth()->user())->count())->toBe(0);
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
    resolve(ReorderViews::class)->execute($this->user, $this->workspace, CrmEntity::Company, [$gone->getKey(), $kept->getKey(), 'list']);
    resolve(DeleteSavedView::class)->execute($this->user, $gone);
    viewFor($this->user, ['name' => 'Fresh']);

    livewire(ListCompanies::class)
        ->loadTable()
        ->assertDontSeeText('Gone')
        ->assertSeeHtmlInOrder(['Kept', 'All companies', 'Fresh']);
});

it('reorders from the switcher and ignores a key that is no longer there', function (): void {
    $view = viewFor($this->user, ['name' => 'Alpha']);
    $gone = viewFor($this->user, ['name' => 'Gone']);
    $gone->delete();

    livewire(ListCompanies::class)->loadTable()->call('reorderViews', [$view->getKey(), $gone->getKey(), 'list'])->assertOk();

    expect(orderFor(CrmEntity::Company))->toBe([$view->getKey(), 'list']);
});

it('opens the board from the opportunities list when the board is first and the list when it is not', function (): void {
    $this->get(OpportunityResource::getUrl('index'))->assertRedirect(OpportunityResource::getUrl('board'));

    resolve(ReorderViews::class)->execute($this->user, $this->workspace, CrmEntity::Opportunity, ['list', 'board']);

    $this->get(OpportunityResource::getUrl('index'))->assertOk();
});

it('never redirects from the built-in list link, the board itself or a requested view', function (): void {
    $view = viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'name' => 'Open']);

    $this->get(OpportunityResource::getUrl('index').'?view='.SavedView::BUILT_IN_LIST_LINK)->assertOk();
    $this->get(OpportunityResource::getUrl('index').'?view='.$view->getKey())->assertOk();
    $this->get(OpportunityResource::getUrl('board'))->assertOk();
});

it('applies the first view when it is a saved one and does not redirect', function (): void {
    $view = viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'name' => 'Open', 'state' => hotLeads()]);
    resolve(ReorderViews::class)->execute($this->user, $this->workspace, CrmEntity::Opportunity, [$view->getKey()]);

    $this->get(OpportunityResource::getUrl('index'))->assertOk();

    livewire(ListOpportunities::class)
        ->loadTable()
        ->assertSet('activeSavedViewId', $view->getKey())
        ->assertSet('tableSort', 'created_at:desc');
});

it('names the board Pipeline for opportunities and Board for tasks', function (): void {
    Livewire::withQueryParams(['view' => 'all'])->test(ListOpportunities::class)->loadTable()->assertSeeHtml('Pipeline')->assertDontSeeHtml('>Board<');
    livewire(ManageTasks::class)->loadTable()->assertSeeHtml('Board')->assertDontSeeHtml('Pipeline');
});

it('leaves a link that carries any query parameter on the page it names', function (string $resource, CrmEntity $entity, array $order, array $query): void {
    resolve(ReorderViews::class)->execute($this->user, $this->workspace, $entity, $order);

    $this->get($resource::getUrl('index').'?'.http_build_query($query))->assertOk();
})->with([
    'export' => [OpportunityResource::class, CrmEntity::Opportunity, ['board', 'list'], ['action' => 'export']],
    'filters' => [OpportunityResource::class, CrmEntity::Opportunity, ['board', 'list'], ['filters' => ['conditions' => ['match' => 'all']]]],
    'task' => [TaskResource::class, CrmEntity::Task, ['board', 'list'], ['task' => '01k0000000000000000000000z']],
    'assigned to me' => [TaskResource::class, CrmEntity::Task, ['board', 'list'], ['filters' => ['assigned_to_me' => ['isActive' => true]]]],
]);

it('leaves a note edit link on the cards page when the list is first', function (): void {
    $note = Note::factory()->recycle([$this->user, $this->workspace])->create();
    resolve(ReorderViews::class)->execute($this->user, $this->workspace, CrmEntity::Note, ['list', 'cards']);

    $this->get(NoteResource::getUrl('index').'?'.http_build_query(['tableAction' => 'edit', 'tableActionRecord' => $note->getKey()]))->assertOk();
    $this->get(NoteResource::getUrl('index'))->assertRedirect(NoteResource::getUrl('list'));
});

it('opens notes on the cards for a member with no stored order', function (): void {
    $this->get(NoteResource::getUrl('index'))->assertOk();
});

it('serves the opportunities list for an empty view parameter and redirects a bare visit to the board', function (): void {
    $this->get(OpportunityResource::getUrl('index').'?view=')->assertOk();
    $this->get(OpportunityResource::getUrl('index'))->assertRedirect(OpportunityResource::getUrl('board'));
});

it('applies the first view on every bare visit, not only the first of a session', function (): void {
    $first = viewFor($this->user, ['name' => 'First', 'state' => hotLeads()]);
    $other = viewFor($this->user, ['name' => 'Other', 'state' => new TableStateData(sort: 'name:asc')]);
    resolve(ReorderViews::class)->execute($this->user, $this->workspace, CrmEntity::Company, [$first->getKey()]);

    expect(livewire(ListCompanies::class)->loadTable()->get('activeSavedViewId'))->toBe($first->getKey());

    livewire(ListCompanies::class)->loadTable()->call('applySavedView', $other->getKey());

    expect(livewire(ListCompanies::class)->loadTable()->get('activeSavedViewId'))->toBe($first->getKey())
        ->and(Livewire::withQueryParams(['view' => $other->getKey()])->test(ListCompanies::class)->loadTable()->get('activeSavedViewId'))->toBe($other->getKey());
});

it('keeps a view created on the built-in list link active and saves the next change into it', function (): void {
    $component = openList(ListCompanies::class)
        ->callAction('saveSavedViewAs', ['name' => 'Hot leads'])
        ->assertHasNoActionErrors();

    $view = SavedView::query()->withoutGlobalScopes()->sole();

    $component->call('sortTable', 'name', 'asc');

    expect($component->get('activeSavedViewId'))->toBe($view->getKey())
        ->and($view->fresh()->state->sort)->toBe('name:asc');
});

it('points the sidebar at the index whatever page the member opened last', function (string $resource, string $board): void {
    $this->get($resource::getUrl($board))->assertOk();

    expect($resource::getNavigationUrl())->toBe($resource::getUrl('index'));
})->with([
    'opportunities' => [OpportunityResource::class, 'board'],
    'tasks' => [TaskResource::class, 'board'],
]);

it('opens the notes list from the cards page on a bare visit when the list comes first', function (): void {
    resolve(ReorderViews::class)->execute($this->user, $this->workspace, CrmEntity::Note, ['list', 'cards']);

    $this->get(NoteResource::getUrl('index'))->assertRedirect(NoteResource::getUrl('list'));

    resolve(ReorderViews::class)->execute($this->user, $this->workspace, CrmEntity::Note, ['cards', 'list']);

    $this->get(NoteResource::getUrl('index'))->assertOk();
});

it('opens the notes list from the cards page when a saved view comes first', function (): void {
    $view = viewFor($this->user, ['entity' => CrmEntity::Note, 'name' => 'Pinned']);
    resolve(ReorderViews::class)->execute($this->user, $this->workspace, CrmEntity::Note, [$view->getKey()]);

    $this->get(NoteResource::getUrl('index'))->assertRedirect(NoteResource::getUrl('list'));
});

it('leaves a cards link that names its page alone and links the cards from the list that way', function (): void {
    $this->get(NoteResource::getUrl('index').'?view=cards')->assertOk();

    openList(ManageNotes::class)->assertSeeHtml(e(NoteResource::getUrl('index', ['view' => 'cards'])));
});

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

it('never applies a board view to the list, also when it is first in the order', function (): void {
    $view = boardViewFirst();
    $view->update(['state' => new BoardStateData(filters: ['conditions' => ['match' => 'all', 'rules' => [['field' => 'name', 'operator' => 'contains', 'value' => 'zzz']]]])]);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();
    livewire(ListOpportunities::class)->loadTable()->set('tableSort', 'created_at:desc');
    $before = preferenceRow();

    $this->travelTo(now()->addHour());
    $component = livewire(ListOpportunities::class)->loadTable();

    expect($component->get('activeSavedViewId'))->toBeNull()
        ->and(preferenceRow()->updated_at)->toEqual($before->updated_at)
        ->and(preferenceRow()->active_view_id)->toBeNull()
        ->and(preferenceRow()->state->hash())->toBe($before->state->hash());
    Livewire::withQueryParams(['view' => SavedView::BUILT_IN_LIST_LINK])->test(ListOpportunities::class)->loadTable()->assertCanSeeTableRecords([$opportunity]);
});

it('sends a bare list visit to a board view that is first in the order', function (): void {
    $view = boardViewFirst();

    $this->get(OpportunityResource::getUrl('index'))->assertRedirect(OpportunityResource::getUrl('board', ['view' => $view->getKey()]));
});

it('sends a board view id on the list to the board', function (): void {
    $view = boardViewFor($this->user);
    $board = OpportunityResource::getUrl('board', ['view' => $view->getKey()]);

    Livewire::withQueryParams(['view' => $view->getKey()])->test(ListOpportunities::class)->assertRedirect($board);
    Livewire::withQueryParams(['view' => SavedView::BUILT_IN_LIST_LINK])->test(ListOpportunities::class)->loadTable()->call('applySavedView', $view->getKey())->assertRedirect($board);
});

it('lists a board view with the board icon and a link to the board', function (): void {
    $view = boardViewFor($this->user, ['name' => 'By company']);
    $table = viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'name' => 'Open deals']);
    $board = OpportunityResource::getUrl('board', ['view' => $view->getKey()]);

    $html = Livewire::withQueryParams(['view' => SavedView::BUILT_IN_LIST_LINK])->test(ListOpportunities::class)->loadTable()->html();
    $row = fn (SavedView $v): string => preg_match('/data-view-key="'.$v->getKey().'".*?(?=data-view-key=|$)/s', $html, $m) === 1 ? $m[0] : '';

    expect($row($view))->toContain('href="'.$board.'"')
        ->and($row($view))->toContain('fi-view-tile-orange')
        ->and($row($view))->not->toContain("applySavedView('{$view->getKey()}')")
        ->and($row($table))->not->toContain('fi-view-tile-orange')
        ->and($row($table))->toContain("applySavedView('{$table->getKey()}')");
});

function makeOpportunityBoardInaccessible(): void
{
    CustomField::query()->forEntity(Opportunity::class)->where('code', CrmEntity::Opportunity->boardFieldCode())->update(['code' => 'retired_stage']);
    Once::flush();
}

function makeOpportunityBoardAccessible(): void
{
    CustomField::query()->forEntity(Opportunity::class)->where('code', 'retired_stage')->update(['code' => CrmEntity::Opportunity->boardFieldCode()]);
    Once::flush();
}

it('offers no board views while the board page is not accessible', function (): void {
    $view = boardViewFirst();
    makeOpportunityBoardInaccessible();

    livewire(ListOpportunities::class)->loadTable()->assertOk()->assertDontSeeHtml('data-view-key="'.$view->getKey().'"');
    $this->get(OpportunityResource::getUrl('index'))->assertOk();
});

it('keeps a hidden board view in place when the visible rows are reordered', function (): void {
    $view = boardViewFirst();
    $table = viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'name' => 'Open deals']);
    makeOpportunityBoardInaccessible();

    livewire(ListOpportunities::class)->loadTable()->call('reorderViews', [$table->getKey(), 'list']);
    makeOpportunityBoardAccessible();

    expect(orderFor(CrmEntity::Opportunity))->toBe([$view->getKey(), $table->getKey(), 'board', 'list']);
});

function opportunityStageOptionIds(): array
{
    $field = CustomField::query()->forEntity(Opportunity::class)->where('code', CrmEntity::Opportunity->boardFieldCode())->firstOrFail();

    return CustomFieldOption::query()->withoutGlobalScopes()->where('custom_field_id', $field->getKey())->orderBy('sort_order')->pluck('id')->map(strval(...))->all();
}

function boardNameRule(string $value): array
{
    return ['field' => 'name', 'condition' => 'contains', 'value' => $value];
}

function boardFiltersFor(string $value): array
{
    return ['conditions' => ['match' => 'all', 'rules' => [boardNameRule($value)]], 'trashed' => ['value' => null]];
}

function boardCardNames(Testable $component): array
{
    return $component->instance()->getFilteredTableQuery()->orderBy('opportunities.name')->pluck('opportunities.name')->all();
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

function openBoardWithView(string|SavedView $view): Testable
{
    return Livewire::withQueryParams(['view' => $view instanceof SavedView ? $view->getKey() : $view])->test(OpportunitiesBoard::class);
}

function openPlainBoard(): Testable
{
    return Livewire::withQueryParams([])->test(OpportunitiesBoard::class);
}

function switcherRowHtml(string $html, string $key): string
{
    $start = strpos($html, 'data-view-key="'.$key.'"');

    if ($start === false) {
        return '';
    }

    $end = strpos($html, 'data-view-key=', $start + 1);

    return substr($html, $start, $end === false ? null : $end - $start);
}

it('saves the current board as a view and opens it', function (): void {
    $order = array_reverse(opportunityStageOptionIds());

    $component = livewire(OpportunitiesBoard::class)
        ->call('setFilterRules', [boardNameRule('Keep')])
        ->call('setFilterBarSorts', [['column' => 'created_at', 'direction' => 'desc']])
        ->call('setBoardGrouping', 'company')
        ->call('reorderBoardStages', $order)
        ->callAction('saveSavedViewAs', ['name' => 'Big deals'])
        ->assertHasNoActionErrors();

    $view = SavedView::query()->withoutGlobalScopes()->sole();
    $state = $view->boardState();

    expect($view->type)->toBe(SavedViewType::Board)
        ->and($view->name)->toBe('Big deals')
        ->and($state->filters['conditions']['rules'][0]['value'])->toBe('Keep')
        ->and($state->sort)->toBe('created_at:desc')
        ->and($state->grouping)->toBe('company')
        ->and($state->stageOrder)->toBe($order);
    $component->assertSet('activeSavedViewId', $view->getKey());
});

it('carries every stored key of the board into the view it creates', function (): void {
    plainBoardState(new BoardStateData(stageOrder: array_reverse(opportunityStageOptionIds()), grouping: 'company'));

    livewire(OpportunitiesBoard::class)->callAction('saveSavedViewAs', ['name' => 'Copy']);

    expect(SavedView::query()->withoutGlobalScopes()->sole()->boardState()->stageOrder)->toBe(array_reverse(opportunityStageOptionIds()));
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
        ->and(fn () => $save(fn (BoardStateData $stored): array => ['bogus' => 1]))->toThrow(HttpException::class, '', 422);
});

it('saves every Part 2 setting with a new board view and reopens it', function (): void {
    plainBoardState(new BoardStateData(cardAttributes: ['company'], collapsedColumns: ['a'], columnsCollapsed: true, cardSize: BoardCardSize::Compact));

    livewire(OpportunitiesBoard::class)->callAction('saveSavedViewAs', ['name' => 'Dense']);

    $state = SavedView::query()->withoutGlobalScopes()->sole()->boardState();
    expect($state->cardAttributes)->toBe(['company'])
        ->and($state->collapsedColumns)->toBe(['a'])
        ->and($state->columnsCollapsed)->toBeTrue()
        ->and($state->cardSize)->toBe(BoardCardSize::Compact);
});

it('writes nothing to the plain board when a view is created from it', function (): void {
    $preference = plainBoardState(new BoardStateData(sort: 'name:asc'));
    $updatedAt = $preference->updated_at;
    $component = livewire(OpportunitiesBoard::class);

    $this->travelTo(now()->addHour());
    $writes = boardViewStoreWrites(fn () => $component->callAction('saveSavedViewAs', ['name' => 'Copy'])->call('$refresh'));

    expect($writes)->toBe(1)
        ->and($preference->refresh()->updated_at)->toEqual($updatedAt)
        ->and($preference->board_state->sort)->toBe('name:asc');
});

it('opens a board view from its link over the filters in the url', function (): void {
    $keep = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Keep me']);
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Drop me']);
    $view = boardViewFor($this->user, ['state' => new BoardStateData(filters: boardFiltersFor('Keep'))]);
    $updatedAt = $view->updated_at;
    $this->travelTo(now()->addHour());

    $component = Livewire::withQueryParams([
        'view' => $view->getKey(),
        'groupBy' => 'company',
        'filters' => ['conditions' => ['match' => 'all', 'rules' => [boardNameRule('Drop')]]],
    ])->test(OpportunitiesBoard::class);
    $component->call('$refresh');

    expect($component->get('activeSavedViewId'))->toBe($view->getKey())
        ->and($component->get('groupBy'))->toBeNull()
        ->and($component->instance()->getFilterBarData()['rules'][0]['value'])->toBe('Keep')
        ->and(boardCardNames($component))->toBe([$keep->name])
        ->and($view->refresh()->updated_at)->toEqual($updatedAt)
        ->and(preferenceRow())->toBeNull();
});

it('lists the stages in the order a board view stores', function (): void {
    $order = array_reverse(opportunityStageOptionIds());
    $view = boardViewFor($this->user, ['state' => new BoardStateData(stageOrder: $order)]);

    expect(openBoardWithView($view)->instance()->getBoard()->getColumnIdentifiers())->toBe($order)
        ->and(openPlainBoard()->instance()->getBoard()->getColumnIdentifiers())->toBe(opportunityStageOptionIds());
});

it('stores a change on the open board view and leaves the plain board alone', function (): void {
    $plain = plainBoardState(new BoardStateData(sort: 'name:asc'));
    $seed = $plain->board_state->hash();
    $view = boardViewFor($this->user);
    $this->travelTo(now()->addHour());

    openBoardWithView($view)->call('setBoardGrouping', null);

    expect($view->refresh()->boardState()->grouping)->toBeNull()
        ->and($plain->refresh()->board_state->hash())->toBe($seed)
        ->and($plain->updated_at)->toEqual($plain->created_at);
});

it('stores a change on the plain board and leaves a board view alone when none is open', function (): void {
    $view = boardViewFor($this->user);
    $updatedAt = $view->updated_at;
    $this->travelTo(now()->addHour());

    livewire(OpportunitiesBoard::class)->call('setBoardGrouping', 'company')->call('setFilterRules', [boardNameRule('a')]);

    expect($view->refresh()->updated_at)->toEqual($updatedAt)
        ->and(preferenceRow()->board_state->grouping)->toBe('company');
});

it('writes nothing to a board view when it opens', function (): void {
    $view = boardViewFor($this->user, ['state' => new BoardStateData(filters: boardFiltersFor('Keep'), grouping: 'company', sort: 'name:asc')]);
    $updatedAt = $view->updated_at;
    $this->travelTo(now()->addHour());

    $writes = boardViewStoreWrites(fn () => openBoardWithView($view)->call('$refresh'));

    expect($writes)->toBe(0)
        ->and($view->refresh()->updated_at)->toEqual($updatedAt);
});

it('reorders stages inside a view without touching the member\'s own order, and the reverse', function (): void {
    $reversed = array_reverse(opportunityStageOptionIds());
    $view = boardViewFor($this->user);

    openBoardWithView($view)->call('reorderBoardStages', $reversed);

    expect($view->refresh()->boardState()->stageOrder)->toBe($reversed)
        ->and(preferenceRow())->toBeNull();

    $other = boardViewFor($this->user, ['name' => 'Other']);
    openPlainBoard()->call('reorderBoardStages', $reversed);

    expect(preferenceRow()->board_state->stageOrder)->toBe($reversed)
        ->and($other->refresh()->boardState()->stageOrder)->toBe([]);
});

it('keeps a view\'s filters when its stages are reordered and its stage order when a filter changes', function (string $first): void {
    $reversed = array_reverse(opportunityStageOptionIds());
    $view = boardViewFor($this->user, ['state' => new BoardStateData(grouping: 'company')]);
    $component = openBoardWithView($view);

    $steps = [
        'reorder' => fn () => $component->call('reorderBoardStages', $reversed),
        'filter' => fn () => $component->call('setFilterRules', [boardNameRule('Keep')]),
    ];
    $steps[$first]();
    $steps[$first === 'reorder' ? 'filter' : 'reorder']();

    $state = $view->refresh()->boardState();

    expect($state->stageOrder)->toBe($reversed)
        ->and($state->filters['conditions']['rules'][0]['value'])->toBe('Keep')
        ->and($state->grouping)->toBe('company')
        ->and(preferenceRow())->toBeNull();
})->with(['reorder first' => 'reorder', 'filter first' => 'filter']);

it('refuses a board view id that is not the member\'s', function (string $case): void {
    $stranger = User::factory()->withWorkspace()->create();
    $theirs = match ($case) {
        'another member' => boardViewFor(savedViewMember(WorkspaceRole::Member), ['name' => 'Theirs']),
        'another workspace' => SavedView::factory()->for($stranger)->for($stranger->currentWorkspace)->create(['entity' => CrmEntity::Opportunity, 'type' => SavedViewType::Board, 'state' => new BoardStateData(grouping: 'company')]),
        'unknown' => null,
    };
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Keep me']);
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Drop me']);
    $before = $theirs?->updated_at;
    $this->travelTo(now()->addHour());

    $component = Livewire::withQueryParams([
        'view' => $theirs?->getKey() ?? '01JZZZZZZZZZZZZZZZZZZZZZZZ',
        'filters' => ['conditions' => ['match' => 'all', 'rules' => [boardNameRule('Keep')]]],
    ])->test(OpportunitiesBoard::class);

    $component->assertNotified(__('filament/panel.tables.views.unavailable'));
    expect($component->get('activeSavedViewId'))->toBeNull()
        ->and(boardCardNames($component))->toBe(['Keep me']);

    $component->call('setFilterRules', [boardNameRule('Drop')]);

    expect(preferenceRow()->board_state->filters['conditions']['rules'][0]['value'])->toBe('Drop');

    if ($theirs instanceof SavedView) {
        $theirs->refresh();

        expect($theirs->updated_at)->toEqual($before)
            ->and($theirs->boardState()->filters)->toBe([])
            ->and($theirs->boardState()->grouping)->toBe('company');
    }
})->with(['another member', 'another workspace', 'unknown']);

it('refuses a board view id the browser sets after the board opened', function (): void {
    $theirs = boardViewFor(savedViewMember(WorkspaceRole::Member), ['name' => 'Theirs']);
    $before = $theirs->updated_at;
    $this->travelTo(now()->addHour());

    $component = livewire(OpportunitiesBoard::class)
        ->set('activeSavedViewId', $theirs->getKey())
        ->assertSet('activeSavedViewId', null)
        ->assertNotified(__('filament/panel.tables.views.unavailable'))
        ->call('setFilterRules', [boardNameRule('Drop')])
        ->call('reorderBoardStages', array_reverse(opportunityStageOptionIds()));

    expect($theirs->refresh()->updated_at)->toEqual($before)
        ->and($component->get('activeSavedViewId'))->toBeNull()
        ->and(preferenceRow()->board_state->filters['conditions']['rules'][0]['value'])->toBe('Drop');
});

it('refuses a view of another entity on the board', function (): void {
    $company = viewFor($this->user, ['type' => SavedViewType::Board, 'state' => new BoardStateData(grouping: 'company')]);

    $component = openBoardWithView($company);

    $component->assertNotified(__('filament/panel.tables.views.unavailable'));
    expect($component->get('activeSavedViewId'))->toBeNull();
});

it('sends a list view id on the board to the list', function (): void {
    $table = viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'name' => 'Open deals']);

    openBoardWithView($table)->assertRedirect(OpportunityResource::getUrl('index', ['view' => $table->getKey()]));
    openPlainBoard()->call('applySavedView', $table->getKey())->assertRedirect(OpportunityResource::getUrl('index', ['view' => $table->getKey()]));
});

it('ignores a built-in view key on the board', function (string $key): void {
    plainBoardState(new BoardStateData(grouping: 'company'));

    $component = openBoardWithView($key);

    $component->assertNotNotified();
    expect($component->get('activeSavedViewId'))->toBeNull()
        ->and($component->get('groupBy'))->toBe('company');
})->with(['all', 'board', 'cards']);

it('switches between board views in place and back to the plain board', function (): void {
    $plain = plainBoardState(new BoardStateData(sort: 'created_at:asc'));
    $first = boardViewFor($this->user, ['name' => 'First', 'state' => new BoardStateData(grouping: 'company', sort: 'created_at:desc')]);
    $second = boardViewFor($this->user, ['name' => 'Second', 'state' => new BoardStateData(sort: 'name:asc')]);
    $before = [$plain->updated_at, $first->updated_at, $second->updated_at];
    $component = livewire(OpportunitiesBoard::class);
    $this->travelTo(now()->addHour());

    $writes = boardViewStoreWrites(function () use ($component, $first, $second): void {
        $component->call('applySavedView', $first->getKey())
            ->assertSet('activeSavedViewId', $first->getKey())
            ->assertSet('groupBy', 'company')
            ->assertSet('boardSort', 'created_at:desc')
            ->call('applySavedView', $second->getKey())
            ->assertSet('activeSavedViewId', $second->getKey())
            ->assertSet('groupBy', null)
            ->assertSet('boardSort', 'name:asc')
            ->call('applyOwnBoard')
            ->assertSet('activeSavedViewId', null)
            ->assertSet('groupBy', null)
            ->assertSet('boardSort', 'created_at:asc');
    });

    expect($writes)->toBe(0)
        ->and([$plain->refresh()->updated_at, $first->refresh()->updated_at, $second->refresh()->updated_at])->toEqual($before);
});

it('applies the stage order of the view it opens in place', function (): void {
    $order = array_reverse(opportunityStageOptionIds());
    $view = boardViewFor($this->user, ['state' => new BoardStateData(stageOrder: $order)]);

    $component = livewire(OpportunitiesBoard::class)->call('applySavedView', $view->getKey());

    expect($component->instance()->getBoard()->getColumnIdentifiers())->toBe($order);

    $component->call('applyOwnBoard');

    expect($component->instance()->getBoard()->getColumnIdentifiers())->toBe(opportunityStageOptionIds());
});

it('leaves the member on the plain board with the same cards when the open view is deleted', function (): void {
    $keep = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Keep me']);
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Drop me']);
    $plain = plainBoardState(new BoardStateData(sort: 'name:asc'));
    $seed = $plain->board_state->hash();
    $view = boardViewFor($this->user, ['state' => new BoardStateData(filters: boardFiltersFor('Keep'), grouping: 'company')]);
    $this->travelTo(now()->addHour());

    $component = openBoardWithView($view)
        ->callAction('deleteSavedView', arguments: ['view' => $view->getKey()])
        ->call('$refresh')
        ->assertSet('activeSavedViewId', null)
        ->assertSet('groupBy', 'company')
        ->assertNotNotified(__('filament/panel.tables.views.unavailable'));

    expect(boardCardNames($component))->toBe([$keep->name])
        ->and($plain->refresh()->board_state->hash())->toBe($seed)
        ->and($plain->updated_at)->toEqual($plain->created_at);

    $component->call('setBoardGrouping', null);

    expect($plain->refresh()->board_state->grouping)->toBeNull()
        ->and($plain->board_state->filters['conditions']['rules'][0]['value'])->toBe('Keep');
});

it('renames and duplicates a board view from the board', function (): void {
    $view = boardViewFor($this->user, ['name' => 'Old name']);

    livewire(OpportunitiesBoard::class)
        ->callAction('renameSavedView', ['name' => 'New name'], ['view' => $view->getKey()])
        ->call('duplicateSavedView', $view->getKey());

    $views = SavedView::query()->withoutGlobalScopes()->orderBy('name')->get();

    expect($views->pluck('name')->first())->toBe('New name')
        ->and($views)->toHaveCount(2)
        ->and($views->pluck('type')->unique()->all())->toBe([SavedViewType::Board]);
});

it('marks the open board view in the switcher, and the plain board when none is open', function (): void {
    $view = boardViewFor($this->user, ['name' => 'Big deals']);

    $plain = livewire(OpportunitiesBoard::class)->html();
    $open = openBoardWithView($view)->html();

    expect(switcherRowHtml($plain, 'board'))->toContain('aria-current="true"')
        ->and(switcherRowHtml($plain, $view->getKey()))->not->toContain('aria-current')
        ->and(switcherRowHtml($open, 'board'))->not->toContain('aria-current')
        ->and(switcherRowHtml($open, $view->getKey()))->toContain('aria-current="true"');
});

it('lets the board switcher create, rename, duplicate and delete views', function (): void {
    $view = boardViewFor($this->user, ['name' => 'Big deals']);
    $table = viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'name' => 'Open deals']);

    $html = livewire(OpportunitiesBoard::class)->html();
    $row = switcherRowHtml($html, $view->getKey());

    expect($html)->toContain('fi-ta-views-save-current')
        ->and($html)->toContain("mountAction('renameSavedView'")
        ->and($html)->toContain('duplicateSavedView(rowView.key)')
        ->and($html)->toContain("mountAction('deleteSavedView'")
        ->and($row)->toContain('isView')
        ->and($row)->toContain('\u0022isView\u0022:true')
        ->and($row)->toContain("applySavedView('{$view->getKey()}')")
        ->and(switcherRowHtml($html, 'board'))->toContain('applyOwnBoard')
        ->and(switcherRowHtml($html, 'list'))->not->toContain('applyOwnTable')
        ->and(switcherRowHtml($html, $table->getKey()))->toContain('href="'.OpportunityResource::getUrl('index', ['view' => $table->getKey()]).'"')
        ->and(switcherRowHtml($html, $table->getKey()))->not->toContain('applySavedView');
});

it('refuses the same name for a board view and a list view of one member', function (): void {
    viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'name' => 'Big deals']);

    livewire(OpportunitiesBoard::class)
        ->callAction('saveSavedViewAs', ['name' => 'big DEALS'])
        ->assertHasActionErrors(['name']);

    expect(SavedView::query()->withoutGlobalScopes()->count())->toBe(1);
});

function openOpportunitiesList(): Testable
{
    return Livewire::withQueryParams(['view' => SavedView::BUILT_IN_LIST_LINK])->test(ListOpportunities::class)->loadTable();
}

function mountedFieldNames(Testable $component): array
{
    $instance = $component->instance();

    return array_keys($instance->getSchema($instance->getMountedActionSchemaName())->getFlatFields());
}

function openPage(string $page): Testable
{
    return $page === ListOpportunities::class ? openOpportunitiesList() : openPlainBoard();
}

it('offers the view type first and preselects the page\'s own', function (string $page, SavedViewType $expected): void {
    openPage($page)
        ->mountAction('saveSavedViewAs')
        ->assertActionDataSet(['type' => $expected->value]);
})->with([
    'the list' => [ListOpportunities::class, SavedViewType::Table],
    'the board' => [OpportunitiesBoard::class, SavedViewType::Board],
]);

it('offers no view type where the resource has no board', function (): void {
    expect(mountedFieldNames(livewire(ListCompanies::class)->loadTable()->mountAction('saveSavedViewAs')))->toBe(['name']);

    livewire(ListCompanies::class)->loadTable()->callAction('saveSavedViewAs', ['name' => 'Plain', 'type' => SavedViewType::Board->value])->assertHasNoActionErrors();

    expect(SavedView::query()->withoutGlobalScopes()->sole()->type)->toBe(SavedViewType::Table);
});

it('puts the view type above the name in the modal', function (): void {
    $component = openOpportunitiesList()->mountAction('saveSavedViewAs');
    $html = $component->instance()->getSchema($component->instance()->getMountedActionSchemaName())->toHtml();

    expect(mountedFieldNames($component))->toBe(['type', 'name'])
        ->and(strpos($html, 'View type'))->toBeLessThan(strpos($html, 'data.name'));
});

it('creates a board view from the list and sends the member to it', function (): void {
    $component = openOpportunitiesList()->call('setFilterRules', [boardNameRule('Keep')]);

    $component->callAction('saveSavedViewAs', ['type' => SavedViewType::Board->value, 'name' => 'Open pipeline'])->assertHasNoActionErrors();

    $view = SavedView::query()->withoutGlobalScopes()->sole();
    expect($view->type)->toBe(SavedViewType::Board)
        ->and($view->boardState()->filters['conditions']['rules'])->toHaveCount(1)
        ->and($view->boardState()->filters['trashed']['value'])->toBeNull()
        ->and($view->boardState()->sort)->toBeNull()
        ->and($view->boardState()->grouping)->toBeNull()
        ->and($view->boardState()->stageOrder)->toBe([])
        ->and($component->get('activeSavedViewId'))->toBeNull();
    $component->assertRedirect(OpportunityResource::getUrl('board', ['view' => $view->getKey()]));
});

it('creates a list view from the board and sends the member to it', function (): void {
    $component = livewire(OpportunitiesBoard::class)
        ->call('setFilterRules', [boardNameRule('Keep')])
        ->call('setFilterBarSorts', [['column' => 'created_at', 'direction' => 'desc']])
        ->call('setBoardGrouping', 'company');

    $component->callAction('saveSavedViewAs', ['type' => SavedViewType::Table->value, 'name' => 'Open table'])->assertHasNoActionErrors();

    $view = SavedView::query()->withoutGlobalScopes()->sole();
    expect($view->type)->toBe(SavedViewType::Table)
        ->and($view->tableState()->filters['conditions']['rules'])->toHaveCount(1)
        ->and($view->tableState()->sort)->toBeNull()
        ->and($view->tableState()->grouping)->toBeNull()
        ->and($view->tableState()->columns)->toBe([])
        ->and($component->get('activeSavedViewId'))->toBeNull();
    $component->assertRedirect(OpportunityResource::getUrl('index', ['view' => $view->getKey()]));
});

it('keeps the page\'s whole state when the type is the page\'s own', function (): void {
    $order = array_reverse(opportunityStageOptionIds());

    $component = livewire(OpportunitiesBoard::class)
        ->call('setFilterBarSorts', [['column' => 'created_at', 'direction' => 'desc']])
        ->call('setBoardGrouping', 'company')
        ->call('reorderBoardStages', $order)
        ->callAction('saveSavedViewAs', ['type' => SavedViewType::Board->value, 'name' => 'Whole'])
        ->assertHasNoActionErrors()
        ->assertNoRedirect();

    $view = SavedView::query()->withoutGlobalScopes()->sole();
    expect($view->boardState()->sort)->toBe('created_at:desc')
        ->and($view->boardState()->grouping)->toBe('company')
        ->and($view->boardState()->stageOrder)->toBe($order);
    $component->assertSet('activeSavedViewId', $view->getKey());
});

it('writes nothing to the page left when the other type is created', function (string $page, SavedViewType $type): void {
    $preference = TablePreference::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Opportunity,
        'board_state' => new BoardStateData(sort: 'name:asc'),
    ]);
    $updatedAt = $preference->updated_at;
    $component = openPage($page);

    $this->travelTo(now()->addHour());
    $writes = boardViewStoreWrites(fn () => $component->callAction('saveSavedViewAs', ['type' => $type->value, 'name' => 'Elsewhere'])->call('$refresh'));

    expect($writes)->toBe(1)
        ->and($preference->refresh()->updated_at)->toEqual($updatedAt)
        ->and($preference->board_state->sort)->toBe('name:asc')
        ->and($preference->active_view_id)->toBeNull()
        ->and($component->get('activeSavedViewId'))->toBeNull();
})->with([
    'from the list' => [ListOpportunities::class, SavedViewType::Board],
    'from the board' => [OpportunitiesBoard::class, SavedViewType::Table],
]);

it('refuses a type the form does not offer', function (string $page, string $type): void {
    openPage($page)
        ->callAction('saveSavedViewAs', ['type' => $type, 'name' => 'Nope'])
        ->assertHasActionErrors(['type']);

    expect(SavedView::query()->withoutGlobalScopes()->count())->toBe(0);
})->with([
    'cards on the list' => [ListOpportunities::class, 'cards'],
    'nonsense on the board' => [OpportunitiesBoard::class, 'nonsense'],
]);

it('keeps the type out of the rename modal', function (): void {
    $view = viewFor($this->user, ['entity' => CrmEntity::Opportunity]);
    $component = openOpportunitiesList()->mountAction('renameSavedView', ['view' => $view->getKey()]);

    expect(mountedFieldNames($component))->toBe(['name']);
});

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

it('shows the plain board with the same cards when the open view was deleted elsewhere', function (): void {
    $keep = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Keep me']);
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Drop me']);
    $view = boardViewFor($this->user, ['state' => new BoardStateData(filters: boardFiltersFor('Keep'), grouping: 'company')]);
    $component = openBoardWithView($view);
    $view->delete();
    $this->travelTo(now()->addHour());

    $writes = boardViewStoreWrites(fn () => $component->call('$refresh'));

    $component->assertNotified(__('filament/panel.tables.views.unavailable'));
    expect($component->get('activeSavedViewId'))->toBeNull()
        ->and($component->instance()->getFilterBarData()['rules'][0]['value'])->toBe('Keep')
        ->and(boardCardNames($component))->toBe([$keep->name])
        ->and($writes)->toBe(0)
        ->and(preferenceRow())->toBeNull();

    $component->call('setFilterRules', [boardNameRule('Drop')]);

    expect(preferenceRow()->board_state->filters['conditions']['rules'][0]['value'])->toBe('Drop');
});

it('draws the plain board\'s columns when the picked view is deleted while another view is open', function (): void {
    $tier = resolve(CreateCustomField::class)->execute($this->user, ['name' => 'Tier', 'type' => 'select', 'entity_type' => 'opportunity', 'options' => [['name' => 'Gold'], ['name' => 'Silver']]]);
    $open = boardViewFor($this->user, ['state' => new BoardStateData(filters: boardFiltersFor('Keep'), sort: 'name:asc', columnField: $tier->code)]);
    $picked = boardViewFor($this->user);
    $component = openBoardWithView($open);
    $picked->delete();

    $component->set('activeSavedViewId', $picked->getKey());
    $writes = boardViewStoreWrites(fn () => $component->call('$refresh'));

    expect($component->get('activeSavedViewId'))->toBeNull()
        ->and($component->instance()->getBoard()->getColumnIdentifiers())->toBe(opportunityStageOptionIds())
        ->and($component->get('tableFilters'))->toBeNull()
        ->and($component->get('boardSort'))->toBeNull()
        ->and($writes)->toBe(0)
        ->and(preferenceRow())->toBeNull();
});

it('treats a board view deleted before the save as gone and writes nothing', function (): void {
    $view = boardViewFor($this->user);
    $component = openBoardWithView($view);
    deleteSavedViewAfterNextRead($view);

    $component->call('setFilterRules', [boardNameRule('Keep')]);

    $component->assertNotified(__('filament/panel.tables.views.unavailable'));
    expect($component->get('activeSavedViewId'))->toBeNull()
        ->and(preferenceRow())->toBeNull();
});

it('treats a board view deleted before a stage reorder as gone and writes nothing', function (): void {
    $view = boardViewFor($this->user);
    $component = openBoardWithView($view);
    deleteSavedViewAfterNextRead($view);

    $component->call('reorderBoardStages', array_reverse(opportunityStageOptionIds()));

    $component->assertNotified(__('filament/panel.tables.views.unavailable'));
    expect($component->get('activeSavedViewId'))->toBeNull()
        ->and(preferenceRow())->toBeNull();
});

it('keeps the open board view when a list view is deleted from the board', function (): void {
    $open = boardViewFor($this->user, ['name' => 'Open one']);
    $table = viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'name' => 'Open deals']);
    $updatedAt = $open->updated_at;
    $this->travelTo(now()->addHour());

    openBoardWithView($open)
        ->callAction('deleteSavedView', arguments: ['view' => $table->getKey()])
        ->assertSet('activeSavedViewId', $open->getKey());

    expect(SavedView::query()->withoutGlobalScopes()->whereKey($table->getKey())->exists())->toBeFalse()
        ->and($open->refresh()->updated_at)->toEqual($updatedAt);
});

it('leaves the open view alone when the other type is created', function (string $page, SavedViewType $type): void {
    $isList = $type === SavedViewType::Board;
    $open = $isList
        ? viewFor($this->user, ['entity' => CrmEntity::Opportunity, 'state' => hotLeads()])
        : boardViewFor($this->user);
    $preference = TablePreference::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Opportunity,
        'board_state' => new BoardStateData(sort: 'name:asc'),
    ]);
    $component = Livewire::withQueryParams(['view' => $open->getKey()])->test($page);
    $viewUpdatedAt = $open->refresh()->updated_at;
    $viewState = $open->getRawOriginal('state');
    $preferenceUpdatedAt = $preference->refresh()->updated_at;

    $this->travelTo(now()->addHour());
    $writes = boardViewStoreWrites(fn () => $component->callAction('saveSavedViewAs', ['type' => $type->value, 'name' => 'Elsewhere'])->call('$refresh'));

    expect($writes)->toBe(1)
        ->and($open->refresh()->updated_at)->toEqual($viewUpdatedAt)
        ->and($open->getRawOriginal('state'))->toBe($viewState)
        ->and($component->get('activeSavedViewId'))->toBe($open->getKey())
        ->and($preference->refresh()->updated_at)->toEqual($preferenceUpdatedAt)
        ->and($preference->board_state->sort)->toBe('name:asc');
})->with([
    'a table view open on the list' => [ListOpportunities::class, SavedViewType::Board],
    'a board view open on the board' => [OpportunitiesBoard::class, SavedViewType::Table],
]);

it('opens a list view created from a board with the default columns and writes nothing', function (): void {
    livewire(OpportunitiesBoard::class)
        ->call('setFilterRules', [boardNameRule('Keep')])
        ->callAction('saveSavedViewAs', ['type' => SavedViewType::Table->value, 'name' => 'From board'])
        ->assertHasNoActionErrors();
    $view = SavedView::query()->withoutGlobalScopes()->sole();
    $plain = openOpportunitiesList();

    $component = null;
    $writes = 0;
    DB::listen(function (QueryExecuted $query) use (&$writes): void {
        $writes += preg_match('/^(update|insert into) "saved_views"/', $query->sql);
    });
    $component = Livewire::withQueryParams(['view' => $view->getKey()])->test(ListOpportunities::class)->loadTable();
    $component->call('$refresh')->call('$refresh');

    $shown = fn (Testable $page): array => collect($page->get('tableColumns'))->where('isToggled', true)->pluck('name')->all();

    expect($shown($component))->toBe($shown($plain))
        ->and($shown($component))->not->toBe([])
        ->and($component->get('activeSavedViewId'))->toBe($view->getKey())
        ->and($component->get('tableFilters.conditions.rules'))->toHaveCount(1)
        ->and($writes)->toBe(0);
});

it('reads the member table preference once when a list renders', function (): void {
    $reads = 0;
    DB::listen(function (QueryExecuted $query) use (&$reads): void {
        $reads += preg_match('/^select .* from "table_preferences"/', $query->sql);
    });

    livewire(ListCompanies::class)->assertOk();

    expect($reads)->toBe(1);
});
