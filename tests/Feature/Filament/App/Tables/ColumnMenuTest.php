<?php

declare(strict_types=1);

use App\Data\TableStateData;
use App\Enums\CrmEntity;
use App\Enums\WorkspaceRole;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Filament\Resources\NoteResource\Pages\ManageNotes;
use App\Filament\Resources\OpportunityResource\Pages\ListOpportunities;
use App\Filament\Resources\PeopleResource\Pages\ListPeople;
use App\Filament\Resources\TaskResource\Pages\ManageTasks;
use App\Filament\Tables\Concerns\CreatesTableAttribute;
use App\Filament\Tables\Concerns\HasColumnMenu;
use App\Filament\Tables\ResizableColumns;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Models\User;
use App\Support\Locales;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Symfony\Component\DomCrawler\Crawler;

mutates(HasColumnMenu::class, ResizableColumns::class, CreatesTableAttribute::class);

dataset('column menu pages', [
    'companies' => [ListCompanies::class, CrmEntity::Company],
    'people' => [ListPeople::class, CrmEntity::People],
    'opportunities' => [ListOpportunities::class, CrmEntity::Opportunity],
    'tasks' => [ManageTasks::class, CrmEntity::Task],
    'notes' => [ManageNotes::class, CrmEntity::Note],
]);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    Filament::setTenant($this->user->currentWorkspace);
    Filament::setCurrentPanel(Filament::getPanel('app'));
});

function columnMenuPreferences(): int
{
    return TablePreference::query()->withoutGlobalScopes()->count();
}

/**
 * @return list<string>
 */
function columnOrder(Testable $component): array
{
    return array_column($component->get('tableColumns'), 'name');
}

/**
 * @return list<string>
 */
function columnsBesideTitle(Testable $component, CrmEntity $entity): array
{
    return array_values(array_diff(columnOrder($component), [$entity->titleColumn()]));
}

function toggleableColumn(Testable $component, CrmEntity $entity): string
{
    return collect(columnsBesideTitle($component, $entity))
        ->first(fn (string $name): bool => (bool) $component->instance()->getTable()->getColumn($name)?->isToggleable());
}

/**
 * @return list<array<string, mixed>>
 */
function withTitleLast(Testable $component, CrmEntity $entity): array
{
    [$title, $rest] = collect($component->get('tableColumns'))->partition(fn (array $item): bool => $item['name'] === $entity->titleColumn());

    return [...$rest->values()->all(), ...$title->values()->all()];
}

it('moves a column before another and keeps the order on a new visit', function (string $page, CrmEntity $entity): void {
    $component = openList($page);
    $movable = columnsBesideTitle($component, $entity);
    [$first, $last] = [$movable[0], end($movable)];

    $component->call('moveTableColumn', $last, $first);

    $order = columnOrder($component);
    expect($order[0])->toBe($entity->titleColumn())
        ->and(array_search($last, $order, true))->toBe(array_search($first, $order, true) - 1);

    session()->flush();

    expect(columnOrder(openList($page)))->toBe($order);
})->with('column menu pages');

it('shows every attribute column on a first visit to a new workspace\'s list', function (string $page, CrmEntity $entity): void {
    $attributeColumns = array_filter(
        openList($page)->get('tableColumns'),
        fn (array $column): bool => str_starts_with($column['name'], 'custom_attributes.'),
    );

    expect($attributeColumns)->not->toBeEmpty()
        ->and(array_column($attributeColumns, 'isToggled', 'name'))->each->toBeTrue();
})->with('column menu pages');

it('never writes a custom attribute\'s sort order or its options\' order when a column moves', function (string $page, CrmEntity $entity): void {
    $snapshot = fn (): array => [
        CustomAttribute::query()->withoutGlobalScopes()->orderBy('id')->pluck('sort_order', 'id')->all(),
        CustomAttributeOption::query()->withoutGlobalScopes()->orderBy('id')->pluck('sort_order', 'id')->all(),
    ];
    $before = $snapshot();

    $component = openList($page);
    $movable = columnsBesideTitle($component, $entity);
    $component->call('moveTableColumn', end($movable), $movable[0])->call('moveTableColumn', $movable[0], null);

    expect($snapshot())->toBe($before);
})->with('column menu pages');

it('moves a column to the end when nothing follows it', function (string $page, CrmEntity $entity): void {
    $component = openList($page);
    $first = columnsBesideTitle($component, $entity)[0];

    $component->call('moveTableColumn', $first, null);

    expect(columnOrder($component))->toHaveCount(count(columnsBesideTitle($component, $entity)) + 1)
        ->and(last(columnOrder($component)))->toBe($first);
})->with('column menu pages');

it('hides a toggleable column and keeps it hidden on a new visit', function (string $page, CrmEntity $entity): void {
    $component = openList($page);
    $column = toggleableColumn($component, $entity);

    $component->call('hideTableColumn', $column);

    expect(collect($component->get('tableColumns'))->firstWhere('name', $column)['isToggled'])->toBeFalse();

    session()->flush();

    expect(collect(openList($page)->get('tableColumns'))->firstWhere('name', $column)['isToggled'])->toBeFalse();
})->with('column menu pages');

it('moves the title column and lands another column before it', function (string $page, CrmEntity $entity): void {
    $component = openList($page);
    $title = $entity->titleColumn();
    $last = last(columnOrder($component));

    $component->call('moveTableColumn', $title, null)->call('moveTableColumn', $last, $title);

    $order = columnOrder($component);
    expect(array_slice($order, -2))->toBe([$last, $title]);

    session()->flush();

    expect(columnOrder(openList($page)))->toBe($order);
})->with('column menu pages');

