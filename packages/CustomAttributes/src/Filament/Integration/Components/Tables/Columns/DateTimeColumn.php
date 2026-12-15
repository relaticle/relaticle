<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns;

use Filament\Tables\Columns\Column as BaseColumn;
use Filament\Tables\Columns\TextColumn as BaseTextColumn;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractTableColumn;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresColumnLabel;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresSearchable;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresSortable;
use Relaticle\CustomAttributes\Models\CustomAttribute;

class DateTimeColumn extends AbstractTableColumn
{
    use ConfiguresColumnLabel;
    use ConfiguresSearchable;
    use ConfiguresSortable;

    public function make(CustomAttribute $customAttribute): BaseColumn
    {
        $column = BaseTextColumn::make($customAttribute->getFieldName());

        $this->configureLabel($column, $customAttribute);
        $this->configureSortable($column, $customAttribute);
        $this->configureSearchable($column, $customAttribute);

        $column->getStateUsing(function (mixed $record) use ($customAttribute) {
            $value = $record->getCustomAttributeValue($customAttribute);

            if ($value && $customAttribute->isDateTimeField()) {
                $format = CustomAttributes::dateTimeDisplayFormat() ?? 'M j, Y H:i';

                return $value->format($format);
            }

            if ($value && $customAttribute->isDateField()) {
                $format = CustomAttributes::dateDisplayFormat() ?? 'M j, Y';

                return $value->format($format);
            }

            return $value;
        });

        return $column;
    }
}
