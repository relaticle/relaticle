<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables;

use Closure;
use Filament\Tables\Columns\TextColumn;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;

trait ConfiguresLinkedValues
{
    /**
     * @param  Closure(mixed): ?array{href: string, label: string, copy: string, external: bool}  $toEntry
     */
    protected function configureLinkedValues(TextColumn $column, CustomAttribute $customAttribute, string $menuLabel, Closure $toEntry): TextColumn
    {
        return $column
            ->view('custom-attributes::tables.columns.linked-values-column')
            ->viewData(['menuLabel' => $menuLabel])
            ->disabledClick()
            ->sortable(false)
            ->getStateUsing(function (HasCustomAttributes $record) use ($customAttribute, $toEntry): array {
                $value = $record->getCustomAttributeValue($customAttribute);

                return collect(is_array($value) ? $value : [$value])
                    ->filter(filled(...))
                    ->map($toEntry)
                    ->filter()
                    ->values()
                    ->all();
            });
    }
}