it('never hides the title column', function (string $page, CrmEntity $entity): void {
    $component = openList($page)->call('hideTableColumn', $entity->titleColumn());

    expect(collect($component->get('tableColumns'))->firstWhere('name', $entity->titleColumn())['isToggled'])->toBeTrue()
        ->and(columnMenuPreferences())->toBe(0);
})->with('column menu pages');

it('ignores a column the table does not have', function (string $page, CrmEntity $entity): void {
    $component = openList($page);
    $order = columnOrder($component);

    $component->call('moveTableColumn', 'custom_attributes.gone', columnsBesideTitle($component, $entity)[0])
        ->call('moveTableColumn', columnsBesideTitle($component, $entity)[0], 'custom_attributes.gone')
        ->call('hideTableColumn', 'custom_attributes.gone');

    expect(columnOrder($component))->toBe($order)
        ->and(columnMenuPreferences())->toBe(0);
})->with('column menu pages');

it('opens with the title column where the stored order put it', function (string $page, CrmEntity $entity): void {
    $columns = collect(withTitleLast(openList($page), $entity))
        ->map(fn (array $item): array => ['type' => $item['type'], 'name' => $item['name'], 'isToggled' => $item['isToggled']])
        ->all();

    TablePreference::factory()->for($this->user)->for($this->user->currentWorkspace)->create([
        'entity' => $entity,
        'state' => new TableStateData(columns: $columns),
    ]);

    expect(last(columnOrder(openList($page))))->toBe($entity->titleColumn());
})->with('column menu pages');

it('keeps the title column where the column manager puts it', function (string $page, CrmEntity $entity): void {
    $component = openList($page);

    $component->call('applyTableColumnManager', withTitleLast($component, $entity), true);

    expect(last(columnOrder($component)))->toBe($entity->titleColumn());
})->with('column menu pages');

it('stores a move on the applied view', function (): void {
    $view = SavedView::factory()->for($this->user)->for($this->user->currentWorkspace)->create([
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(sort: 'name:desc'),
    ]);
    $component = livewire(ListCompanies::class)->loadTable()->call('applySavedView', $view->getKey());
    $movable = columnsBesideTitle($component, CrmEntity::Company);

    expect($view->refresh()->state->columns)->toBe([]);

    $component->call('moveTableColumn', end($movable), $movable[0]);

    $stored = array_column($view->refresh()->state->columns, 'name');

    expect($stored)->toBe(columnOrder($component))
        ->and($stored)->toContain(end($movable));
});

it('tells the browser which headers hide', function (string $page, CrmEntity $entity): void {
    $component = openList($page);
    $table = $component->instance()->getTable();
    $title = $table->getColumn($entity->titleColumn())->getExtraHeaderAttributes();
    $toggleable = $table->getColumn(toggleableColumn($component, $entity))->getExtraHeaderAttributes();

    expect($title)->toMatchArray(['data-column-hideable' => '0'])
        ->and($toggleable)->toMatchArray(['data-column-hideable' => '1']);
})->with('column menu pages');

it('applies a view that stored the title column elsewhere as stored and leaves it as stored', function (string $page, CrmEntity $entity): void {
    $columns = collect(withTitleLast(openList($page), $entity))
        ->map(fn (array $item): array => ['type' => $item['type'], 'name' => $item['name'], 'isToggled' => $item['isToggled']])
        ->all();
    $view = SavedView::factory()->for($this->user)->for($this->user->currentWorkspace)->create([
        'entity' => $entity,
        'state' => new TableStateData(columns: $columns),
    ]);

    $component = openList($page)->call('applySavedView', $view->getKey());

    expect(last(columnOrder($component)))->toBe($entity->titleColumn())
        ->and(array_column($view->refresh()->state->columns, 'name'))->toBe(array_column($columns, 'name'));
})->with('column menu pages');

/**
 * @return list<string>
 */
function pinnedColumns(Testable $component): array
{
    return $component->get('tablePinnedColumns');
}

/**
 * @return list<string>
 */
function shownColumns(Testable $component, CrmEntity $entity): array
{
    return collect($component->get('tableColumns'))
        ->filter(fn (array $item): bool => $item['isToggled'] && $item['name'] !== $entity->titleColumn())
        ->pluck('name')
        ->values()
        ->all();
}

/**
 * @return list<array{type: string, name: string, isToggled: bool}>
 */
function storedColumns(Testable $component): array
{
    return collect($component->get('tableColumns'))
        ->map(fn (array $item): array => ['type' => $item['type'], 'name' => $item['name'], 'isToggled' => $item['isToggled']])
        ->all();
}

it('pins a column and keeps it on a new visit', function (string $page, CrmEntity $entity): void {
    $component = openList($page);
    $column = shownColumns($component, $entity)[2];

    $component->call('pinTableColumn', $column);

    expect(pinnedColumns($component))->toBe([$column])
        ->and(columnOrder($component)[0])->toBe($column);

    $order = columnOrder($component);
    session()->flush();
    $fresh = openList($page);

    expect(pinnedColumns($fresh))->toBe([$column])
        ->and(columnOrder($fresh))->toBe($order);
})->with('column menu pages');

it('pins columns in the order they were pinned and unpins to the first unpinned position', function (string $page, CrmEntity $entity): void {
    $component = openList($page);
    [, $a, $b] = shownColumns($component, $entity);

    $component->call('pinTableColumn', $b)->call('pinTableColumn', $a);

    expect(array_slice(columnOrder($component), 0, 2))->toBe([$b, $a]);

    $component->call('unpinTableColumn', $b);

    expect(pinnedColumns($component))->toBe([$a])
        ->and(columnOrder($component)[1])->toBe($b);
})->with('column menu pages');

