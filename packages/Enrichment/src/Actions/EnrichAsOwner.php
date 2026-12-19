<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Enums\CreationSource;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Models\Enrichment;

final readonly class EnrichAsOwner
{
    public function __construct(private HandleEnrichment $enrichment) {}

    /**
     * @param  list<string>  $recordIds
     * @return list<array{record_id: string, row: Enrichment|null, error: string|null}>
     */
    public function execute(Workspace $workspace, EnrichmentKind $kind, array $recordIds): array
    {
        // No member asks for an automatic lookup, so the owner does.
        $owner = $workspace->owner;
        if (! $owner instanceof User || $recordIds === [] || ! EnrichmentAccess::offered($owner, $workspace->getKey())) {
            return [];
        }

        return resolve(CurrentWorkspace::class)->within($workspace, fn (): array => array_merge(...array_map(
            fn (array $ids): array => $this->enrichment->execute($owner, $kind, $ids, CreationSource::SYSTEM),
            array_chunk($recordIds, RequestEnrichments::MAX_ITEMS),
        )));
    }
}
