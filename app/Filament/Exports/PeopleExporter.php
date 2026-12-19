<?php

declare(strict_types=1);

namespace App\Filament\Exports;

use App\Models\People;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Models\Export;
use Relaticle\CustomAttributes\Facades\CustomAttributes;

final class PeopleExporter extends BaseExporter
{
    protected static ?string $model = People::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('id')
                ->label(__('filament/exports.columns.id')),
            ExportColumn::make('workspace.name')
                ->label(__('filament/exports.columns.workspace')),
            ExportColumn::make('creator.name')
                ->label(__('filament/exports.columns.creator')),
            ExportColumn::make('creation_source')
                ->label(__('filament/exports.columns.creation_source'))
                ->formatStateUsing(fn (mixed $state): string => $state->value ?? (string) $state),
            ExportColumn::make('company.name')
                ->label(__('filament/exports.columns.company')),
            ExportColumn::make('name')
                ->label(__('filament/exports.columns.person_name')),
            self::dateTimeColumn('created_at', __('filament/exports.columns.created_at')),
            self::dateTimeColumn('updated_at', __('filament/exports.columns.updated_at')),
            self::dateTimeColumn('deleted_at', __('filament/exports.columns.deleted_at')),

            ...self::customAttributeColumns(CustomAttributes::exporter()->forModel(self::getModel())->columns()),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        return self::completedBody($export, 'people');
    }
}
