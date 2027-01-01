<?php

declare(strict_types=1);

namespace App\Web\Boards\Presenters;

use App\Data\TableStateData;
use App\Domain\Boards\Data\BoardColumn;
use App\Domain\Boards\Data\OpenedBoard;
use App\Domain\Boards\Enums\BoardGrouping;
use App\Domain\Boards\Queries\OpenedBoardQuery;
use App\Domain\Records\Data\OpenedTable;
use App\Domain\Records\Data\RecordViews;
use App\Domain\Records\Data\TableColumn;
use App\Domain\Records\Support\RecordTable;
use App\Enums\CustomAttributeType;
use App\Enums\OptionColor;
use App\Enums\WorkspaceCapability;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Views\BoardColumnFieldsQuery;
use App\Services\FilterBar\FilterFieldCatalog;
use App\Support\CustomAttributeOptionPlan;
use App\Support\IconPath;
use App\Support\Words;

final readonly class BoardProps
{
    public function __construct(
        private OpenedBoardQuery $boards,
        private BoardColumnFieldsQuery $fields,
        private CardAttributes $attributes,
        private BoardCards $cards,
        private RecordTable $table,
    ) {}

    /**
     * The board as the filter bar of a list reads it: what can be sorted by, the sort and the filters.
     */
    public function asTable(OpenedBoard $board, Workspace $workspace, RecordViews $views): OpenedTable
    {
        return new OpenedTable(
            state: new TableStateData(sort: $board->state->sort, filters: $board->state->filters, grouping: $board->state->grouping),
            columns: array_values(array_map(static fn (TableColumn $column): array => ['column' => $column, 'shown' => true], $this->boards->sortable($board->entity, $workspace))),
            activeView: $board->view,
            views: $views,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function board(OpenedBoard $board, User $user, Workspace $workspace): array
    {
        $shown = $this->attributes->shown($board, $user, $workspace);
        $offered = $this->attributes->offered($board, $user, $workspace);
        $finished = $board->showsStages() ? $this->cards->finished($board, $workspace) : [];
        $describe = $this->attributes->described(...);

        return [
            'field' => $board->field->code,
            'fields' => array_values($this->fields->get($user, $workspace, $board->entity)->map(static fn (CustomAttribute $field): array => [
                'key' => $field->code,
                'label' => $field->name,
                'icon' => CustomAttributeType::from($field->type)->iconPath(),
            ])->all()),
            'noun' => $board->noun(),
            'columns' => array_map(static fn (BoardColumn $column): array => [
                'id' => $column->id,
                'name' => $column->name,
                'color' => $column->color,
                'swatch' => $column->storedColor,
                'celebrates' => $column->celebrates,
                'shown' => $column->isShown,
                'collapsed' => $column->isCollapsed,
                'finished' => in_array($column->id, $finished, true),
                'isNoValue' => $column->isNoValue(),
                'canDelete' => ! $column->isNoValue() && ! CustomAttributeOptionPlan::locksOption($board->field, $column->id),
            ], $board->columns),
            'canEditColumns' => $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::FieldsManage),
            'swatches' => array_map(static fn (OptionColor $color): array => ['value' => $color->value, 'label' => $color->label()], OptionColor::cases()),
            'newColor' => OptionColor::FOR_NEW_OPTION->value,
            'grouping' => $board->grouping?->value,
            'groupings' => $this->groupings($board, $user, $workspace),
            'columnsCollapsed' => $board->state->columnsCollapsed,
            'cardSize' => $board->state->cardSize,
            'showLabels' => $board->state->showLabels,
            'hideEmpty' => $board->state->hideEmpty,
            'attributes' => array_map($describe, array_keys($shown), $shown),
            'addable' => array_map($describe, array_keys(array_diff_key($offered, $shown)), array_diff_key($offered, $shown)),
            'hasOwnAttributes' => $board->state->cardAttributes !== null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function strings(): array
    {
        return [
            'boards' => Words::of('filament/pages/boards'),
            'move_to' => Words::of('filament/pages/boards.move_to'),
            'flowforge' => Words::of('flowforge::flowforge'),
            'card' => array_map(__(...), [
                'actions' => 'filament-actions::group.trigger.label',
                'edit' => 'filament-actions::edit.single.label',
                'delete' => 'filament/panel.actions.delete_record',
                'delete_title' => 'filament-actions::delete.single.modal.heading',
                'copy_url' => 'filament/resources/task.actions.copy_url',
                'copy_id' => 'filament/resources/task.actions.copy_id',
                'url_copied' => 'filament/record-page.notifications.url_copied',
                'id_copied' => 'filament/record-page.notifications.id_copied',
            ]),
        ];
    }

    /**
     * @return list<array{key: string, label: string, icon: string, empty: string}>
     */
    private function groupings(OpenedBoard $board, User $user, Workspace $workspace): array
    {
        $catalog = $this->table->catalog($board->entity, $user, $workspace, []);

        return array_map(static fn (BoardGrouping $grouping): array => [
            'key' => $grouping->value,
            'icon' => IconPath::for($catalog[$grouping->field()]->icon ?? FilterFieldCatalog::columnIcon('name')),
            ...match ($grouping) {
                BoardGrouping::Company => ['label' => __('filament/pages/boards.opportunities.groupings.company'), 'empty' => __('filament/pages/boards.opportunities.groupings.no_company')],
                BoardGrouping::Assignee => ['label' => __('filament/pages/boards.tasks.groupings.assignee'), 'empty' => __('filament/pages/boards.tasks.groupings.unassigned')],
            },
        ], BoardGrouping::of($board->entity));
    }
}
