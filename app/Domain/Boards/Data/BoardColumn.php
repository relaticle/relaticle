<?php

declare(strict_types=1);

namespace App\Domain\Boards\Data;

use App\Data\BoardStateData;

/**
 * One column of a board: an option of the attribute the board is made from, or the cards without a value.
 */
final readonly class BoardColumn
{
    /**
     * @param  ?string  $color  the color the board draws, or null for gray
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $color = null,
        public ?string $storedColor = null,
        public bool $celebrates = false,
        public bool $isShown = true,
        public bool $isCollapsed = false,
    ) {}

    /** What a card in this column holds. */
    public function value(): ?string
    {
        return $this->isNoValue() ? null : $this->id;
    }

    public function isNoValue(): bool
    {
        return $this->id === BoardStateData::NO_VALUE_COLUMN;
    }
}
