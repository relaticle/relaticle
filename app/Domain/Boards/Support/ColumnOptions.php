<?php

declare(strict_types=1);

namespace App\Domain\Boards\Support;

use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;

final readonly class ColumnOptions
{
    /**
     * The options of the attribute as they stand, for a change that leaves the others alone.
     *
     * @return list<array{id: string, name: string, was: string}>
     */
    public static function of(CustomAttribute $field): array
    {
        return array_values($field->options->map(static fn (CustomAttributeOption $option): array => [
            'id' => (string) $option->getKey(),
            'name' => (string) $option->getAttribute('name'),
            'was' => (string) $option->getAttribute('name'),
        ])->all());
    }
}
