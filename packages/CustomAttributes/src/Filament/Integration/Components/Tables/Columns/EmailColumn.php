<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns;

use Filament\Tables\Columns\TextColumn as BaseTextColumn;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractTableColumn;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresColumnLabel;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresSearchable;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomFields;
use Relaticle\CustomAttributes\Models\CustomField;

final class EmailColumn extends AbstractTableColumn
{
    use ConfiguresColumnLabel;
    use ConfiguresSearchable;

    public function make(CustomField $customField): BaseTextColumn
    {
        $column = BaseTextColumn::make($customField->getFieldName())
            ->view('custom-fields::tables.columns.email-column');

        $this->configureLabel($column, $customField);
        $this->configureSearchable($column, $customField);

        $column
            ->width('200px')
            ->disabledClick()
            ->sortable(false)
            ->getStateUsing(function (HasCustomFields $record) use ($customField): array {
                $value = $record->getCustomFieldValue($customField);

                if (! is_array($value)) {
                    $value = filled($value) ? [$value] : [];
                }

                return array_filter($value, filled(...));
            });

        return $column;
    }
}
