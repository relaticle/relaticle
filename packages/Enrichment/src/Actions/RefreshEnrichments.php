<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Enums\CreationSource;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\EnrichmentUsage;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Models\Enrichment;

final readonly class RefreshEnrichments
{
    public function __construct(private RequestEnrichments $request, private RunEnrichments $run) {}

    public function execute(Workspace $workspace): int
    {
        // No member asks for a refresh, so the owner does, as for every automatic lookup.
        $owner = $workspace->owner;
        if (! $owner instanceof User || ! EnrichmentAccess::offered($owner, $workspace->getKey())) {
            return 0;
        }

        return resolve(CurrentWorkspace::class)->within($workspace, function () use ($owner, $workspace): int {
            $left = $this->budget($workspace);
            if ($left < 1) {
                return 0;
            }

            $queued = 0;
            // Record keys are ULIDs, so the newest record is refreshed first whatever its kind.
            Enrichment::query()->refreshDue()->select(['id', 'record_id', 'kind'])
                ->chunkByIdDesc(RequestEnrichments::MAX_ITEMS, function (Collection $rows) use ($owner, &$left, &$queued): bool {
                    foreach ($rows->groupBy(static fn (Enrichment $row): string => $row->kind->value) as $kind => $run) {
                        if ($left < 1) {
                            return false;
                        }

                        $ran = $this->refresh($owner, EnrichmentKind::from($kind), array_values(array_map(strval(...), $run->pluck('record_id')->all())), $left);
                        [$queued, $left] = [$queued + $ran, $left - $ran];
                    }

                    return $left > 0;
                }, 'record_id');

            return $queued;
        });
    }

    // New records come first: a refresh spends at most an even daily share of what the month has left, and nothing while a lookup waits for the allowance.
    private function budget(Workspace $workspace): int
    {
        $waiting = Enrichment::query()->lookups()->where('error', 'allowance')
            ->whereIn('status', array_filter(EnrichmentStatus::cases(), static fn (EnrichmentStatus $status): bool => $status->runnable()))
            ->exists();
        $today = today('UTC');

        return $waiting ? 0 : intdiv(EnrichmentUsage::for($workspace->getKey())->remaining(), $today->daysInMonth - $today->day + 1);
    }

    /** @param list<string> $recordIds */
    private function refresh(User $owner, EnrichmentKind $kind, array $recordIds, int $limit): int
    {
        $records = $kind->model()::query()->whereKey($recordIds)->with('customAttributeValues.customAttribute')->get()->keyBy(fn (Model $record): string => $record->getKey());
        $ids = [];
        foreach ($this->request->execute($owner, $kind, $recordIds, CreationSource::SYSTEM) as $item) {
            $record = $records->get($item['record_id']);
            // A refresh makes one profile call, so it needs the link the record holds.
            if ($item['error'] === null && $item['row']?->status === EnrichmentStatus::Applied && $record instanceof Model
                && $kind->handler()->inputs($owner, $record)?->linkedin !== null) {
                $ids[] = $item['row']->id;
            }
        }

        $ids = array_slice($ids, 0, $limit);
        $ran = $ids === [] ? [] : $this->run->execute($owner, $ids, again: true);

        return count(array_filter($ran, static fn (array $result): bool => $result['error'] === null));
    }
}
