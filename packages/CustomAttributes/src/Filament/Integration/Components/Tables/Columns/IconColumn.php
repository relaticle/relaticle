<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns;

use Filament\Tables\Columns\IconColumn as BaseIconColumn;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractTableColumn;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresColumnLabel;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresSortable;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomFields;
use Relaticle\CustomAttributes\Models\CustomField;

final class IconColumn extends AbstractTableColumn
{
    use ConfiguresColumnLabel;
    use ConfiguresSortable;

    public function make(CustomField $customField): BaseIconColumn
    {
        $column = BaseIconColumn::make($customField->getFieldName())
            ->boolean()
            ->trueColor('primary')
            ->falseColor('gray');

        $this->configureLabel($column, $customField);
        $this->configureSortable($column, $customField);

        $column
            ->searchable(false)
            ->getStateUsing(fn (HasCustomFields $record): mixed => $record->getCustomFieldValue($customField) ?? false);

        return $column;
    }
}
