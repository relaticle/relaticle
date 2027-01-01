<?php

declare(strict_types=1);

namespace App\Domain\Records\Actions;

use AnourValar\EloquentSerialize\Facades\EloquentSerializeFacade;
use App\Domain\Records\Data\RecordTableRows;
use App\Domain\Records\Queries\RecordTableQuery;
use App\Enums\CrmEntity;
use App\Models\Export;
use App\Models\User;
use App\Models\Workspace;
use Filament\Actions\Exports\ExportDispatcher;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Jobs\PrepareCsvExport;
use Illuminate\Support\Facades\DB;

final readonly class ExportRecords
{
    private const int CHUNK_SIZE = 100;

    public function __construct(private RecordTableQuery $query, private ExportDispatcher $dispatcher) {}

    /**
     * @param  class-string<Exporter>  $exporter
     * @param  array<string, string>  $columnMap
     * @param  list<string>  $only
     */
    public function execute(CrmEntity $entity, string $exporter, User $user, Workspace $workspace, RecordTableRows $rows, array $columnMap, array $only = []): Export
    {
        abort_unless($user->can('exportAny', $entity->model()), 403);

        $matching = $this->query->for($entity, $user, $workspace, $rows)->with(['customAttributeValues.customAttribute.options']);

        if ($only !== []) {
            $matching->whereKey($only);
        }

        $export = new Export;
        $export->user()->associate($user);
        $export->exporter = $exporter;
        $export->total_rows = $matching->toBase()->getCountForPagination();

        $file = $export->getExporter($columnMap, options: []);
        $export->file_disk = $file->getFileDiskName();

        DB::transaction(function () use ($export, $file): void {
            $export->save();
            $export->file_name = $file->getFileName($export);
            $export->save();
        });

        $export->deleteFileDirectory();
        $export->unsetRelation('user');

        $this->dispatcher->dispatch(
            export: $export,
            serializedQuery: EloquentSerializeFacade::serialize($matching),
            columnMap: $columnMap,
            options: [],
            formats: $file->getFormats(),
            records: null,
            job: PrepareCsvExport::class,
            chunkSize: self::CHUNK_SIZE,
            jobQueue: $file->getJobQueue(),
            jobConnection: $file->getJobConnection(),
            jobBatchName: $file->getJobBatchName(),
            authGuard: 'web',
        );

        return $export;
    }
}
