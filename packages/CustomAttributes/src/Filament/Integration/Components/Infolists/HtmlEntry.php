<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Infolists;

use Filament\Infolists\Components\TextEntry as BaseTextEntry;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractInfolistEntry;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class HtmlEntry extends AbstractInfolistEntry
{
    public function make(CustomAttribute $customAttribute): BaseTextEntry
    {
        return BaseTextEntry::make($customAttribute->getFieldName())
            ->html()
            ->label($customAttribute->name)
            ->state(fn (mixed $record) => $record->getCustomAttributeValue($customAttribute));
    }
}
