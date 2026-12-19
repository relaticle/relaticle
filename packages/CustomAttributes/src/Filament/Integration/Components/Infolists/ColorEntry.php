<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Infolists;

use Filament\Infolists\Components\ColorEntry as BaseColorEntry;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractInfolistEntry;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class ColorEntry extends AbstractInfolistEntry
{
    public function make(CustomAttribute $customAttribute): BaseColorEntry
    {
        return BaseColorEntry::make($customAttribute->getFieldName())
            ->label($customAttribute->name)
            ->state(fn (mixed $record) => $record->getCustomAttributeValue($customAttribute));
    }
}