it('pins and unpins the title column like any other column', function (string $page, CrmEntity $entity): void {
    $component = openList($page);
    $title = $entity->titleColumn();
    $column = shownColumns($component, $entity)[0];

    $component->call('pinTableColumn', $title);

    expect(pinnedColumns($component))->toBe([$title]);

    $component->call('pinTableColumn', $column)->call('unpinTableColumn', $title);

    expect(pinnedColumns($component))->toBe([$column])
        ->and(array_slice(columnOrder($component), 0, 2))->toBe([$column, $title]);
})->with('column menu pages');

it('unpins a column when it is hidden', function (string $page, CrmEntity $entity): void {
    $component = openList($page);
    $column = toggleableColumn($component, $entity);

    $component->call('pinTableColumn', $column)->call('hideTableColumn', $column);

    expect(pinnedColumns($component))->toBe([]);

    TablePreference::query()->withoutGlobalScopes()->delete();
    $component = openList($page)->call('pinTableColumn', $column);

    $component->call('applyTableColumnManager', array_map(
        fn (array $item): array => $item['name'] === $column ? [...$item, 'isToggled' => false] : $item,
        $component->get('tableColumns'),
    ), true);

    expect(pinnedColumns($component))->toBe([]);
})->with('column menu pages');

it('keeps a column on its side of the pins when the column manager moves it', function (string $page, CrmEntity $entity): void {
    $component = openList($page);
    [$pinned, $unpinned] = shownColumns($component, $entity);

    $component->call('pinTableColumn', $pinned);

    $columns = collect($component->get('tableColumns'));
    [$moved, $rest] = $columns->partition(fn (array $item): bool => $item['name'] === $unpinned);

    $component->call('applyTableColumnManager', [...$moved->values()->all(), ...$rest->values()->all()], true);

    expect(array_slice(columnOrder($component), 0, 2))->toBe([$pinned, $unpinned]);
})->with('column menu pages');

it('never moves a pinned column', function (string $page, CrmEntity $entity): void {
    $component = openList($page);
    [$first, $second] = shownColumns($component, $entity);

    $component->call('pinTableColumn', $first)->call('pinTableColumn', $second);
    $order = columnOrder($component);

    $component->call('moveTableColumn', $first, null)->call('moveTableColumn', $second, $first);

    expect(columnOrder($component))->toBe($order)
        ->and(pinnedColumns($component))->toBe([$first, $second]);
})->with('column menu pages');

it('clears the pins when the column manager resets the columns', function (string $page, CrmEntity $entity): void {
    $component = openList($page);
    $defaultOrder = columnOrder($component);
    $column = shownColumns($component, $entity)[2];

    $component->call('pinTableColumn', $column)->call('resetTableColumnManager');

    expect(pinnedColumns($component))->toBe([])
        ->and(columnOrder($component))->toBe($defaultOrder)
        ->and($component->instance()->getTable()->getColumn($column)->getExtraHeaderAttributes())->toMatchArray(['data-column-pinned' => '0']);

    session()->flush();

    expect(pinnedColumns(openList($page)))->toBe([]);
})->with('column menu pages');

it('drops a pin for a column the table no longer has', function (string $page, CrmEntity $entity): void {
    $title = $entity->titleColumn();
    $component = openList($page);
    $column = shownColumns($component, $entity)[0];

    TablePreference::factory()->for($this->user)->for($this->user->currentWorkspace)->create([
        'entity' => $entity,
        'state' => new TableStateData(columns: storedColumns($component), pinned: [$title, 'custom_attributes.gone', $column]),
    ]);

    $component = openList($page);

    expect(pinnedColumns($component))->toBe([$title, $column]);

    TablePreference::query()->withoutGlobalScopes()->delete();
    $component = openList($page)->call('pinTableColumn', 'custom_attributes.gone');

    expect(pinnedColumns($component))->toBe([])
        ->and(columnMenuPreferences())->toBe(0);
})->with('column menu pages');

it('restores the pins a view was saved with and stores them when they change', function (): void {
    $view = SavedView::factory()->for($this->user)->for($this->user->currentWorkspace)->create([
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(pinned: ['name', 'creator.name']),
    ]);

    $component = livewire(ListCompanies::class)->loadTable()->call('applySavedView', $view->getKey());

    expect(pinnedColumns($component))->toBe(['name', 'creator.name'])
        ->and(array_slice(columnOrder($component), 0, 2))->toBe(['name', 'creator.name'])
        ->and($view->refresh()->state->pinned)->toBe(['name', 'creator.name']);

    $component->call('unpinTableColumn', 'creator.name');

    expect($view->refresh()->state->pinned)->toBe(['name']);
});

it('marks the pins of a view in the render that applied it and clears them in the render that left it', function (): void {
    $view = SavedView::factory()->for($this->user)->for($this->user->currentWorkspace)->create([
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(pinned: ['name', 'creator.name']),
    ]);
    $component = livewire(ListCompanies::class)->loadTable();
    $pinned = fn (string $column): string => $component->instance()->getTable()->getColumn($column)->getExtraHeaderAttributes()['data-column-pinned'];

    $component->call('applySavedView', $view->getKey());

    expect($pinned('name'))->toBe('1')
        ->and($pinned('creator.name'))->toBe('1');

    $component->call('applyOwnTable');

    expect($pinned('name'))->toBe('0')
        ->and($pinned('creator.name'))->toBe('0');
});

