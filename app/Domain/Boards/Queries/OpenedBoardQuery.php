<?php

declare(strict_types=1);

namespace App\Domain\Boards\Queries;

use App\Data\BoardStateData;
use App\Domain\Boards\Data\BoardColumn;
use App\Domain\Boards\Data\OpenedBoard;
use App\Domain\Boards\Enums\BoardGrouping;
use App\Domain\Records\Data\TableColumn;
use App\Domain\Records\Support\RecordColumns;
use App\Domain\Records\Support\RecordTable;
use App\Enums\CrmEntity;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\SavedView;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Views\BoardColumnFieldsQuery;
use App\Queries\Views\StoredTablePreferenceQuery;
use App\Services\FilterBar\FilterRules;
use App\Services\FilterBar\SortList;

/**
 * The board as the member left it, or with the filters, the sort and the lanes that are asked for.
 */
final readonly class OpenedBoardQuery
{
    public function __construct(
        private BoardColumnFieldsQuery $fields,
        private StoredTablePreferenceQuery $preferences,
        private RecordTable $table,
        private RecordColumns $columns,
    ) {}

    /**
     * @param  array{filters: mixed, sort: mixed, grouping: mixed}|null  $asked
     */
    public function get(User $user, Workspace $workspace, CrmEntity $entity, ?SavedView $view = null, ?array $asked = null): OpenedBoard
    {
        abort_unless($user->can('viewAny', $entity->model()), 403);

        $stored = $view instanceof SavedView
            ? $view->boardState()
            : $this->preferences->get($user, $workspace, $entity)->board_state ?? new BoardStateData;
        $fields = $this->fields->get($user, $workspace, $entity);
        $field = $fields->get((string) $stored->columnField) ?? $fields->first() ?? abort(404);
        $sortable = $this->sortable($entity, $workspace);
        $state = $this->normalized($entity, $user, $workspace, $sortable, $asked ?? ['filters' => $stored->filters, 'sort' => $stored->sort, 'grouping' => $stored->grouping]);
        $sorts = SortList::parse($state['sort']);

        return new OpenedBoard(
            entity: $entity,
            state: BoardStateData::from([...$stored->toArray(), ...$state]),
            field: $field,
            columns: $this->boardColumns($field, $stored),
            sorts: array_map(static fn (string $name, string $direction): array => ['column' => $sortable[$name], 'direction' => $direction], array_keys($sorts), $sorts),
            grouping: BoardGrouping::tryFrom((string) $state['grouping']),
            view: $view,
        );
    }

    /**
     * @return array<string, TableColumn>
     */
    public function sortable(CrmEntity $entity, Workspace $workspace): array
    {
        return array_filter(
            $this->columns->for($entity, $workspace),
            static fn (TableColumn $column): bool => $column->isSortable
                && ($column->attribute instanceof CustomAttribute || in_array($column->name, $entity->query()::sorts(), true)),
        );
    }

    /**
     * @param  array<string, TableColumn>  $sortable
     * @param  array{filters: mixed, sort: mixed, grouping: mixed}  $state
     * @return array{filters: array{conditions: array{match: string, rules: list<array<string, mixed>>}, trashed: array{value: null}}, sort: ?string, grouping: ?string}
     */
    private function normalized(CrmEntity $entity, User $user, Workspace $workspace, array $sortable, array $state): array
    {
        $catalog = $this->table->catalog($entity, $user, $workspace, []);
        $filters = FilterRules::fromLegacy(is_array($state['filters']) ? $state['filters'] : [], $catalog);
        $grouping = is_string($state['grouping']) ? BoardGrouping::tryFrom($state['grouping']) : null;

        return [
            'filters' => ['conditions' => FilterRules::heal($filters['conditions'], $catalog, $user), 'trashed' => ['value' => null]],
            'sort' => is_string($state['sort']) ? SortList::format(array_intersect_key(SortList::parse($state['sort']), $sortable)) : null,
            'grouping' => in_array($grouping, BoardGrouping::of($entity), true) ? $grouping->value : null,
        ];
    }

    /**
     * @return list<BoardColumn>
     */
    private function boardColumns(CustomAttribute $field, BoardStateData $state): array
    {
        $order = $state->orderStages(array_values($field->options->map(static fn (CustomAttributeOption $option): string => (string) $option->getKey())->all()));
        $hidden = array_intersect($order, $state->hiddenColumns);
        $hidden = count($hidden) === count($order) ? [] : $hidden;
        $showsColors = $field->settings->enable_option_colors ?? false;

        $columns = $field->options->map(static fn (CustomAttributeOption $option): BoardColumn => new BoardColumn(
            id: (string) $option->getKey(),
            name: (string) $option->getAttribute('name'),
            color: $showsColors ? $option->settings->color : null,
            storedColor: $option->settings->color,
            celebrates: (bool) $option->celebrates(),
            isShown: ! in_array((string) $option->getKey(), $hidden, true),
            isCollapsed: $state->columnsCollapsed || in_array((string) $option->getKey(), $state->collapsedColumns, true),
        ))->sortBy(static fn (BoardColumn $column): int => (int) array_search($column->id, $order, true));

        return [
            new BoardColumn(
                id: BoardStateData::NO_VALUE_COLUMN,
                name: __('filament/pages/boards.view_settings.no_value_column', ['attribute' => $field->name]),
                isShown: in_array($field->code, $state->noValueColumns, true),
                isCollapsed: $state->columnsCollapsed || in_array($field->code, $state->collapsedNoValueColumns, true),
            ),
            ...array_values($columns->all()),
        ];
    }
}
