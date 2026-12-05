<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Validation\Capabilities;

use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Relaticle\CustomAttributes\Contracts\ValidationCapability;

final readonly class MinLengthCapability implements ValidationCapability
{
    public function key(): string
    {
        return 'min_length';
    }

    public function label(): string
    {
        return __('custom-fields::custom-fields.validation.min_length');
    }

    /** @return array<int, Component> */
    public function formSchema(string $statePath): array
    {
        return [
            TextInput::make($statePath.'.min_length')
                ->numeric()
                ->integer()
                ->minValue(0)
                ->label(__('custom-fields::custom-fields.validation.min_length')),
        ];
    }

    public function applyToComponent(Field $component, mixed $value): void
    {
        if ($value === null) {
            return;
        }

        $component->minLength((int) $value); // @phpstan-ignore method.notFound
    }

    /** @return array<int, string> */
    public function toRules(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        return ['min:'.(int) $value];
    }
}
