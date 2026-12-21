<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Console\Commands;

use App\Models\Scopes\WorkspaceScope;
use App\Models\Workspace;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Relaticle\Enrichment\Actions\EnrichAsOwner;
use Relaticle\Enrichment\Actions\RequestEnrichments;
use Relaticle\Enrichment\DailyBudget;
use Relaticle\Enrichment\EnrichmentUsage;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Jobs\FillWithAi;
use Relaticle\Enrichment\Jobs\LookUpEnrichment;
use Relaticle\Enrichment\Kinds\AttributesAutofill;
use Relaticle\Enrichment\Models\Enrichment;

#[Description('Fail lookups whose job was lost, dispatch the queued ones and run the ones that waited for the allowance')]
#[Signature('enrichment:run')]
final class RunQueuedEnrichmentsCommand extends Command
{
    // The job is killed at 180 seconds, so a row still running after this has no job.
    private const int RUNNING_MINUTES = 10;

    public function handle(EnrichAsOwner $enrich, AttributesAutofill $autofill): void
    {
        $failed = 0;
        foreach ($this->lost()->addSelect(['kind', 'attempt', 'refresh_failures'])->lazyById() as $row) {
            $failed += (int) $this->end($row, $autofill);
        }

        $dispatched = 0;
        $budgetExhausted = new DailyBudget()->exhausted((int) config('enrichment.treg.daily_micro'));
        $queued = $this->rows(EnrichmentStatus::Queued)
            ->addSelect(['kind', 'attempt'])
            ->when($budgetExhausted, static fn (Builder $query): Builder => $query->where(static fn (Builder $inner): Builder => $inner->whereNull('error')->orWhere('error', '!=', 'budget')));

        foreach ($queued->lazyById() as $row) {
            dispatch($row->kind === EnrichmentKind::AttributesAutofill
                ? new FillWithAi($row->id, $row->workspace_id, $row->attempt)
                : new LookUpEnrichment($row->id, $row->workspace_id));
            $dispatched++;
        }

        // After the queued rows, so a row this queues is dispatched once.
        $resumed = 0;
        Workspace::query()
            ->whereIn('id', $this->waiting()->select('workspace_id'))
            ->has('owner')
            ->eachById(function (Workspace $workspace) use ($enrich, &$resumed): void {
                $resumed += $this->resume($enrich, $workspace);
            });

        $this->info("Failed {$failed}, dispatched {$dispatched} and resumed {$resumed} enrichment(s).");
    }

    private function resume(EnrichAsOwner $enrich, Workspace $workspace): int
    {
        $resumed = 0;
        // Record keys are ULIDs, so the newest record runs first whatever its kind or when its row was made.
        $this->waiting()->where('workspace_id', $workspace->getKey())->select(['id', 'record_id', 'kind'])
            ->chunkByIdDesc(RequestEnrichments::MAX_ITEMS, function (Collection $rows) use ($enrich, $workspace, &$resumed): bool {
                if (EnrichmentUsage::for($workspace->getKey())->remaining() === 0) {
                    return false;
                }

                foreach ($rows->chunkWhile(static fn (Enrichment $row, int $key, Collection $run): bool => $row->kind === $run->last()->kind) as $run) {
                    $ids = $run->pluck('id', 'record_id');
                    foreach ($enrich->execute($workspace, $run->first()->kind, array_values(array_map(strval(...), $ids->keys()->all()))) as $result) {
                        $resumed += (int) ($result['error'] === null);
                        $this->stopWaiting($ids->get($result['record_id']), $result['error']);
                    }
                }

                return true;
            }, 'record_id');

        return $resumed;
    }

    private function stopWaiting(?string $id, ?string $error): void
    {
        // A row that can no longer run stops waiting, so it never holds back the rows behind it.
        if ($id !== null && ! in_array($error, [null, 'allowance'], true)) {
            Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)->whereKey($id)->where('error', 'allowance')->update(['error' => $error]);
        }
    }

    /** @return Builder<Enrichment> */
    private function waiting(): Builder
    {
        $runnable = array_filter(EnrichmentStatus::cases(), static fn (EnrichmentStatus $status): bool => $status->runnable());

        return Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)->lookups()->where('error', 'allowance')->whereIn('status', $runnable);
    }

    private function end(Enrichment $row, AttributesAutofill $autofill): bool
    {
        return DB::transaction(function () use ($row, $autofill): bool {
            // The attempt stays, so the next run sends the same key and a paid answer is replayed for free.
            $ended = $this->lost()->whereKey($row->id)->update($row->settling(['status' => EnrichmentStatus::Failed, 'error' => 'failed'])) === 1;
            if ($ended) {
                EnrichmentUsage::release($row->id);
            }

            if ($ended && $row->kind === EnrichmentKind::AttributesAutofill) {
                $autofill->release($row);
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
