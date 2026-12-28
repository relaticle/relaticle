<?php

declare(strict_types=1);

namespace App\Filament\Resources\CompanyResource\Pages;

use App\Data\OpenedTable;
use App\Filament\Resources\CompanyResource;
use App\Models\User;
use App\Queries\Companies\CompanyTableQuery;
use App\Services\Companies\CompaniesTable;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Filters\TrashedFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Override;

// Filament still draws the record preview over the React list.
final class CompanyDialogs extends ListRecords
{
    /** @var class-string<CompanyResource> */
    protected static string $resource = CompanyResource::class;

    protected string $view = 'filament.app.company-dialogs';

    public string $address = '';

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
     * @return array<string, mixed>|null
     */
    #[Override]
    public function getTableFilterState(string $name): ?array
    {
        return $name === TrashedFilter::class ? $this->opened()->state->filters['trashed'] : parent::getTableFilterState($name);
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
