<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Livewire;

use Livewire\Form;

final class SequenceSettings extends Form
{
    /** @var list<int> */
    public array $days;

    public string $starts_at;

    public string $ends_at;

    public string $timezone;

    public bool $exit_on_meeting = false;

    /** @var list<string> */
    public array $exit_stages = [];

    /** @var array<string, mixed>|null */
    public ?array $trigger = null;

    public bool $one_conversation = true;

    public bool $signature = true;

    public string $unsubscribe = 'default';
}
