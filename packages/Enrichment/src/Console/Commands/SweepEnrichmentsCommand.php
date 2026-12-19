<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Console\Commands;

use App\Enums\CreationSource;
use App\Models\Scopes\WorkspaceScope;
use App\Models\Workspace;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Relaticle\Enrichment\Actions\EnrichAsOwner;
use Relaticle\Enrichment\Actions\RequestEnrichments;
use Relaticle\Enrichment\EnrichmentGate;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use stdClass;

#[Description('Look up once every existing person and company that has no lookup, newest first, inside the allowance')]
#[Signature('enrichment:sweep {--force : Request the lookups, instead of only reporting how many records have none}')]
final class SweepEnrichmentsCommand extends Command
{
    public function handle(EnrichAsOwner $enrich): void
    {
        if (! EnrichmentGate::configured()) {
            $this->info('Enrichment is not configured, so no workspace has an allowance.');

            return;
        }

        $force = $this->option('force') === true;
        $records = 0;
        $queued = 0;
        Workspace::query()->eachById(function (Workspace $workspace) use ($enrich, $force, &$records, &$queued): void {
            if (EnrichmentGate::allowance($workspace->getKey()) === 0) {
                return;
            }

            $unseen = DB::query()->fromSub($this->unseen($workspace, EnrichmentKind::PeopleLinkedIn)
                ->unionAll($this->unseen($workspace, EnrichmentKind::CompaniesProfile)), 'unseen');
            if (! $force) {
                $records += $unseen->count();

                return;
            }

            // Record keys are ULIDs, so the newest record sorts first across both kinds.
            $unseen->chunkByIdDesc(RequestEnrichments::MAX_ITEMS, function (Collection $rows) use ($enrich, $workspace, &$records, &$queued): void {
                foreach ($rows->chunkWhile(static fn (stdClass $row, int $key, Collection $run): bool => $row->kind === $run->last()->kind) as $run) {
                    $results = $enrich->execute($workspace, EnrichmentKind::from($run->first()->kind), array_values($run->map(static fn (stdClass $row): string => $row->id)->all()));
                    $queued += count(array_filter($results, static fn (array $result): bool => $result['error'] === null));
                }

                $records += $rows->count();
            });
        });

        $this->info($force
            ? "Requested lookups for {$records} record(s) and queued {$queued}. The rest wait for the allowance or cannot be looked up."
            : "{$records} record(s) have no lookup. Run with --force to request them.");
    }

    private function unseen(Workspace $workspace, EnrichmentKind $kind): Builder
    {
        $model = $kind->model();
        $record = new $model;

        return $model::query()->withoutGlobalScope(WorkspaceScope::class)
            ->select('id')
            ->selectRaw('? as kind', [$kind->value])
            ->where('workspace_id', $workspace->getKey())
            ->where('creation_source', '!=', CreationSource::SAMPLE)
            ->whereNotExists(static fn (Builder $rows): Builder => $rows->selectRaw('1')->from('enrichments')
                ->where('record_type', $record->getMorphClass())
                ->whereColumn('record_id', $record->qualifyColumn('id'))
                ->where('kind', $kind->value))
            ->toBase();
    }
}
