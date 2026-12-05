<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Validation\Capabilities;

use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Relaticle\CustomAttributes\Contracts\ValidationCapability;

final readonly class MaxSelectionsCapability implements ValidationCapability
{
    public function key(): string
    {
        return 'max_selections';
    }

    public function label(): string
    {
        return __('custom-fields::custom-fields.validation.max_selections');
    }

    /** @return array<int, Component> */
    public function formSchema(string $statePath): array
    {
        return [
            TextInput::make($statePath.'.max_selections')
                ->numeric()
                ->integer()
                ->minValue(1)
                ->label(__('custom-fields::custom-fields.validation.max_selections')),
        ];
    }

    public function applyToComponent(Field $component, mixed $value): void
    {
        if ($value === null) {
            return;
        }

        if (! method_exists($component, 'maxItems')) {
            return;
        }

        $component->maxItems((int) $value);
    }

    /** @return array<int, string> */
    public function toRules(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        return ['max:'.(int) $value];
    }
}
