<?php

declare(strict_types=1);

namespace App\Domain\Boards\Data;

/**
 * How far a member has opened a board: more cards, more lanes, and the collapsed columns a phone unfolded.
 */
final readonly class BoardReach
{
    public const int CARDS = 20;

    public const int LANES = 10;

    /**
     * @param  array<string, int>  $cards  by lane and column, like `lane|column`
     * @param  list<string>  $unfolded
     */
    public function __construct(
        public array $cards = [],
        public int $lanes = self::LANES,
        public array $unfolded = [],
    ) {}

    public function cardsIn(?string $lane, string $column): int
    {
        return max(self::CARDS, $this->cards["{$lane}|{$column}"] ?? 0);
    }
}
