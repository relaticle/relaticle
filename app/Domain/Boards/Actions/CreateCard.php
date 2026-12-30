<?php

declare(strict_types=1);

namespace App\Domain\Boards\Actions;

use App\Actions\Views\PlaceBoardCard;
use App\Data\BoardStateData;
use App\Domain\Boards\Data\BoardColumn;
use App\Domain\Boards\Data\OpenedBoard;
use App\Domain\Boards\Queries\BoardCardsQuery;
use App\Domain\Records\Actions\CreateRecord;
use App\Domain\Records\Data\RecordInput;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Creates a record on a board: on top of the column whose plus was pressed, or else at the bottom of its own.
 */
final readonly class CreateCard
{
    public function __construct(
        private CreateRecord $create,
        private BoardCardsQuery $cards,
        private PositionCard $position,
        private PlaceBoardCard $place,
    ) {}

    public function execute(User $user, Workspace $workspace, OpenedBoard $board, RecordInput $input, ?string $columnId): Model
    {
        $pressed = $columnId === null ? null : $board->shownColumn($columnId) ?? abort(422);

        return DB::transaction(function () use ($user, $workspace, $board, $input, $pressed): Model {
            $card = $this->create->execute($user, $pressed instanceof BoardColumn ? $this->inColumn($board, $input, $pressed) : $input);
            $column = $pressed ?? $board->column($this->cards->all($board, $workspace)->whereKey($card->getKey())->first()?->getAttribute('board_column') ?? BoardStateData::NO_VALUE_COLUMN);

            if ($column instanceof BoardColumn) {
                $position = $this->position->execute($user, $workspace, $board, $column, $card, null, isAtBottom: ! $pressed instanceof BoardColumn);
                $this->place->execute($user, $card, BoardCardsQuery::POSITION, $position);
            }

            return $card;
        });
    }

    private function inColumn(OpenedBoard $board, RecordInput $input, BoardColumn $column): RecordInput
    {
        $attributes = is_array($input->values['custom_attributes'] ?? null) ? $input->values['custom_attributes'] : [];

        return new RecordInput($input->entity, [...$input->values, 'custom_attributes' => [...$attributes, $board->field->code => $column->value()]], $input->originals);
    }
}
