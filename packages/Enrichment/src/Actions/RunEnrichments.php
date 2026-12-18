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
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Jobs\LookUpEnrichment;
use Relaticle\Enrichment\Models\Enrichment;

final readonly class RunEnrichments
{
    public function __construct(private AddDefaultEnrichedAttributes $defaults) {}

    /**
     * @param  list<string>  $ids
     * @return list<array{id: string, row: Enrichment|null, error: string|null, inputs?: LookupInputs|null}>
     */
    public function execute(User $user, array $ids, bool $again = false): array
    {
        $workspaceId = resolve(CurrentWorkspace::class)->get()?->getKey();
        abort_unless(is_string($workspaceId) && EnrichmentAccess::offered($user, $workspaceId), 403);
        abort_if($ids === [] || count($ids) > RequestEnrichments::MAX_ITEMS || ($again && count($ids) !== 1), 422);

        $rows = Enrichment::query()->lookups()->whereKey($ids)->with('record.customAttributeValues.customAttribute')->get()->keyBy('id');
        $checks = [];
        foreach ($ids as $id) {
            $checks[$id] = $this->check($user, $rows->get($id));
        }

        $errors = array_map(static fn (array $check): ?string => $check['error'], $checks);

        $runnable = array_keys(array_filter($errors, is_null(...)));
        ['queued' => $queued, 'unreserved' => $unreserved] = $this->queue($user, $workspaceId, $runnable, $again);
        $kinds = array_values(array_filter(
            EnrichmentKind::cases(),
            static fn (EnrichmentKind $kind): bool => $rows->only($queued)->contains(static fn (Enrichment $row): bool => $row->kind === $kind),
        ));
        // The allowance is already reserved, so a failure here is reported and the lookups still go out.
        rescue(function () use ($workspaceId, $kinds): void {
            $this->defaults->execute($workspaceId, $kinds);
        });
        foreach ($queued as $id) {
            dispatch(new LookUpEnrichment($id, $workspaceId))->afterCommit();
        }

        foreach ($unreserved as $id) {
            $errors[$id] = 'allowance';
        }

        $rows = Enrichment::query()->lookups()->whereKey($ids)->with('record')->get()->keyBy('id');

        $known = array_diff_key(array_filter($checks, static fn (array $check): bool => array_key_exists('inputs', $check)), array_flip($queued));

        return array_map(static fn (string $id): array => [
            'id' => $id, 'row' => $rows->get($id), 'error' => $errors[$id], ...(isset($known[$id]) ? ['inputs' => $known[$id]['inputs'] ?? null] : []),
        ], $ids);
    }

    /** @return array{error: string|null, inputs?: LookupInputs|null} */
    private function check(User $user, ?Enrichment $row): array
    {
        $refusal = match (true) {
            ! $row instanceof Enrichment => 'not_found',
            $row->status === EnrichmentStatus::Restricted => 'restricted',
            ! $row->record instanceof Model => 'record_missing',
            $user->cannot('update', $row->record) => 'forbidden',
            default => null,
        };
        if ($refusal !== null) {
            return ['error' => $refusal];
        }

        $inputs = $row->kind->handler()->inputs($user, $row->record);

        return ['inputs' => $inputs, 'error' => match (true) {
            ! $inputs instanceof LookupInputs => 'not_eligible',
            ! $inputs->matches($row->inputs_fingerprint) => 'stale',
            default => null,
        }];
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
            $open = Enrichment::query()->whereKey($ids)->whereIn('status', $taken)->lockForUpdate()->pluck('id')->all();
            $usage = EnrichmentUsage::for($workspaceId);
            $queued = array_values(array_filter(array_intersect($ids, $open), static fn (string $id): bool => $usage->reserve()));
            $unreserved = array_values(array_diff($open, $queued));

            // A row a member asked to run again takes a new attempt, so its calls carry new keys.
            Enrichment::query()->whereKey($queued)->whereNotIn('status', $fresh)->increment('attempt');
            Enrichment::query()->whereKey($queued)->update([
                'status' => EnrichmentStatus::Queued, 'requested_by' => $user->getKey(), 'error' => null, 'reserved_month' => $usage->month,
            ]);
            Enrichment::query()->whereKey($unreserved)->whereIn('status', $fresh)->update(['error' => 'allowance']);

            return ['queued' => $queued, 'unreserved' => $unreserved];
        });
    }
}
