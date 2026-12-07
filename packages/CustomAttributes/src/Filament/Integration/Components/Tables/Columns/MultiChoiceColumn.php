<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns;

use Filament\Tables\Columns\Column as BaseColumn;
use Filament\Tables\Columns\TextColumn as BaseTextColumn;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractTableColumn;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Shared\ConfiguresBadgeColors;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables\ConfiguresColumnLabel;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Services\ValueResolver\LookupMultiValueResolver;

final class MultiChoiceColumn extends AbstractTableColumn
{
    use ConfiguresBadgeColors;
    use ConfiguresColumnLabel;

    public function __construct(public LookupMultiValueResolver $valueResolver) {}

    public function make(CustomAttribute $customAttribute): BaseColumn
    {
        $column = BaseTextColumn::make($customAttribute->getFieldName());

        $this->configureLabel($column, $customAttribute);

        $limit = 3;

        $column
            ->sortable(false)
            ->getStateUsing(function (HasCustomAttributes $record) use ($customAttribute, $limit): array {
                $values = $this->valueResolver->resolve($record, $customAttribute);

                if (count($values) <= $limit) {
                    return $values;
                }

                $remaining = count($values) - $limit;

                return [...array_slice($values, 0, $limit), '+'.$remaining];
            });

        $column = $this->applyBadgeColorsIfEnabled($column, $customAttribute);

        if (! $column->isBadge()) {
            $column->badge()->color('gray');
        }

        return $column;
    }
}
