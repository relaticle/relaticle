<?php

declare(strict_types=1);

namespace App\Domain\Boards\Data;

final readonly class CardMove
{
    /**
     * @param  ?string  $after  the card right above the dropped one, or null for the top of the column
     */
    public function __construct(
        public string $card,
        public string $column,
        public ?string $after = null,
        public bool $isAtBottom = false,
        public ?string $fromLane = null,
        public ?string $toLane = null,
    ) {}

    public function changesLane(): bool
    {
        return $this->fromLane !== $this->toLane;
    }
}