it('marks pinned headers and cells in the render that pinned them', function (string $page, CrmEntity $entity): void {
    $component = openList($page);
    [$pinned, $unpinned] = shownColumns($component, $entity);

    $component->call('pinTableColumn', $pinned);

    $table = $component->instance()->getTable();

    expect($table->getColumn($pinned)->getExtraHeaderAttributes())->toMatchArray(['data-column-pinned' => '1'])
        ->and($table->getColumn($pinned)->getExtraCellAttributes())->toMatchArray(['data-column-pinned' => '1'])
        ->and($table->getColumn($unpinned)->getExtraHeaderAttributes())->toMatchArray(['data-column-pinned' => '0'])
        ->and($table->getColumn($entity->titleColumn())->getExtraHeaderAttributes())->toMatchArray(['data-column-pinned' => '0']);
})->with('column menu pages');

function columnLabelText(Testable $component, string $column): string
{
    return trim(strip_tags((string) $component->instance()->getTable()->getColumn($column)->getLabel()));
}

function columnManagerLabel(Testable $component, string $column): string
{
    return trim(strip_tags((string) collect($component->get('tableColumns'))->firstWhere('name', $column)['label']));
}

it('renames a column for the member in the header and the column manager, and keeps it on a new visit', function (string $page, CrmEntity $entity): void {
    $component = openList($page);
    $column = columnsBesideTitle($component, $entity)[0];

    $component->callAction('editTableColumnLabel', data: ['label' => '  Owner of record  '], arguments: ['column' => $column])
        ->assertHasNoActionErrors();

    expect(columnLabelText($component, $column))->toBe('Owner of record')
        ->and(columnManagerLabel($component, $column))->toBe('Owner of record');

    session()->flush();
    $revisit = openList($page);

    expect(columnLabelText($revisit, $column))->toBe('Owner of record')
        ->and(columnManagerLabel($revisit, $column))->toBe('Owner of record');
})->with('column menu pages');

it('escapes markup in a column label in the header and the column manager', function (): void {
    $component = livewire(ListCompanies::class)->loadTable();

    $component->callAction('editTableColumnLabel', data: ['label' => '<img src=x onerror=alert(1)>'], arguments: ['column' => 'created_at']);

    $managerLabel = (string) collect($component->get('tableColumns'))->firstWhere('name', 'created_at')['label'];

    expect($managerLabel)->toContain('&lt;img src=x onerror=alert(1)&gt;')->not->toContain('<img src=x')
        ->and($component->html())->toContain('&lt;img src=x onerror=alert(1)&gt;')->not->toContain('<img src=x');
});

it('puts the original name back when the label is cleared', function (): void {
    $component = livewire(ListCompanies::class)->loadTable();
    $original = columnLabelText($component, 'created_at');

    $component->callAction('editTableColumnLabel', data: ['label' => 'Added'], arguments: ['column' => 'created_at'])
        ->callAction('editTableColumnLabel', data: ['label' => ''], arguments: ['column' => 'created_at'])
        ->assertHasNoActionErrors();

    expect(columnLabelText($component, 'created_at'))->toBe($original)
        ->and(TablePreference::query()->withoutGlobalScopes()->sole()->state->labels)->toBe([]);
});

it('refuses a label longer than 60 characters', function (): void {
    livewire(ListCompanies::class)
        ->loadTable()
        ->callAction('editTableColumnLabel', data: ['label' => str_repeat('a', 61)], arguments: ['column' => 'created_at'])
        ->assertHasActionErrors(['label' => 'max']);

    expect(columnMenuPreferences())->toBe(0);
});

it('renames the title column for the member and keeps it on a new visit', function (string $page, CrmEntity $entity): void {
    openList($page)
        ->callAction('editTableColumnLabel', data: ['label' => 'Record name'], arguments: ['column' => $entity->titleColumn()])
        ->assertHasNoActionErrors();

    session()->flush();
    $revisit = openList($page);

    expect(columnLabelText($revisit, $entity->titleColumn()))->toBe('Record name')
        ->and(columnManagerLabel($revisit, $entity->titleColumn()))->toBe('Record name');
})->with('column menu pages');

it('never renames a column the table does not have', function (): void {
    livewire(ListCompanies::class)
        ->loadTable()
        ->callAction('editTableColumnLabel', data: ['label' => 'Renamed'], arguments: ['column' => 'custom_attributes.gone']);

    expect(columnMenuPreferences())->toBe(0);
});

it('carries labels in a saved view and stores a changed one', function (): void {
    $view = SavedView::factory()->for($this->user)->for($this->user->currentWorkspace)->create([
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(labels: ['created_at' => 'Added']),
    ]);

    $component = livewire(ListCompanies::class)->loadTable()->call('applySavedView', $view->getKey());

    expect(columnLabelText($component, 'created_at'))->toBe('Added')
        ->and($view->refresh()->state->labels)->toBe(['created_at' => 'Added']);

    $component->callAction('editTableColumnLabel', data: ['label' => 'Joined'], arguments: ['column' => 'created_at']);

    expect($view->refresh()->state->labels)->toBe(['created_at' => 'Joined']);
});

