<?php

declare(strict_types=1);

namespace App\Domain\Boards\Enums;

use App\Enums\CrmEntity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What parts a board into lanes.
 */
enum BoardGrouping: string
{
    case Company = 'company';
    case Assignee = 'assignee';

    /** The lane of the cards that have no company or no assignee. */
    public const string EMPTY_LANE = 'none';

    /**
     * @return list<self>
     */
    public static function of(CrmEntity $entity): array
    {
        return match ($entity) {
            CrmEntity::Opportunity => [self::Company],
            CrmEntity::Task => [self::Assignee],
            CrmEntity::Company, CrmEntity::People, CrmEntity::Note => [],
        };
    }

    /** The name the filter bar knows the grouped field by. */
    public function field(): string
    {
        return match ($this) {
            self::Company => 'company',
            self::Assignee => 'assignees',
        };
    }

    /** The database column that names the lane of a card. */
    public function key(): string
    {
        return match ($this) {
            self::Company => 'opportunities.company_id',
            self::Assignee => 'lane_member.user_id',
        };
    }

    /**
     * Makes the lane of a card readable. A task with two assignees comes back once for each.
     *
     * @param  Builder<Model>  $cards
     * @return Builder<Model>
     */
    public function join(Builder $cards): Builder
    {
        return match ($this) {
            self::Company => $cards,
            self::Assignee => $cards->leftJoin('task_user as lane_member', 'lane_member.task_id', '=', 'tasks.id'),
        };
    }

    /**
     * @param  Builder<Model>  $cards
     * @return Builder<Model>
     */
    public function in(Builder $cards, string $lane): Builder
    {
        $cards = $this->join($cards);

        return $lane === self::EMPTY_LANE ? $cards->whereNull($this->key()) : $cards->where($this->key(), $lane);
    }
}
