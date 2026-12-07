<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Concerns\Shared;

use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Columns\TextColumn;
use Relaticle\CustomAttributes\Models\CustomAttribute;

trait ConfiguresCurrencyFormatting
{
    protected function applyCurrencyFormatting(TextColumn|TextEntry $component, CustomAttribute $customAttribute): void
    {
        if ($customAttribute->getCurrencyDisplayType() === 'code') {
            $component
                ->numeric(decimalPlaces: $customAttribute->getDecimalPlaces())
                ->prefix($customAttribute->getCurrencyCode().' ');
        } else {
            $component->money(
                $customAttribute->getCurrencyCode(),
                decimalPlaces: $customAttribute->getDecimalPlaces(),
            );
        }
    }
}
