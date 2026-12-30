<?php

declare(strict_types=1);

namespace App\Domain\Boards\Actions;

use App\Actions\Opportunity\UpdateOpportunity;
use App\Actions\Task\UpdateTask;
use App\Actions\Views\MoveBoardCard;
use App\Domain\Boards\Data\BoardColumn;
use App\Domain\Boards\Data\CardMove;
use App\Domain\Boards\Data\OpenedBoard;
use App\Domain\Boards\Enums\BoardGrouping;
use App\Domain\Boards\Queries\BoardCardsQuery;
use App\Models\Opportunity;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Drops a card in a column, at a place between two others, and in another lane when the board has lanes.
 */
final readonly class MoveCard
{
    public function __construct(
        private BoardCardsQuery $cards,
        private PositionCard $position,
        private MoveBoardCard $move,
        private UpdateOpportunity $opportunity,
        private UpdateTask $task,
    ) {}

    public function execute(User $user, Workspace $workspace, OpenedBoard $board, CardMove $move): void
    {
        $column = $board->shownColumn($move->column);
        throw_unless($column instanceof BoardColumn, $this->refusal(__('flowforge::flowforge.unknown_column')));

        $card = $this->cards->all($board, $workspace)->find($move->card);
        throw_unless($card instanceof Opportunity || $card instanceof Task, $this->refusal(__('flowforge::flowforge.unknown_card')));

        throw_if($this->reordersSortedColumn($board, $column, $card, $move), $this->refusal(__('filament/pages/boards.sorted_no_reorder', [
            'field' => implode(', ', array_map(static fn (array $sort): string => $sort['column']->label, $board->sorts)),
        ])));
        throw_unless($user->can('update', $card), $this->refusal(__('filament/pages/boards.move_denied')));

        if ($move->changesLane()) {
            throw_unless($this->standsIn($board, $workspace, $card, $move), $this->refusal(__('flowforge::flowforge.unknown_lane')));
        }

        DB::transaction(function () use ($user, $workspace, $board, $move, $column, $card): void {
            $position = $this->position->execute($user, $workspace, $board, $column, $card, $move->after, $move->isAtBottom && $board->sorts === []);
            $this->move->execute($user, $card, BoardCardsQuery::POSITION, $position, $board->field, $column->value());

            if ($move->changesLane()) {
                $this->changeLane($user, $card, (string) $move->fromLane, (string) $move->toLane);
            }
        });
    }

    private function reordersSortedColumn(OpenedBoard $board, BoardColumn $column, Opportunity|Task $card, CardMove $move): bool
    {
        return $board->sorts !== [] && $card->getAttribute('board_column') === $column->value() && ! $move->changesLane();
    }

    private function standsIn(OpenedBoard $board, Workspace $workspace, Opportunity|Task $card, CardMove $move): bool
    {
        return $board->grouping instanceof BoardGrouping
            && $move->toLane !== null
            && $board->grouping->in($this->cards->all($board, $workspace), (string) $move->fromLane)->whereKey($card->getKey())->exists();
    }

    private function changeLane(User $user, Opportunity|Task $card, string $from, string $to): void
    {
        if ($card instanceof Opportunity) {
            $this->opportunity->execute($user, $card, ['company_id' => $to === BoardGrouping::EMPTY_LANE ? null : $to]);

            return;
        }

        $assignees = $card->assignees()->pluck('users.id')
            ->push($to)
            ->reject(static fn (string $id): bool => in_array($id, [$from, BoardGrouping::EMPTY_LANE], true))
            ->unique()
            ->values()
            ->all();

        $this->task->execute($user, $card, ['assignee_ids' => $assignees]);
    }

    private function refusal(string $reason): ValidationException
    {
        return ValidationException::withMessages(['card' => $reason]);
    }
}
