<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

final readonly class Conversation
{
    /**
     * @param  array<array-key, mixed>  $steps
     * @return int|null the position of the email whose subject every later email continues: the first one that has a subject
     */
    public static function opener(array $steps): ?int
    {
        return array_find_key(array_values($steps), static fn (mixed $step): bool => is_array($step) && ($step['kind'] ?? null) === 'email'
            && is_string($step['subject'] ?? null) && trim($step['subject']) !== '');
    }
}
