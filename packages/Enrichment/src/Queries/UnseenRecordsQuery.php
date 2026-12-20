<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Queries;

use App\Enums\CreationSource;
use App\Models\Scopes\WorkspaceScope;
use Illuminate\Database\Query\Builder;
use Relaticle\Enrichment\Enums\EnrichmentKind;

final readonly class UnseenRecordsQuery
{
    public function for(string $workspaceId, EnrichmentKind $kind): Builder
    {
        $model = $kind->model();
        $record = new $model;

        return $model::query()->withoutGlobalScope(WorkspaceScope::class)
            ->select($record->qualifyColumn('id'))
            ->selectRaw('? as kind', [$kind->value])
            ->where('workspace_id', $workspaceId)
            ->where('creation_source', '!=', CreationSource::SAMPLE)
            ->whereNotExists(static fn (Builder $rows): Builder => $rows->selectRaw('1')->from('enrichments')
                ->where('record_type', $record->getMorphClass())
                ->whereColumn('record_id', $record->qualifyColumn('id'))
                ->where('kind', $kind->value))
            ->toBase();
    }
}
