<?php

declare(strict_types=1);

namespace App\Domain\Records\Actions;

use AnourValar\EloquentSerialize\Facades\EloquentSerializeFacade;
use App\Domain\Records\Data\RecordTableRows;
use App\Domain\Records\Queries\RecordTableQuery;
use App\Models\Export;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use Filament\Actions\Exports\ExportDispatcher;
use Filament\Actions\Exports\Jobs\PrepareCsvExport;
use Illuminate\Support\Facades\DB;

final readonly class ExportRecords
{
    private const int CHUNK_SIZE = 100;

    public function __construct(private RecordTableQuery $query, private ExportDispatcher $dispatcher) {}

    /**
     * @param  array<string, string>  $columnMap
     * @param  list<string>  $only
     */
    public function execute(RecordPage $records, User $user, Workspace $workspace, RecordTableRows $rows, array $columnMap, array $only = []): Export
    {
        abort_unless($user->can('exportAny', $records->entity()->model()), 403);

        $matching = $this->query->for($records, $user, $workspace, $rows)->with(['customAttributeValues.customAttribute.options']);

        if ($only !== []) {
            $matching->whereKey($only);
        }

        $export = new Export;
        $export->user()->associate($user);
        $export->exporter = $records->exporter();
        $export->total_rows = $matching->toBase()->getCountForPagination();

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
            serializedQuery: EloquentSerializeFacade::serialize($matching),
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
