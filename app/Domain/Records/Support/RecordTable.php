<?php

declare(strict_types=1);

namespace App\Domain\Records\Support;

use App\Actions\Views\CreateSavedView;
use App\Data\TableStateData;
use App\Domain\Records\Data\OpenedTable;
use App\Domain\Records\Data\RecordTableRows;
use App\Domain\Records\Data\TableColumn;
use App\Domain\SavedViews\Actions\SaveTableState;
use App\Enums\SavedViewType;
use App\Models\Company;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\ViewerZone;
use App\Queries\Views\StoredTablePreferenceQuery;
use App\Queries\Views\VisibleSavedViewsQuery;
use App\Services\FilterBar\FilterField;
use App\Services\FilterBar\FilterFieldCatalog;
use App\Services\FilterBar\FilterRuleCompiler;
use App\Services\FilterBar\FilterRules;
use App\Services\FilterBar\SortList;
use App\Support\CanonicalRecordUrl;
use App\Support\ColumnWidth;
use App\Support\CurrentWorkspace;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

final readonly class RecordTable
{
    public const array PAGE_SIZES = [25, 50, 100];

    public const int MAX_SELECTED = 5000;

    public function __construct(
        private RecordColumns $columns,
        private StoredTablePreferenceQuery $preferences,
        private VisibleSavedViewsQuery $savedViews,
        private SaveTableState $save,
        private CreateSavedView $create,
        private CurrentWorkspace $current,
        private CanonicalRecordUrl $urls,
    ) {}

    public function workspace(): Workspace
    {
        $workspace = $this->current->get();
        abort_unless($workspace instanceof Workspace, 404);

        return $workspace;
    }

    public function record(RecordPage $records, string $id): Company
    {
        return $this->inWorkspace($records)->findOrFail($id);
    }

    public function recordWithValues(RecordPage $records, string $id): Company
    {
        return $this->record($records, $id)->load($records->relations());
    }

    /**
     * @param  array<array-key, mixed>  $ids
     * @return Collection<int, Company>
     */
    public function records(RecordPage $records, array $ids): Collection
    {
        return $this->inWorkspace($records)->findMany($ids);
    }

    /**
     * @return Builder<Company>
     */
    private function inWorkspace(RecordPage $records): Builder
    {
        $query = match ($records) {
            RecordPage::Companies => Company::withTrashed(),
        };

        return $query->whereBelongsTo($this->workspace());
    }

    /**
     * @param  array<array-key, mixed>  $query
     */
    public function open(RecordPage $records, User $user, Workspace $workspace, array $query, bool $isBareArrival): OpenedTable
    {
        $views = $this->views($records, $user, $workspace);
        $preference = $this->preferences->get($user, $workspace, $records->entity());
        $stored = $preference instanceof TablePreference && $preference->state->columns !== [] ? $preference : null;
        $order = $this->order($records, $views, $preference);
        $first = $views->find($order[0]);
        $opensFirst = $first instanceof SavedView && ($isBareArrival || ! $stored instanceof TablePreference);
        $view = $opensFirst ? $first : $views->find($stored?->active_view_id);

        $isUntouched = $stored instanceof TablePreference && $stored->state->withoutWidths()->hash() === $stored->applied_view_hash;
        $state = $view instanceof SavedView && ($opensFirst || $isUntouched) ? $this->viewState($view, $preference) : $stored->state ?? new TableStateData;
        $state = $this->normalized($records, $user, $workspace, $this->withQuery($state, $query));

        if ($opensFirst && $stored instanceof TablePreference && (! $isUntouched || $stored->active_view_id !== $first->getKey())) {
            $this->save->execute($user, $workspace, $records->entity(), $state, $first, $state->withoutWidths()->hash());
        }

        $columns = $this->columns->for($records, $workspace);
        $items = array_map(static fn (array $item): array => ['column' => $columns[$item['name'] ?? RecordColumns::TITLE], 'shown' => $item['isToggled'] ?? true], $state->columns);

        return new OpenedTable($state, $items, $view, $views, $order);
    }

    public function rows(RecordPage $records, User $user, Workspace $workspace, OpenedTable $opened, int $page = 1): RecordTableRows
    {
        $state = $opened->state;
        $zone = $user->effectiveTimezone();
        $shown = $opened->shownColumns();
        $sortable = array_filter($shown, static fn (TableColumn $column): bool => $column->isSortable);
        $sorts = array_intersect_key(SortList::parse($state->sort), $sortable);

        return new RecordTableRows(
            conditions: (new FilterRuleCompiler)->compile($state->filters['conditions']['rules'], $this->catalog($records, $user, $workspace, []), $user, $zone),
            zone: ViewerZone::strict($zone),
            deleted: FilterRules::deletedMode($state->filters['trashed']['value']),
            sorts: array_map(static fn (string $name, string $direction): array => ['column' => $sortable[$name], 'direction' => $direction], array_keys($sorts), $sorts),
            attributes: array_values(array_filter(array_column($shown, 'attribute'))),
            perPage: (int) $state->perPage,
            page: $page,
        );
    }

    public function openView(RecordPage $records, User $user, Workspace $workspace, string $viewId): bool
    {
        $preference = $this->preferences->get($user, $workspace, $records->entity());

        if ($viewId === SavedView::BUILT_IN_LIST_LINK) {
            $this->openOwnTable($records, $user, $workspace, $preference);

            return true;
        }

        $view = $this->views($records, $user, $workspace)->find($viewId);

        if (! $view instanceof SavedView) {
            return false;
        }

        $state = $this->normalized($records, $user, $workspace, $this->viewState($view, $preference));
        $this->save->execute($user, $workspace, $records->entity(), $state, $view, $state->withoutWidths()->hash());

        return true;
    }

    public function save(RecordPage $records, User $user, Workspace $workspace, TableStateData $state, ?string $viewId): bool
    {
        $view = $viewId === null ? null : $this->views($records, $user, $workspace)->find($viewId);
        $appliedHash = $view instanceof SavedView ? $this->normalized($records, $user, $workspace, $view->tableState())->withoutWidths()->hash() : null;

        $open = $this->save->execute($user, $workspace, $records->entity(), $this->normalized($records, $user, $workspace, $state), $view, $appliedHash);

        return $viewId === null || $open instanceof SavedView;
    }

    public function createView(RecordPage $records, User $user, Workspace $workspace, string $name, TableStateData $state, ?string $viewId): SavedView
    {
        $state = $this->normalized($records, $user, $workspace, $state);
        $view = $this->create->execute($user, $workspace, $records->entity(), $name, $state);

        if ($viewId === null) {
            $this->save->execute($user, $workspace, $records->entity(), $state);
        }

        $this->save->execute($user, $workspace, $records->entity(), $state, $view, $state->withoutWidths()->hash());

        return $view;
    }

    /**
     * @return Collection<int, SavedView>
     */
    public function views(RecordPage $records, User $user, Workspace $workspace): Collection
    {
        return $this->savedViews->get($user, $workspace, $records->entity())
            ->filter(static fn (SavedView $view): bool => $view->type === SavedViewType::Table)
            ->values();
    }

    /**
     * @param  array<string, string>  $labels
     * @return array<string, FilterField>
     */
    public function catalog(RecordPage $records, User $user, Workspace $workspace, array $labels): array
    {
        return FilterFieldCatalog::for($records->entity(), $user, [
            ...array_map(static fn (TableColumn $column): string => $column->label, $this->columns->for($records, $workspace)),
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

    public function redirect(RecordPage $records, User $user, Workspace $workspace, int $page = 1): RedirectResponse
    {
        $state = $this->open($records, $user, $workspace, [], isBareArrival: false)->state;

        return redirect()->to($this->urls->listPageUrl($records->entity(), $workspace, $this->query($state, $page)));
    }

    private function openOwnTable(RecordPage $records, User $user, Workspace $workspace, ?TablePreference $preference): void
    {
        if ($preference instanceof TablePreference && $preference->active_view_id === null && $preference->state->columns !== []) {
            return;
        }

        $state = $preference->own_state ?? new TableStateData;
        $state->widths = $preference->state->widths ?? [];
        $this->save->execute($user, $workspace, $records->entity(), $this->normalized($records, $user, $workspace, $state));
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
    private function order(RecordPage $records, Collection $views, ?TablePreference $preference): array
    {
        $natural = [
            ...$records->entity()->builtInViews(),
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

    private function normalized(RecordPage $records, User $user, Workspace $workspace, TableStateData $state): TableStateData
    {
        $columns = $this->columns->for($records, $workspace);
        $labels = $this->labels($state->labels, $columns);
        $filters = FilterRules::fromLegacy($state->filters, $catalog = $this->catalog($records, $user, $workspace, $labels));
        $arranged = $this->arranged($state, $columns);

        return new TableStateData(
            columns: $arranged,
            sort: SortList::format(array_intersect_key(SortList::parse($state->sort), $columns)),
            filters: [...$filters, 'conditions' => FilterRules::heal($filters['conditions'], $catalog, $user)],
            perPage: in_array($state->perPage, self::PAGE_SIZES, true) ? $state->perPage : self::PAGE_SIZES[0],
            widths: array_map(static fn (mixed $width): int => ColumnWidth::clamp((int) $width), array_filter(array_intersect_key($state->widths, $columns), is_numeric(...))),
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
            $label = is_string($label) ? Str::limit(trim($label), TableStateData::LABEL_MAX_LENGTH, '') : '';

            if ($label !== '' && $label !== $columns[$name]->label) {
                $kept[$name] = $label;
            }
        }

        return $kept;
    }
}
