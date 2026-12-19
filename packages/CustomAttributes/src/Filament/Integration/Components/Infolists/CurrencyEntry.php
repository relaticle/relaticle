<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Infolists;

use Filament\Infolists\Components\TextEntry as BaseTextEntry;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractInfolistEntry;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Shared\ConfiguresCurrencyFormatting;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class CurrencyEntry extends AbstractInfolistEntry
{
    use ConfiguresCurrencyFormatting;

    public function make(CustomAttribute $customAttribute): BaseTextEntry
    {
        $entry = BaseTextEntry::make($customAttribute->getFieldName())
            ->label($customAttribute->name)
            ->state(fn (mixed $record) => $record->getCustomAttributeValue($customAttribute));

        $this->applyCurrencyFormatting($entry, $customAttribute);

        return $entry;
    }
}
