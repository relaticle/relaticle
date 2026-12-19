<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Console\Commands;

use App\Contracts\Entitlements;
use App\Models\Workspace;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Relaticle\Enrichment\Actions\EnrichAsOwner;
use Relaticle\Enrichment\Actions\RequestEnrichments;
use Relaticle\Enrichment\EnrichmentGate;
use Relaticle\Enrichment\EnrichmentUsage;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Queries\UnseenRecordsQuery;
use stdClass;

#[Description('Look up every person and company that has no lookup, newest first, inside the allowance')]
#[Signature('enrichment:sweep {--force : Request the lookups, instead of only reporting how many records have none}')]
final class SweepEnrichmentsCommand extends Command
{
    private int $records = 0;

    private int $queued = 0;

    public function handle(EnrichAsOwner $enrich, UnseenRecordsQuery $unseen, Entitlements $entitlements): void
    {
        if (! EnrichmentGate::configured()) {
            $this->info('Enrichment is not configured, so no workspace has an allowance.');

            return;
        }

        $force = $this->option('force') === true;
        [$this->records, $this->queued] = [0, 0];
        Workspace::query()->has('owner')->eachById(function (Workspace $workspace) use ($enrich, $unseen, $entitlements, $force): void {
            if ($entitlements->enrichmentAllowance($workspace) === 0) {
                return;
            }

            $records = DB::query()->fromSub($unseen->for($workspace->getKey(), EnrichmentKind::PeopleLinkedIn)
                ->unionAll($unseen->for($workspace->getKey(), EnrichmentKind::CompaniesProfile)), 'unseen');
            if (! $force) {
                $this->records += $records->count();

                return;
            }

            if (EnrichmentUsage::for($workspace->getKey())->remaining() === 0) {
                return;
            }

            // Record keys are ULIDs, so the newest record sorts first across both kinds.
            // A run cut short leaves the rest without a row, and the next daily run picks them up.
            $records->chunkByIdDesc(RequestEnrichments::MAX_ITEMS, fn (Collection $rows): bool => $this->request($enrich, $workspace, $rows));
        });

        $this->info($force
            ? "Requested lookups for {$this->records} record(s) and queued {$this->queued}. The rest wait for the allowance or cannot be looked up."
            : "{$this->records} record(s) have no lookup. Run with --force to request them.");
    }

    /** @param  Collection<int, stdClass>  $rows */
    private function request(EnrichAsOwner $enrich, Workspace $workspace, Collection $rows): bool
    {
        if (EnrichmentUsage::for($workspace->getKey())->remaining() === 0) {
            return false;
        }

        foreach ($rows->chunkWhile(static fn (stdClass $row, int $key, Collection $run): bool => $row->kind === $run->last()->kind) as $run) {
            $results = $enrich->execute($workspace, EnrichmentKind::from($run->first()->kind), array_values($run->map(static fn (stdClass $row): string => $row->id)->all()));
            $this->queued += count(array_filter($results, static fn (array $result): bool => $result['error'] === null));
        }

        $this->records += $rows->count();

        return true;
    }
}
