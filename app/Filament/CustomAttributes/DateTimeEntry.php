<?php

declare(strict_types=1);

namespace App\Filament\CustomAttributes;

use Filament\Infolists\Components\TextEntry;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractInfolistEntry;
use Relaticle\CustomAttributes\Models\CustomAttribute;

/**
 * The package entry falls back to a literal `Y-m-d H:i:s` when the package has no display
 * format configured, which it never does here, so a record's view page printed
 * `2026-08-19 08:30:00` for the same field the table beside it rendered as
 * `Aug 19, 2026 08:30`.
 *
 * Pass the format through untouched, null included, so Filament resolves it to the panel's
 * own default. Same fix already applied to the table column in {@see DateTimeColumn}: the
 * two surfaces have to agree, and neither should hardcode a literal the panel did not pick.
 *
 * Written out rather than subclassed because the package entry is final.
 */
final class DateTimeEntry extends AbstractInfolistEntry
{
    public function make(CustomAttribute $customAttribute): TextEntry
    {
        $isDateTime = $customAttribute->isDateTimeField();

        $format = $isDateTime
            ? CustomAttributes::dateTimeDisplayFormat()
            : CustomAttributes::dateDisplayFormat();

        $entry = TextEntry::make($customAttribute->getFieldName())
            ->label($customAttribute->name)
            ->state(fn (mixed $record): mixed => $record->getCustomAttributeValue($customAttribute));

        return $isDateTime
            ? $entry->dateTime($format)
            : $entry->date($format);
    }
}
