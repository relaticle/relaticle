<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Infolists;

use Filament\Infolists\Components\ViewEntry;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractInfolistEntry;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class PhoneEntry extends AbstractInfolistEntry
{
    public function make(CustomAttribute $customAttribute): ViewEntry
    {
        return ViewEntry::make($customAttribute->getFieldName())
            ->label($customAttribute->name)
            ->view('custom-attributes::infolists.phone-entry')
            ->state(fn (mixed $record) => $record->getCustomAttributeValue($customAttribute));
    }
}
