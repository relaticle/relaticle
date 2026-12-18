<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Console\Commands;

use App\Models\Scopes\WorkspaceScope;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Relaticle\Enrichment\EnrichmentUsage;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Jobs\FillWithAi;
use Relaticle\Enrichment\Jobs\LookUpEnrichment;
use Relaticle\Enrichment\Models\Enrichment;

#[Description('Expire enrichments nobody ran, fail lookups whose job was lost, and dispatch the queued ones')]
#[Signature('enrichment:run')]
final class RunQueuedEnrichmentsCommand extends Command
{
    private const int PENDING_DAYS = 7;

    // The job is killed at 180 seconds, so a row still running after this has no job.
    private const int RUNNING_MINUTES = 10;

    public function handle(): void
    {
        $expired = $this->rows(EnrichmentStatus::Pending)
            ->where('updated_at', '<', now()->subDays(self::PENDING_DAYS))
            ->update(['status' => EnrichmentStatus::Expired]);

        $failed = 0;
        foreach ($this->lost()->lazyById() as $row) {
            $failed += (int) $this->end($row);
        }

        $dispatched = 0;
        foreach ($this->rows(EnrichmentStatus::Queued)->addSelect('kind')->lazyById() as $row) {
            dispatch($row->kind === EnrichmentKind::AttributesAutofill
                ? new FillWithAi($row->id, $row->workspace_id)
                : new LookUpEnrichment($row->id, $row->workspace_id));
            $dispatched++;
        }

        $this->info("Expired {$expired}, failed {$failed} and dispatched {$dispatched} enrichment(s).");
    }

    private function end(Enrichment $row): bool
    {
        return DB::transaction(function () use ($row): bool {
            // The attempt stays, so the next run sends the same key and a paid answer is replayed for free.
            $ended = $this->lost()->whereKey($row->id)->update(['status' => EnrichmentStatus::Failed, 'error' => 'failed']) === 1;
            if ($ended) {
                EnrichmentUsage::release($row->id);
            }

            return $ended;
        });
    }

    /** @return Builder<Enrichment> */
    private function lost(): Builder
    {
        return $this->rows(EnrichmentStatus::Running)->where('updated_at', '<', now()->subMinutes(self::RUNNING_MINUTES));
    }

    /** @return Builder<Enrichment> */
    private function rows(EnrichmentStatus $status): Builder
    {
        return Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)->select(['id', 'workspace_id'])->where('status', $status);
    }
}
