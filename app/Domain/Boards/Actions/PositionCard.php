<?php

declare(strict_types=1);

namespace App\Domain\Boards\Actions;

use App\Domain\Boards\Data\BoardColumn;
use App\Domain\Boards\Data\OpenedBoard;
use App\Domain\Boards\Queries\BoardCardsQuery;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Flowforge\Services\DecimalPosition;

/**
 * Finds the position of a card in a column, and spreads the column out again when no room is left between two cards.
 */
final readonly class PositionCard
{
    public function __construct(private BoardCardsQuery $cards) {}

    /**
     * @param  ?string  $after  the card right above, or null for the top
     */
    public function execute(User $user, Workspace $workspace, OpenedBoard $board, BoardColumn $column, Model $card, ?string $after, bool $isAtBottom = false): string
    {
        abort_unless($user->can('update', $card), 403);

        $others = fn (): Builder => $this->cards->inColumn($board, $workspace, $column)->whereKeyNot($card->getKey());

        if ($isAtBottom) {
            return $this->below($others()->max(BoardCardsQuery::POSITION));
        }

        if ($after === null) {
            $first = $others()->min(BoardCardsQuery::POSITION);

            return $first === null ? DecimalPosition::forEmptyColumn() : DecimalPosition::before(DecimalPosition::normalize($first));
        }

        return $this->between($others, $after) ?? $this->below($others()->max(BoardCardsQuery::POSITION));
    }

    /**
     * @param  callable(): Builder<Model>  $others
     */
    private function between(callable $others, string $after): ?string
    {
        if (! $others()->whereKey($after)->exists()) {
            return null;
        }

        [$above, $below] = $this->neighbours($others, $after);

        if ($above === null || ($below !== null && DecimalPosition::needsRebalancing($above, $below))) {
            $this->spread($others());
            [$above, $below] = $this->neighbours($others, $after);
        }

        return $above === null ? null : DecimalPosition::calculate($above, $below);
    }

    /**
     * @param  callable(): Builder<Model>  $others
     * @return array{?string, ?string}
     */
    private function neighbours(callable $others, string $after): array
    {
        $model = $others()->getModel();
        $above = $model->newQueryWithoutScopes()->whereKey($after)->lockForUpdate()->value(BoardCardsQuery::POSITION);
        $below = $above === null ? null : $others()
            ->whereKeyNot($after)
            ->where(static fn (Builder $query): Builder => $query
                ->where(BoardCardsQuery::POSITION, '>', $above)
                ->orWhere(static fn (Builder $query): Builder => $query->where(BoardCardsQuery::POSITION, $above)->where($model->getQualifiedKeyName(), '>', $after)))
            ->min(BoardCardsQuery::POSITION);

        return [
            $above === null ? null : DecimalPosition::normalize($above),
            $below === null ? null : DecimalPosition::normalize($below),
        ];
    }

    /**
     * @param  Builder<Model>  $column
     */
    private function spread(Builder $column): void
    {
        $model = $column->getModel();
        $ids = $column->orderBy(BoardCardsQuery::POSITION)->orderBy($model->getQualifiedKeyName())->pluck($model->getQualifiedKeyName());

        foreach (DecimalPosition::generateSequence($ids->count()) as $index => $position) {
            $model->newQueryWithoutScopes()->toBase()->where($model->getKeyName(), $ids[$index])->update([BoardCardsQuery::POSITION => $position]);
        }
    }

    private function below(mixed $last): string
    {
        return $last === null ? DecimalPosition::forEmptyColumn() : DecimalPosition::after(DecimalPosition::normalize($last));
    }
}
