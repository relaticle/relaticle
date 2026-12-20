<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

use Spatie\LaravelData\Data;

final class Definition extends Data
{
    /**
     * @param  list<never>  $steps
     */
    public function __construct(public readonly array $steps = []) {}
}
