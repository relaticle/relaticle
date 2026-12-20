<?php

declare(strict_types=1);

namespace App\Filament\Exports;

use App\Models\Task;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Facades\CustomAttributes;

final class TaskExporter extends BaseExporter
{
    protected static ?string $model = Task::class;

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
            ExportColumn::make('title')
                ->label(__('filament/exports.columns.title')),
            ExportColumn::make('companies.name')
                ->label(__('filament/exports.columns.companies')),
            ExportColumn::make('people.name')
                ->label(__('filament/exports.columns.people')),
            ExportColumn::make('opportunities.id')
                ->label(__('filament/exports.columns.opportunity_id')),
            ExportColumn::make('assignees.email')
                ->label(__('filament/exports.columns.assignee_email')),
            self::dateTimeColumn('created_at', __('filament/exports.columns.created_at')),
            self::dateTimeColumn('updated_at', __('filament/exports.columns.updated_at')),

            ...self::customAttributeColumns(CustomAttributes::exporter()->forModel(self::getModel())->columns()),
        ];
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public static function modifyQuery(Builder $query): Builder
    {
        return parent::modifyQuery($query)->with(['companies', 'people', 'opportunities', 'assignees']);
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        return self::completedBody($export, 'task');
    }
}
