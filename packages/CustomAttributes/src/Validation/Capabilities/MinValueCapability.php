<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Validation\Capabilities;

use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Relaticle\CustomAttributes\Contracts\ValidationCapability;

final readonly class MinValueCapability implements ValidationCapability
{
    public function key(): string
    {
        return 'min_value';
    }

    public function label(): string
    {
        return __('custom-fields::custom-fields.validation.min_value');
    }

    /** @return array<int, Component> */
    public function formSchema(string $statePath): array
    {
        return [
            TextInput::make($statePath.'.min_value')
                ->numeric()
                ->label(__('custom-fields::custom-fields.validation.min_value')),
        ];
    }

    public function applyToComponent(Field $component, mixed $value): void
    {
        if ($value === null) {
            return;
        }

        $component->minValue((float) $value); // @phpstan-ignore method.notFound
    }

    /** @return array<int, string> */
    public function toRules(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        return ['min:'.(float) $value];
    }
}