it('ignores a saved label for a column the table no longer has', function (): void {
    $columns = collect(livewire(ListCompanies::class)->loadTable()->get('tableColumns'))
        ->map(fn (array $item): array => ['type' => $item['type'], 'name' => $item['name'], 'isToggled' => $item['isToggled']])
        ->all();
    TablePreference::factory()->for($this->user)->for($this->user->currentWorkspace)->create([
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(columns: $columns, labels: ['custom_attributes.gone' => 'Gone', 'created_at' => 'Added']),
    ]);

    $component = livewire(ListCompanies::class)->loadTable();

    expect(columnLabelText($component, 'created_at'))->toBe('Added')
        ->and(array_keys($component->get('tableColumnLabels')))->toBe(['created_at']);
});

it('opens the label editor with the name the column shows and stores nothing for the original name', function (): void {
    $component = livewire(ListCompanies::class)->loadTable();
    $original = columnLabelText($component, 'created_at');

    $component->mountAction('editTableColumnLabel', ['column' => 'created_at'])
        ->assertActionDataSet(['label' => $original])
        ->callMountedAction()
        ->callAction('editTableColumnLabel', data: ['label' => 'Added'], arguments: ['column' => 'created_at'])
        ->mountAction('editTableColumnLabel', ['column' => 'created_at'])
        ->assertActionDataSet(['label' => 'Added'])
        ->callMountedAction()
        ->callAction('editTableColumnLabel', data: ['label' => $original], arguments: ['column' => 'created_at']);

    expect(TablePreference::query()->withoutGlobalScopes()->sole()->state->labels)->toBe([]);
});

it('names the column menu for assistive technology', function (): void {
    Filament::bootCurrentPanel();

    livewire(ListCompanies::class)->loadTable()->assertSeeHtmlInOrder(['role="menu"', 'aria-label="Column options"']);
});

function columnIsShown(Testable $component, string $column): bool
{
    return collect($component->get('tableColumns'))->firstWhere('name', $column)['isToggled'];
}

it('hides and shows a column from view settings', function (): void {
    $component = livewire(ListCompanies::class)->loadTable()->call('toggleTableColumn', 'created_at');
    $before = columnIsShown($component, 'created_at');

    $component->call('toggleTableColumn', 'created_at');

    expect(columnIsShown($component, 'created_at'))->toBe(! $before);
});

it('never hides the title column from view settings', function (string $page, CrmEntity $entity): void {
    $component = openList($page)->call('toggleTableColumn', $entity->titleColumn());

    expect(columnIsShown($component, $entity->titleColumn()))->toBeTrue();
})->with('column menu pages');

it('ignores a column the table does not have in view settings', function (): void {
    $component = livewire(ListCompanies::class)->loadTable();
    $before = $component->get('tableColumns');

    $component->call('toggleTableColumn', 'custom_attributes.gone');

    expect($component->get('tableColumns'))->toBe($before);
});

it('lists a hidden column in the add attribute panel and shows it again at the end', function (): void {
    Filament::bootCurrentPanel();
    $component = livewire(ListCompanies::class)->loadTable();
    $first = columnsBesideTitle($component, CrmEntity::Company)[0];

    $component->call('toggleTableColumn', $first);

    expect($component->html())->toContain('Show '.columnLabelText($component, $first));

    $component->call('toggleTableColumn', $first);

    expect(columnIsShown($component, $first))->toBeTrue()
        ->and(last(columnOrder($component)))->toBe($first);
});

it('draws each column icon once in a sprite and points every cell label at it', function (): void {
    Filament::bootCurrentPanel();
    Company::factory()->count(2)->recycle($this->user)->create();

    $component = openList(ListCompanies::class);
    $html = $component->html();
    $iconId = $component->instance()->getId().'-column-icon-created_at';
    $header = new Crawler($html)->filter('thead [class~="fi-ta-header-cell-created-at"]');

    $dotted = collect($component->get('tableColumns'))->first(fn (array $item): bool => $item['isToggled'] && str_contains($item['name'], '.'))['name'];

    expect(substr_count($html, '<symbol id="'.$iconId.'"'))->toBe(1)
        ->and(substr_count($html, '<svg class="lucide fi-icon fi-size-sm" aria-hidden="true"><use href="#'.$iconId.'">'))->toBe(2)
        ->and($html)->not->toMatch('/<symbol[^>]*\\sstroke-width=/')
        ->and($html)->toContain('<symbol id="'.$component->instance()->getId().'-column-icon-'.str_replace('.', '-', $dotted).'"')
        ->and($html)->not->toContain('-column-icon-'.$dotted.'"')
        ->and($header->filter('svg path')->count())->toBeGreaterThan(0)
        ->and($header->filter('svg use')->count())->toBe(0);
});

it('draws a hidden column icon inline in the add panel after the rows render', function (): void {
    Filament::bootCurrentPanel();
    Company::factory()->recycle($this->user)->create();

    $component = openList(ListCompanies::class)->call('toggleTableColumn', 'created_at');
    $html = $component->html();
    $menu = (string) $component->instance()->getAddColumnMenu()?->toHtml();
    $label = new Crawler($menu)->filter('[data-attribute="created_at"] .fi-view-settings-label');

    expect($label->count())->toBe(1)
        ->and($label->filter('svg path')->count())->toBeGreaterThan(0)
        ->and($label->filter('svg use')->count())->toBe(0)
        ->and($html)->not->toContain('<symbol id="'.$component->instance()->getId().'-column-icon-created_at"');
});

it('draws no column manager trigger in the toolbar', function (): void {
    expect(livewire(ListCompanies::class)->instance()->getTable()->hasColumnManager())->toBeFalse();
});

