<?php

declare(strict_types=1);

namespace App\Services\Companies;

use App\Actions\Views\CreateSavedView;
use App\Actions\Views\SaveTableState;
use App\Data\CompanyTableRows;
use App\Data\OpenedTable;
use App\Data\TableColumn;
use App\Data\TableStateData;
use App\Enums\CrmEntity;
use App\Enums\SavedViewType;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Filament\Tables\FilterBar\FilterField;
use App\Filament\Tables\FilterBar\FilterFieldCatalog;
use App\Filament\Tables\FilterBar\FilterRuleCompiler;
use App\Filament\Tables\FilterBar\FilterRules;
use App\Filament\Tables\FilterBar\SortList;
use App\Filament\Tables\ResizableColumns;
use App\Models\Company;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\ViewerZone;
use App\Queries\Views\StoredTablePreferenceQuery;
use App\Queries\Views\VisibleSavedViewsQuery;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

final readonly class CompaniesTable
{
    public const array PAGE_SIZES = [25, 50, 100];

    public const int MAX_SELECTED = 5000;

    public function __construct(
        private CompanyColumns $columns,
        private StoredTablePreferenceQuery $preferences,
        private VisibleSavedViewsQuery $savedViews,
        private SaveTableState $save,
        private CreateSavedView $create,
    ) {}

    public function workspace(): Workspace
    {
        $workspace = Filament::getTenant();
        abort_unless($workspace instanceof Workspace, 404);

        return $workspace;
    }

    public function company(string $id): Company
    {
        return Company::withTrashed()->whereBelongsTo($this->workspace())->findOrFail($id);
    }

    public function companyWithValues(string $id): Company
    {
        return $this->company($id)->load(['accountOwner', 'media', 'domainValue', 'customAttributeValues.customAttribute.options']);
    }

    /**
     * @param  array<array-key, mixed>  $query
     */
    public function open(User $user, Workspace $workspace, array $query, bool $isBareArrival): OpenedTable
    {
        $views = $this->views($user, $workspace);
        $preference = $this->preferences->get($user, $workspace, CrmEntity::Company);
        $stored = $preference instanceof TablePreference && $preference->state->columns !== [] ? $preference : null;
        $order = $this->order($views, $preference);
        $first = $views->find($order[0]);
        $opensFirst = $first instanceof SavedView && ($isBareArrival || ! $stored instanceof TablePreference);
        $view = $opensFirst ? $first : $views->find($stored?->active_view_id);

        $isUntouched = $stored instanceof TablePreference && $stored->state->withoutWidths()->hash() === $stored->applied_view_hash;
        $state = $view instanceof SavedView && ($opensFirst || $isUntouched) ? $this->viewState($view, $preference) : $stored->state ?? new TableStateData;
        $state = $this->normalized($user, $workspace, $this->withQuery($state, $query));

        if ($opensFirst && $stored instanceof TablePreference && (! $isUntouched || $stored->active_view_id !== $first->getKey())) {
            $this->save->execute($user, $workspace, CrmEntity::Company, $state, $first, $state->withoutWidths()->hash());
        }

        $columns = $this->columns->for($workspace);
        $items = array_map(static fn (array $item): array => ['column' => $columns[$item['name'] ?? CompanyColumns::TITLE], 'shown' => $item['isToggled'] ?? true], $state->columns);

        return new OpenedTable($state, $items, $view, $views, $order);
    }

    public function rows(User $user, Workspace $workspace, OpenedTable $opened, int $page = 1): CompanyTableRows
    {
        $state = $opened->state;
        $zone = FilamentTimezone::get();
        $shown = $opened->shownColumns();
        $sortable = array_filter($shown, static fn (TableColumn $column): bool => $column->isSortable);
        $sorts = array_intersect_key(SortList::parse($state->sort), $sortable);

        return new CompanyTableRows(
            conditions: (new FilterRuleCompiler)->compile($state->filters['conditions']['rules'], $this->catalog($user, $workspace, []), $user, $zone),
            zone: ViewerZone::strict($zone),
            deleted: FilterRules::deletedMode($state->filters['trashed']['value']),
            sorts: array_map(static fn (string $name, string $direction): array => ['column' => $sortable[$name], 'direction' => $direction], array_keys($sorts), $sorts),
            attributes: array_values(array_filter(array_column($shown, 'attribute'))),
            perPage: (int) $state->perPage,
            page: $page,
        );
    }

    public function openView(User $user, Workspace $workspace, string $viewId): bool
    {
        $preference = $this->preferences->get($user, $workspace, CrmEntity::Company);

        if ($viewId === SavedView::BUILT_IN_LIST_LINK) {
            $this->openOwnTable($user, $workspace, $preference);

            return true;
        }

        $view = $this->views($user, $workspace)->find($viewId);

        if (! $view instanceof SavedView) {
            return false;
        }

        $state = $this->normalized($user, $workspace, $this->viewState($view, $preference));
        $this->save->execute($user, $workspace, CrmEntity::Company, $state, $view, $state->withoutWidths()->hash());

        return true;
    }

    public function save(User $user, Workspace $workspace, TableStateData $state, ?string $viewId): bool
    {
        $view = $viewId === null ? null : $this->views($user, $workspace)->find($viewId);
        $appliedHash = $view instanceof SavedView ? $this->normalized($user, $workspace, $view->tableState())->withoutWidths()->hash() : null;

        $open = $this->save->execute($user, $workspace, CrmEntity::Company, $this->normalized($user, $workspace, $state), $view, $appliedHash);

        return $viewId === null || $open instanceof SavedView;
    }

    public function createView(User $user, Workspace $workspace, string $name, TableStateData $state, ?string $viewId): SavedView
    {
        $state = $this->normalized($user, $workspace, $state);
        $view = $this->create->execute($user, $workspace, CrmEntity::Company, $name, $state);

        if ($viewId === null) {
            $this->save->execute($user, $workspace, CrmEntity::Company, $state);
        }

        $this->save->execute($user, $workspace, CrmEntity::Company, $state, $view, $state->withoutWidths()->hash());

        return $view;
    }

    /**
     * @return Collection<int, SavedView>
     */
    public function views(User $user, Workspace $workspace): Collection
    {
        return $this->savedViews->get($user, $workspace, CrmEntity::Company)
            ->filter(static fn (SavedView $view): bool => $view->type === SavedViewType::Table)
            ->values();
    }

    /**
     * @param  array<string, string>  $labels
     * @return array<string, FilterField>
     */
    public function catalog(User $user, Workspace $workspace, array $labels): array
    {
        return FilterFieldCatalog::for(CrmEntity::Company, $user, [
            ...array_map(static fn (TableColumn $column): string => $column->label, $this->columns->for($workspace)),
            ...$labels,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function query(TableStateData $state, int $page): array
    {
        $sorts = explode(',', (string) $state->sort, 2);

        return array_filter([
            'filters' => array_filter([
                'conditions' => $state->filters['conditions']['rules'] === [] ? null : $state->filters['conditions'],
                'trashed' => $state->filters['trashed']['value'] === null ? null : $state->filters['trashed'],
            ]),
            'sort' => $sorts[0],
            'then_sort' => $sorts[1] ?? null,
            'page' => $page > 1 ? $page : null,
        ]);
    }

    public function redirect(User $user, Workspace $workspace, int $page = 1): RedirectResponse
    {
        return to_route(CompanyResource::getRouteBaseName().'.index', [
            'tenant' => $workspace,
            ...$this->query($this->open($user, $workspace, [], isBareArrival: false)->state, $page),
        ]);
    }

    private function openOwnTable(User $user, Workspace $workspace, ?TablePreference $preference): void
    {
        if ($preference instanceof TablePreference && $preference->active_view_id === null && $preference->state->columns !== []) {
            return;
        }

        $state = $preference->own_state ?? new TableStateData;
        $state->widths = $preference->state->widths ?? [];
        $this->save->execute($user, $workspace, CrmEntity::Company, $this->normalized($user, $workspace, $state));
    }

    private function viewState(SavedView $view, ?TablePreference $preference): TableStateData
    {
        $state = clone $view->tableState();
        $state->widths = $preference->state->widths ?? [];

        return $state;
    }

    /**
     * @param  Collection<int, SavedView>  $views
     * @return list<string>
     */
    private function order(Collection $views, ?TablePreference $preference): array
    {
        $natural = [
            ...CrmEntity::Company->builtInViews(),
            ...$views->sortBy([['created_at', 'asc'], ['id', 'asc']])->map(static fn (SavedView $view): string => (string) $view->getKey())->values()->all(),
        ];

        return array_values(array_unique([...array_intersect($preference->view_order ?? [], $natural), ...$natural]));
    }

    /**
     * @param  array<array-key, mixed>  $query
     */
    private function withQuery(TableStateData $state, array $query): TableStateData
    {
        $state = clone $state;
        $sort = implode(',', array_filter([$query['sort'] ?? null, $query['then_sort'] ?? null], is_string(...)));

        if ($sort !== '') {
            $state->sort = $sort;
        }

        if (is_array($query['filters'] ?? null) && $query['filters'] !== []) {
            $state->filters = $query['filters'];
        }

        return $state;
    }

    private function normalized(User $user, Workspace $workspace, TableStateData $state): TableStateData
    {
        $columns = $this->columns->for($workspace);
        $labels = $this->labels($state->labels, $columns);
        $filters = FilterRules::fromLegacy($state->filters, $catalog = $this->catalog($user, $workspace, $labels));
        $arranged = $this->arranged($state, $columns);

        return new TableStateData(
            columns: $arranged,
            sort: SortList::format(array_intersect_key(SortList::parse($state->sort), $columns)),
            filters: [...$filters, 'conditions' => FilterRules::heal($filters['conditions'], $catalog, $user)],
            perPage: in_array($state->perPage, self::PAGE_SIZES, true) ? $state->perPage : self::PAGE_SIZES[0],
            widths: array_map(static fn (mixed $width): int => ResizableColumns::clamp((int) $width), array_filter(array_intersect_key($state->widths, $columns), is_numeric(...))),
            labels: $labels,
            pinned: array_values(array_intersect(array_column(array_filter($arranged, static fn (array $item): bool => $item['isToggled']), 'name'), $state->pinned)),
        );
    }

    /**
     * @param  array<string, TableColumn>  $columns
     * @return list<array{type: string, name: string, isToggled: bool}>
     */
    private function arranged(TableStateData $state, array $columns): array
    {
        $items = [];

        foreach ([...array_filter($state->columns, is_array(...)), ...array_map(static fn (TableColumn $column): array => ['name' => $column->name, 'isToggled' => ! $column->isHidden], array_values($columns))] as $item) {
            $name = $item['name'] ?? null;

            if (is_string($name) && isset($columns[$name])) {
                $items[$name] ??= ['type' => 'column', 'name' => $name, 'isToggled' => ! $columns[$name]->isHideable || (bool) ($item['isToggled'] ?? true)];
            }
        }

        $isPinned = static fn (array $item): bool => $item['isToggled'] && in_array($item['name'], $state->pinned, true);
        $items = array_values($items);
        usort($items, static fn (array $a, array $b): int => $isPinned($b) <=> $isPinned($a));

        return $items;
    }

    /**
     * @param  array<array-key, mixed>  $labels
     * @param  array<string, TableColumn>  $columns
     * @return array<string, string>
     */
    private function labels(array $labels, array $columns): array
    {
        $kept = [];

        foreach (array_intersect_key($labels, $columns) as $name => $label) {
            $label = is_string($label) ? Str::limit(trim($label), ListCompanies::COLUMN_LABEL_MAX_LENGTH, '') : '';

            if ($label !== '' && $label !== $columns[$name]->label) {
                $kept[$name] = $label;
            }
        }

        return $kept;
    }
}
