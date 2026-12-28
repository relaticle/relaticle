<?php

declare(strict_types=1);

namespace App\Actions\Company;

use AnourValar\EloquentSerialize\Facades\EloquentSerializeFacade;
use App\Data\CompanyTableRows;
use App\Filament\Exports\CompanyExporter;
use App\Models\Company;
use App\Models\Export;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Companies\CompanyTableQuery;
use Filament\Actions\Exports\ExportDispatcher;
use Filament\Actions\Exports\Jobs\PrepareCsvExport;
use Illuminate\Support\Facades\DB;

final readonly class ExportCompanies
{
    private const int CHUNK_SIZE = 100;

    public function __construct(private CompanyTableQuery $companies, private ExportDispatcher $dispatcher) {}

    /**
     * @param  array<string, string>  $columnMap
     * @param  list<string>  $only
     */
    public function execute(User $user, Workspace $workspace, CompanyTableRows $rows, array $columnMap, array $only = []): Export
    {
        abort_unless($user->can('exportAny', Company::class), 403);

        $companies = $this->companies->for($user, $workspace, $rows)->with(['customAttributeValues.customAttribute.options']);

        if ($only !== []) {
            $companies->whereKey($only);
        }

        $export = new Export;
        $export->user()->associate($user);
        $export->exporter = CompanyExporter::class;
        $export->total_rows = $companies->toBase()->getCountForPagination();

        $exporter = $export->getExporter($columnMap, options: []);
        $export->file_disk = $exporter->getFileDiskName();

        DB::transaction(function () use ($export, $exporter): void {
            $export->save();
            $export->file_name = $exporter->getFileName($export);
            $export->save();
        });

        $export->deleteFileDirectory();
        $export->unsetRelation('user');

        $this->dispatcher->dispatch(
            export: $export,
            serializedQuery: EloquentSerializeFacade::serialize($companies),
            columnMap: $columnMap,
            options: [],
            formats: $exporter->getFormats(),
            records: null,
            job: PrepareCsvExport::class,
            chunkSize: self::CHUNK_SIZE,
            jobQueue: $exporter->getJobQueue(),
            jobConnection: $exporter->getJobConnection(),
            jobBatchName: $exporter->getJobBatchName(),
            authGuard: 'web',
        );

        return $export;
    }
}
