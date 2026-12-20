<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Enums\CreationSource;
use App\Models\User;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Models\Enrichment;

final readonly class HandleEnrichment
{
    public function __construct(private RequestEnrichments $request, private RunEnrichments $run) {}

    /**
     * @param  list<string>  $recordIds
     * @return list<array{record_id: string, row: Enrichment|null, error: string|null}>
     */
    public function execute(User $user, EnrichmentKind $kind, array $recordIds, CreationSource $source): array
    {
        $requested = $this->request->execute($user, $kind, $recordIds, $source);
        $ids = array_values(array_filter(array_map(
            static fn (array $item): ?string => $item['error'] === null ? $item['row']?->id : null,
            $requested,
        ), is_string(...)));
        $ran = $ids === [] ? [] : array_column($this->run->execute($user, $ids), null, 'id');

        return array_map(static function (array $item) use ($ran): array {
            $run = $item['row'] instanceof Enrichment ? $ran[$item['row']->id] ?? null : null;

            return $run === null ? $item : ['record_id' => $item['record_id'], 'row' => $run['row'], 'error' => $run['error']];
        }, $requested);
    }
}
