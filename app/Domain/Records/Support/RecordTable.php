<?php

declare(strict_types=1);

namespace App\Domain\Records\Support;

use App\Data\TableStateData;
use App\Domain\Records\Data\OpenedTable;
use App\Domain\Records\Data\RecordTableRows;
use App\Domain\Records\Data\RowGroup;
use App\Domain\Records\Data\TableColumn;
use App\Enums\CrmEntity;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\ViewerZone;
use App\Services\FilterBar\FilterField;
use App\Services\FilterBar\FilterFieldCatalog;
use App\Services\FilterBar\FilterRuleCompiler;
use App\Services\FilterBar\FilterRules;
use App\Services\FilterBar\SortList;
use App\Support\ColumnWidth;
use Illuminate\Support\Str;

/**
 * What a list of records allows: its fields, its page sizes and the state it can hold.
 */
final readonly class RecordTable
{
    public const array PAGE_SIZES = [25, 50, 100];

    public const int MAX_SELECTED = 5000;

    public function __construct(private RecordColumns $columns) {}

    public function rows(CrmEntity $entity, User $user, Workspace $workspace, OpenedTable $opened, int $page = 1): RecordTableRows
    {
        $state = $opened->state;
        $zone = $user->effectiveTimezone();
        $shown = $opened->shownColumns();
        $sortable = array_filter($shown, static fn (TableColumn $column): bool => $column->isSortable);
        $sorts = array_intersect_key(SortList::parse($state->sort), $sortable);

        return new RecordTableRows(
            conditions: $this->conditions($entity, $user, $workspace, $state->filters),
            zone: ViewerZone::strict($zone),
            deleted: FilterRules::deletedMode($state->filters['trashed']['value']),
            sorts: array_map(static fn (string $name, string $direction): array => ['column' => $sortable[$name], 'direction' => $direction], array_keys($sorts), $sorts),
            attributes: array_values(array_filter(array_column($shown, 'attribute'))),
            group: $this->group($entity, $workspace, $state->grouping),
            perPage: (int) $state->perPage,
            page: $page,
        );
    }

    /**
     * The records that pass the filters, for a page that arranges them itself.
     *
     * @param  array<array-key, mixed>  $filters
     * @param  list<array{column: TableColumn, direction: 'asc'|'desc'}>  $sorts
     */
    public function filtered(CrmEntity $entity, User $user, Workspace $workspace, array $filters, array $sorts): RecordTableRows
    {
        return new RecordTableRows($this->conditions($entity, $user, $workspace, $filters), ViewerZone::strict($user->effectiveTimezone()), sorts: $sorts);
    }

    /**
     * @param  array<array-key, mixed>  $filters
     * @return array<array-key, mixed>
     */
    private function conditions(CrmEntity $entity, User $user, Workspace $workspace, array $filters): array
    {
        return (new FilterRuleCompiler)->compile($filters['conditions']['rules'], $this->catalog($entity, $user, $workspace, []), $user, $user->effectiveTimezone());
    }

    /**
     * @param  array<string, string>  $labels
     * @return array<string, FilterField>
     */
    public function catalog(CrmEntity $entity, User $user, Workspace $workspace, array $labels): array
    {
        return FilterFieldCatalog::for($entity, $user, [
            ...array_map(static fn (TableColumn $column): string => $column->label, $this->columns->for($entity, $workspace)),
            ...$labels,
        ]);
    }

    /**
     * The columns the list can be grouped by, each under the name a stored state gives it.
     *
     * @return array<string, TableColumn>
     */
    public function groups(CrmEntity $entity, Workspace $workspace): array
    {
        $columns = $this->columns->for($entity, $workspace);

        return array_filter(array_map(
            static fn (string $code): ?TableColumn => $columns["custom_attributes.{$code}"] ?? null,
            array_combine(array_map(static fn (string $code): string => "{$code}_group", $entity->groupedBy()), $entity->groupedBy()),
        ));
    }

    /**
     * @param  ?string  $stored  a group and its direction, like `status_group:desc`
     */
    private function group(CrmEntity $entity, Workspace $workspace, ?string $stored): ?RowGroup
    {
        [$name, $direction] = [...explode(':', (string) $stored, 2), 'asc'];
        $column = $this->groups($entity, $workspace)[$name] ?? null;

        return $column instanceof TableColumn ? new RowGroup($column, $direction === 'desc' ? 'desc' : 'asc') : null;
    }

    public function viewState(SavedView $view, ?TablePreference $preference): TableStateData
    {
        $state = clone $view->tableState();
        $state->widths = $preference->state->widths ?? [];

        return $state;
    }

    public function normalized(CrmEntity $entity, User $user, Workspace $workspace, TableStateData $state): TableStateData
    {
        $columns = $this->columns->for($entity, $workspace);
        $labels = $this->labels($state->labels, $columns);
        $filters = FilterRules::fromLegacy($state->filters, $catalog = $this->catalog($entity, $user, $workspace, $labels));
        $arranged = $this->arranged($state, $columns);

        return new TableStateData(
            columns: $arranged,
            sort: SortList::format(array_intersect_key(SortList::parse($state->sort), $columns)),
            filters: [...$filters, 'conditions' => FilterRules::heal($filters['conditions'], $catalog, $user)],
            grouping: $this->group($entity, $workspace, $state->grouping) instanceof RowGroup ? $state->grouping : null,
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
