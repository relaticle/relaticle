<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Infolists;

use Filament\Infolists\Components\IconEntry as BaseIconEntry;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractInfolistEntry;
use Relaticle\CustomAttributes\Models\CustomField;

final class BooleanEntry extends AbstractInfolistEntry
{
    public function make(CustomField $customField): BaseIconEntry
    {
        return BaseIconEntry::make($customField->getFieldName())
            ->boolean()
            ->trueColor('primary')
            ->falseColor('gray')
            ->label($customField->name)
            ->state(fn (mixed $record): bool => (bool) $record->getCustomFieldValue($customField));
    }
}
