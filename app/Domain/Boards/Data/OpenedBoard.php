<?php

declare(strict_types=1);

namespace App\Domain\Boards\Data;

use App\Data\BoardStateData;
use App\Domain\Boards\Enums\BoardGrouping;
use App\Domain\Records\Data\TableColumn;
use App\Enums\CrmEntity;
use App\Models\CustomAttribute;
use App\Models\SavedView;

final readonly class OpenedBoard
{
    /**
     * @param  CustomAttribute  $field  the attribute whose options are the columns
     * @param  list<BoardColumn>  $columns
     * @param  list<array{column: TableColumn, direction: 'asc'|'desc'}>  $sorts
     */
    public function __construct(
        public CrmEntity $entity,
        public BoardStateData $state,
        public CustomAttribute $field,
        public array $columns,
        public array $sorts,
        public ?BoardGrouping $grouping,
        public ?SavedView $view,
    ) {}

    /**
     * @return list<BoardColumn>
     */
    public function shownColumns(): array
    {
        return array_values(array_filter($this->columns, static fn (BoardColumn $column): bool => $column->isShown));
    }

    public function column(string $id): ?BoardColumn
    {
        return array_find($this->columns, static fn (BoardColumn $column): bool => $column->id === $id);
    }

    public function shownColumn(string $id): ?BoardColumn
    {
        $column = $this->column($id);

        return $column?->isShown === true ? $column : null;
    }

    /** Whether the cards are filtered, sorted or in lanes. */
    public function isArranged(): bool
    {
        return $this->state->filters['conditions']['rules'] !== [] || $this->sorts !== [] || $this->grouping instanceof BoardGrouping;
    }

    /** Whether the columns are the stages of the record type, and not the options of another attribute. */
    public function showsStages(): bool
    {
        return $this->field->code === $this->entity->boardFieldCode();
    }

    /** What the product calls one of the columns: a stage, a status or an option. */
    public function noun(): string
    {
        return __('filament/pages/boards.stage_menu.nouns.'.($this->showsStages() ? $this->entity->boardStageNounKey() : 'option'));
    }
}
