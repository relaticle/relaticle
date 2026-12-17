<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Models\User;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Relaticle\Enrichment\Data\LookupInputs;
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Jobs\LookUpEnrichment;
use Relaticle\Enrichment\Models\Enrichment;
use stdClass;

final readonly class RunEnrichments
{
    /**
     * @param  list<string>  $ids
     * @return list<array{id: string, row: Enrichment|null, error: string|null}>
     */
    public function execute(User $user, array $ids, bool $again = false): array
    {
        $workspaceId = resolve(CurrentWorkspace::class)->get()?->getKey();
        abort_unless(is_string($workspaceId) && EnrichmentAccess::offered($user, $workspaceId), 403);
        abort_if($ids === [] || count($ids) > RequestEnrichments::MAX_ITEMS || ($again && count($ids) !== 1), 422);

        $rows = Enrichment::query()->whereKey($ids)->with('record')->get()->keyBy('id');
        $errors = [];
        foreach ($ids as $id) {
            $errors[$id] = $this->refusal($user, $rows->get($id));
        }

        $runnable = array_keys(array_filter($errors, is_null(...)));
        foreach ($this->queue($user, $workspaceId, $runnable, $again) as $id) {
            dispatch(new LookUpEnrichment($id, $workspaceId))->afterCommit();
        }

        $rows = Enrichment::query()->whereKey($ids)->with('record')->get()->keyBy('id');

        return array_map(static fn (string $id): array => ['id' => $id, 'row' => $rows->get($id), 'error' => $errors[$id]], $ids);
    }

    private function refusal(User $user, ?Enrichment $row): ?string
    {
        return match (true) {
            ! $row instanceof Enrichment => 'not_found',
            $row->status === EnrichmentStatus::Restricted => 'restricted',
            ! $row->record instanceof Model => 'record_missing',
            $user->cannot('update', $row->record) => 'forbidden',
            ! $row->kind->handler()->inputs($user, $row->record) instanceof LookupInputs => 'not_eligible',
            default => null,
        };
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function queue(User $user, string $workspaceId, array $ids, bool $again): array
    {
        if ($ids === []) {
            return [];
        }

        $fresh = array_column(array_filter(EnrichmentStatus::cases(), static fn (EnrichmentStatus $status): bool => $status->runnable()), 'value');
        $asked = array_column(array_filter(
            EnrichmentStatus::cases(),
            static fn (EnrichmentStatus $status): bool => $again && $status->runnableAgain() && ! $status->runnable(),
        ), 'value');
        $marks = static fn (array $values): string => implode(', ', array_fill(0, count($values), '?'));
        // Two members pressing Run at once get one job per row: one statement both moves and names the rows.
        // A row a member asked to run again takes a new attempt, so its calls carry new keys.
        $moved = DB::select(
            "update enrichments set attempt = attempt + (case when status in ({$marks($fresh)}) then 0 else 1 end), ".
            'status = ?, requested_by = ?, error = null, updated_at = ? '.
            "where workspace_id = ? and id in ({$marks($ids)}) and status in ({$marks([...$fresh, ...$asked])}) returning id",
            [...$fresh, EnrichmentStatus::Queued->value, $user->getKey(), now(), $workspaceId, ...$ids, ...$fresh, ...$asked],
            useReadPdo: false,
        );

        return array_values(array_map(static fn (stdClass $row): string => (string) $row->id, $moved));
    }
}
