<?php

declare(strict_types=1);

namespace App\Domain\Boards\Data;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * A row of the board. A board without lanes is one lane that has no id.
 */
final readonly class BoardLane
{
    /**
     * @param  array<string, int>  $counts  by column
     * @param  array<string, list<Model>>  $cards  by column
     */
    public function __construct(
        public ?string $id,
        public Company|User|null $of,
        public array $counts,
        public array $cards,
    ) {}
}
