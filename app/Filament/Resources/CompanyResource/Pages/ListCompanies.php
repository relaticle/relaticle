<?php

declare(strict_types=1);

namespace App\Filament\Resources\CompanyResource\Pages;

use App\Filament\Actions\ImportExportActionGroup;
use App\Filament\Concerns\HasCustomAttributeColumns;
use App\Filament\Concerns\HasViewSwitcher;
use App\Filament\Exports\CompanyExporter;
use App\Filament\Resources\CompanyResource;
use App\Models\Company;
use App\Web\Records\Controllers\RecordPageController;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\ExportAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Size;
use Livewire\Attributes\On;
use Override;
use Relaticle\CustomAttributes\Contracts\TracksPendingValues;
use Relaticle\Enrichment\Filament\AutofillActions;
use Relaticle\ImportWizard\Filament\Pages\ImportCompanies;

final class ListCompanies extends ListRecords implements TracksPendingValues
{
    use HasCustomAttributeColumns;
    use HasViewSwitcher;

    /** @var class-string<CompanyResource> */
    protected static string $resource = CompanyResource::class;

    protected static string|array $routeMiddleware = 'react.pages:'.RecordPageController::class.',index,companies';

    /**
     * Get the actions available on the resource index header.
     */
    public function autofillColumnAction(): Action
    {
        return AutofillActions::column(Company::class);
    }

    public function autofillSettingsAction(): Action
    {
        return AutofillActions::settings(Company::class);
    }

    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            ImportExportActionGroup::make([
                Action::make('import')
                    ->label(__('filament/resources/company.pages.list.actions.import.label'))
                    ->icon('lucide-upload')
                    ->url(ImportCompanies::getUrl())
                    ->visible(ImportCompanies::canAccess(...)),
                ExportAction::make()
                    ->label(__('filament/resources/company.pages.list.actions.export.label'))
                    ->modalHeading(__('filament/resources/company.pages.list.actions.export.heading'))
                    ->exporter(CompanyExporter::class)
                    ->authorize('exportAny', Company::class),
            ])->label(__('filament/resources/company.pages.list.actions.import_export.label')),
            CreateAction::make()->icon('lucide-plus')->size(Size::Small),
        ];
    }

    #[On('ai-write-completed')]
    public function refreshOnAiWrite(): void
    {
        // Filament table auto-refreshes on Livewire re-render
    }
}
