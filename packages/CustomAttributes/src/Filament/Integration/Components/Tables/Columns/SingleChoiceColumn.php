<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns;

use Filament\Tables\Columns\Column as BaseColumn;
use Filament\Tables\Columns\TextColumn as BaseTextColumn;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractTableColumn;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Shared\ConfiguresBadgeColors;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresColumnLabel;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresSortable;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomFields;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\Services\ValueResolver\LookupSingleValueResolver;

final class SingleChoiceColumn extends AbstractTableColumn
{
    use ConfiguresBadgeColors;
    use ConfiguresColumnLabel;
    use ConfiguresSortable;

    public function __construct(public LookupSingleValueResolver $valueResolver) {}

    public function make(CustomField $customField): BaseColumn
    {
        $column = BaseTextColumn::make($customField->getFieldName());

        $this->configureLabel($column, $customField);
        $this->configureSortable($column, $customField);

        $column
            ->getStateUsing(fn (HasCustomFields $record): string => $this->valueResolver->resolve($record, $customField))
            ->searchable(false);

        $column = $this->applyBadgeColorsIfEnabled($column, $customField);

        if (! $column->isBadge()) {
            $column->badge()->color('gray');
        }

        return $column;
    }
}
