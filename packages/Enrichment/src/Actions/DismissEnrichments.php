<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Models\User;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Models\Enrichment;
use Relaticle\Enrichment\Suppressions;

final readonly class DismissEnrichments
{
    public function __construct(private Suppressions $suppressions) {}

    /**
     * @param  list<string>  $ids
     * @return list<array{id: string, row: Enrichment|null, error: string|null}>
     */
    public function execute(User $user, array $ids): array
    {
        $workspaceId = resolve(CurrentWorkspace::class)->get()?->getKey();
        abort_unless(is_string($workspaceId) && EnrichmentAccess::offered($user, $workspaceId), 403);
        abort_if($ids === [] || count($ids) > RequestEnrichments::MAX_ITEMS, 422);

        return array_map(fn (string $id): array => ['id' => $id] + DB::transaction(fn (): array => $this->one($id)), $ids);
    }

    /** @return array{row: Enrichment|null, error: string|null} */
    private function one(string $id): array
    {
        $row = Enrichment::query()->lookups()->whereKey($id)->lockForUpdate()->first();
        if (! $row instanceof Enrichment) {
            return ['row' => null, 'error' => 'not_found'];
        }

        if ($row->status === EnrichmentStatus::Dismissed) {
            return ['row' => $row, 'error' => null];
        }

        if ($row->status->inFlight() || in_array($row->status, [EnrichmentStatus::Applied, EnrichmentStatus::Restricted], true)) {
            return ['row' => $row, 'error' => $row->status === EnrichmentStatus::Restricted ? 'restricted' : 'stale'];
        }

        $urls = array_values(array_filter(array_map(
            static fn (array $candidate): mixed => $candidate['values']['linkedin'] ?? null,
            $row->candidates ?? [],
        ), is_string(...)));
        $row->update([
            'status' => EnrichmentStatus::Dismissed,
            'dismissed' => array_values(array_unique([...($row->dismissed ?? []), ...array_map($this->suppressions->digest(...), $urls)])),
            'candidates' => null,
            'error' => null,
        ]);

        return ['row' => $row, 'error' => null];
    }
}