it('shows a renamed column with its new label in view settings', function (): void {
    Filament::bootCurrentPanel();
    $component = livewire(ListCompanies::class)->loadTable();
    $column = columnsBesideTitle($component, CrmEntity::Company)[0];

    $component->callAction('editTableColumnLabel', data: ['label' => 'Owner of record'], arguments: ['column' => $column]);

    expect($component->html())->toContain('aria-label="Options for Owner of record"');
});

it('draws every view settings row with its icon and a menu button and no eye button', function (string $page, CrmEntity $entity): void {
    Filament::bootCurrentPanel();
    $rows = new Crawler(openList($page)->html())->filter('[data-view-settings] .fi-view-settings-row');

    expect($rows->count())->toBeGreaterThan(1);

    $rows->each(function (Crawler $row) use ($entity): void {
        expect($row->filter('.fi-view-settings-label .fi-icon')->count())->toBe(1)
            ->and($row->filter('[data-view-settings-menu]')->count())->toBe(1)
            ->and($row->filter('[data-view-settings-toggle]')->count())->toBe(0)
            ->and($row->attr('data-column') !== $entity->titleColumn() || $row->attr('data-column-locked') !== null)->toBeTrue();
    });
})->with('column menu pages');

it('words the row menu and the header menu from the same keys', function (): void {
    Filament::bootCurrentPanel();
    $html = livewire(ListCompanies::class)->loadTable()->html();

    expect(substr_count($html, 'Edit column label'))->toBe(2)
        ->and(substr_count($html, 'Hide from view'))->toBe(2)
        ->and($html)->not->toContain('Change attribute label')->not->toContain('Remove column');
});

it('escapes markup in a column label in view settings', function (): void {
    Filament::bootCurrentPanel();
    $component = livewire(ListCompanies::class)->loadTable();

    $component->callAction('editTableColumnLabel', data: ['label' => '<img src=x onerror=alert(1)>'], arguments: ['column' => 'created_at']);

    $html = $component->html();
    $panel = new Crawler($html)->filter('[data-view-settings]');

    expect($panel)->toHaveCount(1)
        ->and($panel->html())->toContain('&lt;img src=x onerror=alert(1)&gt;')->not->toContain('<img src=x')
        ->and($html)->not->toContain('<img src=x');
});

it('lists the pinned columns first in view settings and marks them', function (): void {
    Filament::bootCurrentPanel();
    $component = livewire(ListCompanies::class)->loadTable()->call('pinTableColumn', 'created_at');

    $component->assertSeeHtmlInOrder(['data-column="created_at"', 'data-column-pinned', 'data-column="name"']);
});

it('words the add attribute search with the list page entity', function (string $page, CrmEntity $entity, string $label): void {
    Filament::bootCurrentPanel();

    openList($page)->assertSeeHtml('placeholder="Search '.$label.' attributes…"');
})->with([
    'companies' => [ListCompanies::class, CrmEntity::Company, 'company'],
    'people' => [ListPeople::class, CrmEntity::People, 'person'],
    'opportunities' => [ListOpportunities::class, CrmEntity::Opportunity, 'opportunity'],
    'tasks' => [ManageTasks::class, CrmEntity::Task, 'task'],
    'notes' => [ManageNotes::class, CrmEntity::Note, 'note'],
]);

it('offers every hidden toggleable attribute in the add panel and never a main column', function (string $page, CrmEntity $entity): void {
    Filament::bootCurrentPanel();
    $component = openList($page);
    $hidden = columnsBesideTitle($component, $entity);
    $toggleable = array_values(array_filter($hidden, fn (string $column): bool => $component->instance()->getTable()->getColumn($column)->isToggleable()));

    foreach ($toggleable as $column) {
        $component->call('hideTableColumn', $column);
    }

    $items = new Crawler($component->html())->filter('[data-view-settings-add-panel] [data-view-settings-add-item]');

    expect($items->each(fn (Crawler $item): ?string => $item->attr('data-attribute')))->toEqualCanonicalizing($toggleable)
        ->and($items->each(fn (Crawler $item): ?string => $item->attr('data-attribute')))->not->toContain($entity->titleColumn());
})->with('column menu pages');

it('never offers a main column in the add panel even when its state says hidden', function (): void {
    Filament::bootCurrentPanel();
    $component = livewire(ListPeople::class)->loadTable();
    $table = $component->instance()->getTable();
    $locked = array_values(array_filter(columnOrder($component), fn (string $column): bool => ! $table->getColumn($column)->isToggleable()));

    expect($locked)->not->toBeEmpty();

    $component->set('tableColumns', array_map(
        fn (array $item): array => in_array($item['name'], $locked, true) ? [...$item, 'isToggled' => false] : $item,
        $component->get('tableColumns'),
    ));

    $items = new Crawler($component->html())->filter('[data-view-settings-add-panel] [data-view-settings-add-item]')
        ->each(fn (Crawler $item): ?string => $item->attr('data-attribute'));

    expect($items)->not->toContain(...$locked);
});

it('tells the member every attribute is in the view once none is hidden', function (): void {
    Filament::bootCurrentPanel();
    $component = livewire(ListCompanies::class)->loadTable();

    foreach (columnsBesideTitle($component, CrmEntity::Company) as $column) {
        if (! columnIsShown($component, $column) && $component->instance()->getTable()->getColumn($column)->isToggleable()) {
            $component->call('toggleTableColumn', $column);
        }
    }

    $component->assertSeeText('Every attribute is already in this view');
    $component->call('hideTableColumn', 'created_at')->assertDontSeeText('Every attribute is already in this view');
});

function newAttributeColumns(Testable $component, array $before): array
{
    return array_values(array_diff(columnOrder($component), $before));
}

