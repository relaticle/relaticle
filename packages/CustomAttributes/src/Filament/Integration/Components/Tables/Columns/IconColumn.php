<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns;

use Filament\Tables\Columns\IconColumn as BaseIconColumn;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractTableColumn;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresColumnLabel;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresSortable;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class IconColumn extends AbstractTableColumn
{
    use ConfiguresColumnLabel;
    use ConfiguresSortable;

    public function make(CustomAttribute $customAttribute): BaseIconColumn
    {
        $column = BaseIconColumn::make($customAttribute->getFieldName())
            ->boolean()
            ->trueColor('primary')
            ->falseColor('gray');

        $this->configureLabel($column, $customAttribute);
        $this->configureSortable($column, $customAttribute);

        $column
            ->searchable(false)
            ->getStateUsing(fn (HasCustomAttributes $record): mixed => $record->getCustomAttributeValue($customAttribute) ?? false);

        return $column;
    }
}
