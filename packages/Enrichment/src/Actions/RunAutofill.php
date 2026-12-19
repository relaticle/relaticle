<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Contracts\AiCredits;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentSource;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Jobs\FillWithAi;
use Relaticle\Enrichment\Kinds\AttributesAutofill;
use Relaticle\Enrichment\Models\Enrichment;
use Relaticle\Enrichment\Queries\AutofillQuery;

final readonly class RunAutofill
{
    public function __construct(private AttributesAutofill $autofill, private AiCredits $credits, private AutofillQuery $rows) {}

    /**
     * @param  list<string>  $recordIds
     * @return array{queued: int, open: int, error: string|null, records: list<string>}
     */
    public function execute(User $user, CustomAttribute $attribute, array $recordIds): array
    {
        $workspace = resolve(CurrentWorkspace::class)->get();
        abort_unless($workspace instanceof Workspace && $attribute->tenant_id === $workspace->getKey()
            && AttributesAutofill::allowed($workspace->getKey()) && AttributesAutofill::fills($attribute), 403);
        if (! AttributesAutofill::runnable($workspace, $attribute)) {
            return ['queued' => 0, 'open' => 0, 'error' => 'web', 'records' => []];
        }

        $open = $this->rows->openRecords($user, $attribute, $recordIds);
        if ($open === []) {
            return ['queued' => 0, 'open' => 0, 'error' => null, 'records' => []];
        }

        $affordable = $this->affordable($workspace, $attribute);
        if ($affordable === 0) {
            return ['queued' => 0, 'open' => count($open), 'error' => 'credits', 'records' => []];
        }

        $rows = $this->create($user, $attribute, $workspace->getKey(), array_slice($open, 0, $affordable, true));
        [$queued, $short] = $this->queue($user, $workspace, $attribute, array_map(strval(...), array_keys($rows)));
        foreach ($queued as $id => $attempt) {
            dispatch(new FillWithAi($id, $workspace->getKey(), $attempt))->afterCommit();
        }

        $queuedRecords = array_map(static fn (string $id): string => $rows[$id], array_map(strval(...), array_keys($queued)));

        return [
            'queued' => count($queued), 'open' => count($open), 'error' => $short || count($open) > $affordable ? 'credits' : null,
            'records' => $recordIds === [] ? $queuedRecords : array_values(array_intersect(array_unique($recordIds), $queuedRecords)),
        ];
    }

    private function affordable(Workspace $workspace, CustomAttribute $attribute): int
    {
        $quote = $this->autofill->quote($workspace, $attribute, 1);

        return $quote === 0 ? PHP_INT_MAX : intdiv($this->credits->remaining($workspace), $quote);
    }

    /**
     * @param  array<string, Enrichment|null>  $open
     * @return array<string, string>
     */
    private function create(User $user, CustomAttribute $attribute, string $workspaceId, array $open): array
    {
        $ids = [];
        foreach ($open as $recordId => $row) {
            $ids[($row ?? Enrichment::query()->createOrFirst([
                'record_type' => $attribute->entity_type, 'record_id' => (string) $recordId,
                'kind' => EnrichmentKind::AttributesAutofill, 'custom_attribute_id' => $attribute->getKey(),
            ], [
                'workspace_id' => $workspaceId, 'status' => EnrichmentStatus::Expired, 'source' => CurrentSource::get(), 'requested_by' => $user->getKey(),
            ]))->getKey()] = (string) $recordId;
        }

        return $ids;
    }

    /**
     * @param  list<string>  $ids
     * @return array{array<string, int>, bool}
     */
    private function queue(User $user, Workspace $workspace, CustomAttribute $attribute, array $ids): array
    {
        if ($ids === []) {
            return [[], false];
        }

        $taken = array_filter(EnrichmentStatus::cases(), static fn (EnrichmentStatus $status): bool => $status->runnableAgain());

        return DB::transaction(function () use ($user, $workspace, $attribute, $ids, $taken): array {
            $rows = Enrichment::query()->whereKey($ids)->whereIn('status', $taken)->orderBy('id')->lockForUpdate()->get();

            // Every run calls the model again, so it takes a new attempt and its charge a new key.
            // The price is held as each row queues, so parallel runs cannot spend the same credits twice.
            [$queued, $short] = [[], false];
            foreach ($rows as $row) {
                $row->attempt += 1;
                if (! $this->autofill->reserve($workspace, $user, $attribute, $row)) {
                    $short = true;

                    break;
                }

                $queued[(string) $row->getKey()] = $row->attempt;
            }

            Enrichment::query()->whereKey(array_keys($queued))->increment('attempt');
            Enrichment::query()->whereKey(array_keys($queued))->update(['status' => EnrichmentStatus::Queued, 'requested_by' => $user->getKey(), 'error' => null]);

            return [$queued, $short];
        });
    }
}
