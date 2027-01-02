<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Enums;

use Illuminate\Support\Str;

/** The sequences an empty library offers to start from. Their texts are in library.php under `ready`. */
enum ReadyMadeSequence: string
{
    case AfterDemo = 'after_demo';
    case QuoteFollowUp = 'quote_follow_up';
    case QuietCustomer = 'quiet_customer';

    public function label(): string
    {
        return (string) __("sequences::library.ready.$this->value.name");
    }

    public function description(): string
    {
        return (string) __("sequences::library.ready.$this->value.description");
    }

    /** @return list<array{string, int}> the kind of each step and the days before it */
    public function steps(): array
    {
        return match ($this) {
            self::AfterDemo => [['email', 0], ['task', 2], ['email', 3], ['task', 5]],
            self::QuoteFollowUp => [['email', 2], ['task', 3], ['email', 4]],
            self::QuietCustomer => [['task', 0], ['email', 1], ['task', 5]],
        };
    }

    /** @return array{name: string, description: string, steps: list<array<string, mixed>>} what SaveSequence stores */
    public function draft(): array
    {
        $texts = (array) __("sequences::library.ready.$this->value.steps");

        return [
            'name' => $this->label(),
            'description' => $this->description(),
            'steps' => array_map(static fn (array $step, array $text): array => [
                'id' => (string) Str::ulid(), 'kind' => $step[0], 'gap' => $step[1], 'unit' => 'business', ...$text,
            ], $this->steps(), $texts),
        ];
    }
}
