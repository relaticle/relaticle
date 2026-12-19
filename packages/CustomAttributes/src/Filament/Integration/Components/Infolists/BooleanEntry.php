<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Infolists;

use Filament\Infolists\Components\IconEntry as BaseIconEntry;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractInfolistEntry;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class BooleanEntry extends AbstractInfolistEntry
{
    public function make(CustomAttribute $customAttribute): BaseIconEntry
    {
        return BaseIconEntry::make($customAttribute->getFieldName())
            ->boolean()
            ->trueColor('primary')
            ->falseColor('gray')
            ->label($customAttribute->name)
            ->state(fn (mixed $record): bool => (bool) $record->getCustomAttributeValue($customAttribute));
    }
}
