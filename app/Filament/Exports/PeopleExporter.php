<?php

declare(strict_types=1);

namespace App\Filament\Exports;

use App\Models\People;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Number;
use Relaticle\CustomAttributes\Facades\CustomFields;

final class PeopleExporter extends BaseExporter
{
    protected static ?string $model = People::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('id')
                ->label(__('filament/exports.columns.id')),
            ExportColumn::make('workspace.name'),
            ExportColumn::make('creator.name'),
            ExportColumn::make('creation_source')
                ->label(__('filament/exports.columns.creation_source'))
                ->formatStateUsing(fn (mixed $state): string => $state->value ?? (string) $state),
            ExportColumn::make('company.name'),
            ExportColumn::make('name'),
            self::dateTimeColumn('created_at', __('filament/exports.columns.created_at')),
            self::dateTimeColumn('updated_at', __('filament/exports.columns.updated_at')),
            self::dateTimeColumn('deleted_at', __('filament/exports.columns.deleted_at')),

            ...self::customFieldColumns(CustomFields::exporter()->forModel(self::getModel())->columns()),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $successfulRows = $export->successful_rows ?? 0;
        $body = 'Your people export has completed and '.Number::format($successfulRows).' '.str('row')->plural($successfulRows).' exported.';

        if (($failedRowsCount = $export->getFailedRowsCount()) !== 0) {
            $body .= ' '.Number::format($failedRowsCount).' '.str('row')->plural($failedRowsCount).' failed to export.';
        }

        return $body;
    }
}
