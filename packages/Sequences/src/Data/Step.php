<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapName(SnakeCaseMapper::class)]
final class Step extends Data
{
    public const array ICONS = ['email' => 'lucide-mail', 'call' => 'lucide-phone', 'task' => 'lucide-square-check'];

    public const array POLICIES = ['ask', 'required', 'expire'];

    public const array UNITS = ['calendar', 'business'];

    public function __construct(
        public readonly string $id,
        public readonly string $kind,
        public readonly string $title,
        public readonly int $gap = 0,
        public readonly string $unit = 'calendar',
        public readonly string $mode = 'reminder',
        public readonly string $policy = 'ask',
        public readonly ?string $assigneeId = null,
        public readonly string $notes = '',
    ) {}

    public function canExpire(): bool
    {
        return $this->mode === 'reminder' && $this->policy === 'expire';
    }

    /** @return list<string> */
    public function outcomes(): array
    {
        if ($this->mode !== 'reminder') {
            return [];
        }

        $choices = match ($this->kind) {
            'email' => ['sent'],
            'call' => ['reached', 'no_answer'],
            'task' => ['completed'],
            default => [],
        };

        return ! $choices || $this->policy === 'required' ? $choices : [...$choices, 'skipped'];
    }
}
