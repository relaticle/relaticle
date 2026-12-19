<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Models\User;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Relaticle\Enrichment\Data\LookupInputs;
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\EnrichmentUsage;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Jobs\LookUpEnrichment;
use Relaticle\Enrichment\Models\Enrichment;

final readonly class RunEnrichments
{
    public function __construct(private CreateEnrichedAttributes $attributes) {}

    /**
     * @param  list<string>  $ids
     * @return list<array{id: string, row: Enrichment|null, error: string|null}>
     */
    public function execute(User $user, array $ids, bool $again = false): array
    {
        $workspace = resolve(CurrentWorkspace::class)->get();
        $workspaceId = $workspace?->getKey();
        abort_unless(is_string($workspaceId) && EnrichmentAccess::offered($user, $workspaceId), 403);
        abort_if($ids === [] || count($ids) > RequestEnrichments::MAX_ITEMS, 422);

        $rows = Enrichment::query()->lookups()->whereKey($ids)->with('record.customAttributeValues.customAttribute')->get()->keyBy('id');
        $errors = [];
        foreach ($ids as $id) {
            $errors[$id] = $this->check($user, $rows->get($id));
        }

        $runnable = array_keys(array_filter($errors, is_null(...)));
        ['queued' => $queued, 'unreserved' => $unreserved] = $this->queue($user, $workspaceId, $runnable, $again);
        // The allowance is already reserved, so a failure here is reported and the lookups still go out.
        if ($queued !== []) {
            rescue(fn (): int => $this->attributes->execute($workspace));
        }

        foreach ($queued as $id) {
            dispatch(new LookUpEnrichment($id, $workspaceId))->afterCommit();
        }

        foreach ($unreserved as $id) {
            $errors[$id] = 'allowance';
        }

        $rows = Enrichment::query()->lookups()->whereKey($ids)->with('record')->get()->keyBy('id');

        return array_map(static fn (string $id): array => ['id' => $id, 'row' => $rows->get($id), 'error' => $errors[$id]], $ids);
    }

    private function check(User $user, ?Enrichment $row): ?string
    {
        $refusal = match (true) {
            ! $row instanceof Enrichment => 'not_found',
            $row->status === EnrichmentStatus::Restricted => 'restricted',
            ! $row->record instanceof Model => 'record_missing',
            $user->cannot('update', $row->record) => 'forbidden',
            default => null,
        };
        if ($refusal !== null) {
            return $refusal;
        }

        $inputs = $row->kind->handler()->inputs($user, $row->record);

        return match (true) {
            ! $inputs instanceof LookupInputs => 'not_eligible',
            ! $inputs->matches($row->inputs_fingerprint) => 'stale',
            default => null,
        };
    }

    /**
     * @param  list<string>  $ids
     * @return array{queued: list<string>, unreserved: list<string>}
     */
    private function queue(User $user, string $workspaceId, array $ids, bool $again): array
    {
        if ($ids === []) {
            return ['queued' => [], 'unreserved' => []];
        }

        $fresh = array_values(array_filter(EnrichmentStatus::cases(), static fn (EnrichmentStatus $status): bool => $status->runnable()));
        $taken = $again
            ? array_values(array_filter(EnrichmentStatus::cases(), static fn (EnrichmentStatus $status): bool => $status->runnableAgain()))
            : $fresh;

        // The lock keeps each row runnable until the commit, so two members get one job per row and a reserved match is always queued.
        return DB::transaction(function () use ($user, $workspaceId, $ids, $fresh, $taken): array {
            $open = Enrichment::query()->whereKey($ids)->whereIn('status', $taken)->orderBy('id')->lockForUpdate()->pluck('id')->all();
            $usage = EnrichmentUsage::for($workspaceId);
            $queued = array_values(array_filter(array_intersect($ids, $open), static fn (string $id): bool => $usage->reserve()));
            $unreserved = array_values(array_diff($open, $queued));

            // A row run again takes a new attempt, so its calls carry new keys. A matched row run again is a refresh, and counts its failures.
            Enrichment::query()->whereKey($queued)->whereNotIn('status', $fresh)->increment('attempt');
            Enrichment::query()->whereKey($queued)->update([
                'refresh_failures' => DB::raw("case when status = '".EnrichmentStatus::Applied->value."' then coalesce(refresh_failures, 0) end"),
            ]);
            Enrichment::query()->whereKey($queued)->update([
                'status' => EnrichmentStatus::Queued, 'requested_by' => $user->getKey(), 'error' => null, 'reserved_month' => $usage->month,
            ]);
            Enrichment::query()->whereKey($unreserved)->whereIn('status', $fresh)->update(['error' => 'allowance']);

            return ['queued' => $queued, 'unreserved' => $unreserved];
        });
    }
}
