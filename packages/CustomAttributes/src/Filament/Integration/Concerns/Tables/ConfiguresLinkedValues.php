<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Concerns\Tables;

use Closure;
use Filament\Tables\Columns\TextColumn;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomFields;
use Relaticle\CustomAttributes\Models\CustomField;

trait ConfiguresLinkedValues
{
    /**
     * @param  Closure(mixed): ?array{href: string, label: string, copy: string, external: bool}  $toEntry
     */
    protected function configureLinkedValues(TextColumn $column, CustomField $customField, string $menuLabel, Closure $toEntry): TextColumn
    {
        return $column
            ->view('custom-fields::tables.columns.linked-values-column')
            ->viewData(['menuLabel' => $menuLabel])
            ->disabledClick()
            ->sortable(false)
            ->getStateUsing(function (HasCustomFields $record) use ($customField, $toEntry): array {
                $value = $record->getCustomFieldValue($customField);

                return collect(is_array($value) ? $value : [$value])
                    ->filter(filled(...))
                    ->map($toEntry)
                    ->filter()
                    ->values()
                    ->all();
            });
    }
}
