<?php

declare(strict_types=1);

namespace App\Filament\Resources\CompanyResource\Pages;

use App\Data\OpenedTable;
use App\Enums\CrmEntity;
use App\Filament\Exports\CompanyExporter;
use App\Filament\Resources\CompanyResource;
use App\Filament\Tables\Concerns\CreatesTableAttribute;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Queries\Companies\CompanyTableQuery;
use App\Services\Companies\CompaniesTable;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\ExportAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Filters\TrashedFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Override;
use Relaticle\Enrichment\Filament\AutofillActions;

/** The forms and questions of the companies list that Filament still draws over the React page. */
final class CompanyDialogs extends ListRecords
{
    use CreatesTableAttribute;

    public const string CHANGED = 'companies-changed';

    /** @var class-string<CompanyResource> */
    protected static string $resource = CompanyResource::class;

    protected string $view = 'filament.app.company-dialogs';

    /** What the React list filters and sorts by, as its address says it. */
    public string $address = '';

    public function autofillColumnAction(): Action
    {
        return AutofillActions::column(Company::class);
    }

    public function autofillSettingsAction(): Action
    {
        return AutofillActions::settings(Company::class);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    #[Override]
    public function callMountedAction(array $arguments = []): mixed
    {
        $result = parent::callMountedAction($arguments);
        $this->dispatch(self::CHANGED);

        return $result;
    }

    /**
     * @return Builder<Model>
     */
    #[Override]
    public function getFilteredTableQuery(): Builder
    {
        return $this->listedCompanies();
    }

    /**
     * @return Builder<Model>
     */
    #[Override]
    public function getFilteredSortedTableQuery(): Builder
    {
        return $this->listedCompanies();
    }

    /**
     * @return Builder<Model>
     */
    #[Override]
    public function getTableQueryForExport(): Builder
    {
        return $this->listedCompanies();
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Override]
    public function getTableFilterState(string $name): ?array
    {
        return $name === TrashedFilter::class ? $this->opened()->state->filters['trashed'] : parent::getTableFilterState($name);
    }

    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
            ExportAction::make()
                ->modalHeading(__('filament/resources/company.pages.list.actions.export.heading'))
                ->exporter(CompanyExporter::class)
                ->authorize('exportAny', Company::class),
        ];
    }

    protected function attributeEntity(): CrmEntity
    {
        return CrmEntity::Company;
    }

    protected function attributeCreated(CustomAttribute $field): void
    {
        $this->notifyTableAttributeAdded($field);
    }

    /**
     * @return Builder<Model>
     */
    private function listedCompanies(): Builder
    {
        $table = resolve(CompaniesTable::class);

        return resolve(CompanyTableQuery::class)->for($this->viewer(), $table->workspace(), $table->rows($this->viewer(), $table->workspace(), $this->opened()));
    }

    private function opened(): OpenedTable
    {
        $table = resolve(CompaniesTable::class);
        parse_str(ltrim($this->address, '?'), $address);

        return $table->open($this->viewer(), $table->workspace(), $address, isBareArrival: false);
    }

    private function viewer(): User
    {
        /** @var User */
        return auth()->user();
    }
}