function customAttributeCount(): int
{
    return CustomAttribute::query()->withoutGlobalScopes()->where('system_defined', false)->count();
}

it('adds a text attribute as a shown column at the end of the view, on the same component and on a fresh mount', function (string $page, CrmEntity $entity): void {
    $component = openList($page);
    $before = columnOrder($component);

    $component->callAction('createTableAttribute', data: ['name' => 'Lead score', 'type' => 'text'])
        ->assertHasNoActionErrors()
        ->assertNotified('Lead score added to this view');

    $added = newAttributeColumns($component, $before);

    expect($added)->toHaveCount(1)
        ->and(last(columnOrder($component)))->toBe($added[0])
        ->and(columnIsShown($component, $added[0]))->toBeTrue()
        ->and($component->instance()->getTable()->getColumn($added[0]))->not->toBeNull();

    $fresh = openList($page);

    expect(columnOrder($fresh))->toContain($added[0])
        ->and(columnIsShown($fresh, $added[0]))->toBeTrue();
})->with('column menu pages');

it('stores an added attribute on the active saved view and leaves another view as it was', function (): void {
    $stored = storedColumns(livewire(ListCompanies::class)->loadTable());
    [$viewA, $viewB] = collect(['A view', 'B view'])->map(fn (string $name): SavedView => SavedView::factory()->for($this->user)->for($this->user->currentWorkspace)->create([
        'name' => $name,
        'entity' => CrmEntity::Company,
        'state' => new TableStateData(columns: $stored),
    ]))->all();
    $component = livewire(ListCompanies::class)->loadTable()->call('applySavedView', $viewA->getKey());

    expect($viewA->refresh()->state->columns)->toHaveSameSize($stored);

    $component->callAction('createTableAttribute', data: ['name' => 'Lead score', 'type' => 'text']);

    expect(array_column($viewA->refresh()->state->columns, 'name'))->toHaveCount(count($stored) + 1)
        ->and($viewB->refresh()->state->columns)->toHaveSameSize($stored);

    $component->call('applySavedView', $viewB->getKey());

    expect($viewA->refresh()->state->columns)->toHaveCount(count($stored) + 1)
        ->and($viewB->refresh()->state->columns)->toHaveSameSize($stored);
});

it('adds a select attribute with its three options', function (): void {
    $component = livewire(ListCompanies::class)->loadTable();
    $before = columnOrder($component);

    $component->callAction('createTableAttribute', data: ['name' => 'Tier', 'type' => 'select', 'options' => [['name' => 'Gold'], ['name' => 'Silver'], ['name' => 'Bronze']]])
        ->assertHasNoActionErrors();

    $field = CustomAttribute::query()->where('entity_type', 'company')->where('name', 'Tier')->sole();

    expect($field->options->pluck('name')->all())->toBe(['Gold', 'Silver', 'Bronze'])
        ->and(newAttributeColumns($component, $before))->toHaveCount(1);
});

it('adds a record attribute linked to companies', function (): void {
    $component = livewire(ListPeople::class)->loadTable();
    $before = columnOrder($component);

    $component->callAction('createTableAttribute', data: ['name' => 'Employer', 'type' => 'record', 'lookup_type' => 'company'])
        ->assertHasNoActionErrors();

    expect(CustomAttribute::query()->where('entity_type', 'people')->where('name', 'Employer')->sole()->targetEntityType())->toBe('company')
        ->and(newAttributeColumns($component, $before))->toHaveCount(1);
});

it('takes the entity from the list and never from the form', function (): void {
    livewire(ListCompanies::class)->loadTable()->callAction('createTableAttribute', data: ['name' => 'Lead score', 'type' => 'text', 'entity_type' => 'people']);

    expect(CustomAttribute::query()->where('name', 'Lead score')->sole()->entity_type)->toBe('company');
});

it('shows the validator error on the name and creates nothing for a duplicate', function (): void {
    $component = livewire(ListCompanies::class)->loadTable()->callAction('createTableAttribute', data: ['name' => 'Lead score', 'type' => 'text']);
    $count = customAttributeCount();
    $columns = columnOrder($component);

    $component->callAction('createTableAttribute', data: ['name' => 'lead score', 'type' => 'text'])
        ->assertHasActionErrors(['name' => 'An attribute named lead score already exists.']);

    expect(customAttributeCount())->toBe($count)
        ->and(columnOrder($component))->toBe($columns);
});

it('drops options and a linked entity the chosen type does not take', function (): void {
    livewire(ListCompanies::class)
        ->loadTable()
        ->callAction('createTableAttribute', data: ['name' => 'Lead score', 'type' => 'text', 'options' => [['name' => 'Gold']], 'lookup_type' => 'company'])
        ->assertHasNoActionErrors();

    $field = CustomAttribute::query()->where('entity_type', 'company')->where('name', 'Lead score')->sole();

    expect($field->options)->toHaveCount(0)
        ->and($field->targetEntityType())->toBeNull();
});

it('shows a repeated option on its own row', function (): void {
    $count = customAttributeCount();

    livewire(ListCompanies::class)
        ->loadTable()
        ->mountAction('createTableAttribute')
        ->set('mountedActions.0.data', ['name' => 'Tier', 'type' => 'select', 'options' => ['a' => ['name' => 'Gold'], 'b' => ['name' => 'gold']]])
        ->callMountedAction()
        ->assertHasActionErrors(['options.b.name' => 'This option is already listed.']);

    expect(customAttributeCount())->toBe($count);
});

