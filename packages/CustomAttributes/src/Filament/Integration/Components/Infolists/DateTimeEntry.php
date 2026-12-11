<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Infolists;

use Filament\Infolists\Components\TextEntry;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractInfolistEntry;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class DateTimeEntry extends AbstractInfolistEntry
{
    public function make(CustomAttribute $customAttribute): TextEntry
    {
        $isDateTime = $customAttribute->isDateTimeField();

        $format = $isDateTime
            ? (CustomAttributes::dateTimeDisplayFormat() ?? 'Y-m-d H:i:s')
            : (CustomAttributes::dateDisplayFormat() ?? 'Y-m-d');

        $entry = TextEntry::make($customAttribute->getFieldName())
            ->placeholder($format);

        $isDateTime
            ? $entry->dateTime($format)
            : $entry->date($format);

        return $entry
            ->label($customAttribute->name)
            ->state(fn (mixed $record) => $record->getCustomAttributeValue($customAttribute));
    }
}