it('tells the member the attribute limit is reached on the name', function (): void {
    $limit = CustomAttribute::query()->where('entity_type', 'company')->count();
    config(['chat.max_custom_attributes_per_entity' => $limit]);
    $count = customAttributeCount();

    livewire(ListCompanies::class)
        ->loadTable()
        ->callAction('createTableAttribute', data: ['name' => 'Tier', 'type' => 'text'])
        ->assertHasActionErrors(['name' => "The attribute limit for this list is {$limit}."]);

    expect(customAttributeCount())->toBe($count);
});

function actAsMember(object $test): void
{
    $member = User::factory()->create();
    $test->user->currentWorkspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $member->switchWorkspace($test->user->currentWorkspace);
    $test->actingAs($member->fresh());
    Filament::setTenant($test->user->currentWorkspace);
}

it('does not open the create attribute modal for a member who calls the action directly', function (): void {
    actAsMember($this);
    $count = customAttributeCount();

    $component = livewire(ListCompanies::class)->loadTable()->call('mountAction', 'createTableAttribute');

    expect($component->get('mountedActions'))->toBeEmpty()
        ->and(customAttributeCount())->toBe($count);
});

it('creates nothing when a member forges a submit of the create attribute action', function (): void {
    actAsMember($this);
    $count = customAttributeCount();

    livewire(ListCompanies::class)
        ->loadTable()
        ->set('mountedActions', [['name' => 'createTableAttribute', 'arguments' => [], 'context' => [], 'data' => ['name' => 'Lead score', 'type' => 'text']]])
        ->call('callMountedAction');

    expect(customAttributeCount())->toBe($count);
});

it('pins the create attribute button below the add panel list for an owner and hides it from a member', function (): void {
    Filament::bootCurrentPanel();
    $owner = new Crawler(livewire(ListCompanies::class)->loadTable()->html());

    expect($owner->filter('[data-view-settings-add-panel] > .fi-view-settings-footer [data-view-settings-create]')->count())->toBe(1)
        ->and($owner->filter('[data-view-settings-add-panel] .fi-view-settings-scroll [data-view-settings-create]')->count())->toBe(0)
        ->and(trim($owner->filter('[data-view-settings-create]')->text()))->toBe('Create new attribute');

    actAsMember($this);

    expect(new Crawler(livewire(ListCompanies::class)->loadTable()->html())->filter('[data-view-settings-create]')->count())->toBe(0);
});

it('opens the create attribute form on the type picked from the Add column menu, and leaves it changeable', function (): void {
    livewire(ListCompanies::class)
        ->loadTable()
        ->mountAction('createTableAttribute', ['type' => 'select'])
        ->assertActionDataSet(['type' => 'select']);

    $component = livewire(ListCompanies::class)->loadTable();
    $before = columnOrder($component);

    $component->callAction('createTableAttribute', data: ['name' => 'Lead score', 'type' => 'number'], arguments: ['type' => 'select'])
        ->assertHasNoActionErrors();

    expect(CustomAttribute::query()->where('entity_type', 'company')->where('name', 'Lead score')->sole()->type)->toBe('number')
        ->and(newAttributeColumns($component, $before))->toHaveCount(1);
});

it('falls back to text when the Add column menu sends a type that cannot be created', function (string|array $type): void {
    livewire(ListCompanies::class)
        ->loadTable()
        ->mountAction('createTableAttribute', ['type' => $type])
        ->assertActionDataSet(['type' => 'text']);
})->with(['unknown' => 'nope', 'empty' => '', 'not a string' => [['select']], 'retired' => 'file-upload']);

it('puts the Add column button in the actions column header and its menu beside the table', function (): void {
    Filament::bootCurrentPanel();
    Company::factory()->recycle($this->user)->create();

    $component = openList(ListCompanies::class);
    $hidden = collect($component->get('tableColumns'))->firstWhere(fn (array $item): bool => ! $item['isToggled'] && $item['isToggleable']);
    $page = new Crawler($component->html());

    expect($hidden)->not->toBeNull()
        ->and($page->filter('thead th > .fi-ta-add-column [data-add-column-trigger]')->count())->toBe(1)
        ->and($page->filter('table [data-add-column]')->count())->toBe(0)
        ->and($page->filter('[data-add-column] [data-add-column-create]')->count())->toBe(1)
        ->and($page->filter('[data-add-column] [data-add-column-type]')->count())->toBeGreaterThan(0)
        ->and($page->filter("[data-add-column] [data-attribute=\"{$hidden['name']}\"]")->count())->toBe(1);
});

it('offers no Add column button to a member when every attribute is already shown', function (): void {
    Filament::bootCurrentPanel();
    Company::factory()->recycle($this->user)->create();
    actAsMember($this);

    $component = openList(ListCompanies::class);

    collect($component->get('tableColumns'))
        ->filter(fn (array $item): bool => ! $item['isToggled'] && $item['isToggleable'])
        ->each(fn (array $item) => $component->call('toggleTableColumn', $item['name']));

    $page = new Crawler($component->html());

    expect($page->filter('[data-add-column-trigger]')->count())->toBe(0)
        ->and($page->filter('[data-add-column]')->count())->toBe(0);
});

it('words the Add column search in the noun as the language spells it', function (): void {
    $this->user->forceFill(['locale' => 'de'])->save();
    Locales::apply('de');
    Filament::bootCurrentPanel();
    Company::factory()->recycle($this->user)->create();

    $search = new Crawler(openList(ListCompanies::class)->html())->filter('[data-add-column] [data-add-column-search]');

    expect($search->attr('placeholder'))->toBe('Attribute für Unternehmen suchen…');
});
