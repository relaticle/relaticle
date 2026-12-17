<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Enums\CreationSource;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Enrichment\Contracts\Kind;
use Relaticle\Enrichment\Data\LookupInputs;
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\EnrichmentGate;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\LinkedInUsage;
use Relaticle\Enrichment\Models\Enrichment;

final readonly class RequestEnrichments
{
    public const int MAX_ITEMS = 50;

    /**
     * @param  list<string>  $recordIds
     * @return list<array{record_id: string, row: Enrichment|null, error: string|null}>
     */
    public function execute(User $user, EnrichmentKind $kind, array $recordIds, CreationSource $source, ?string $attributeId = null): array
    {
        $workspaceId = resolve(CurrentWorkspace::class)->get()?->getKey();
        abort_unless(is_string($workspaceId) && EnrichmentAccess::offered($user, $workspaceId), 403);
        abort_if($recordIds === [] || count($recordIds) > self::MAX_ITEMS, 422);

        $model = $kind->model();
        $records = $model::query()->whereKey($recordIds)->get()->keyBy(fn (Model $record): string => $record->getKey());
        $rows = Enrichment::query()
            ->where('record_type', new $model()->getMorphClass())
            ->whereIn('record_id', $recordIds)
            ->where('kind', $kind)
            ->where('custom_attribute_id', $attributeId)
            ->get()
            ->keyBy('record_id');
        $handler = $kind->handler();
        $spent = new LinkedInUsage($workspaceId, EnrichmentGate::allowance($workspaceId))->exhausted();
        $results = [];
        foreach ($recordIds as $id) {
            $record = $records->get($id);
            $visible = $record instanceof Model && $user->can('view', $record) && $user->can('update', $record);
            $results[] = ['record_id' => $id] + ($visible
                ? $this->one($user, $handler, $record, $rows->get($id), $spent, [
                    'workspace_id' => $workspaceId, 'kind' => $kind, 'custom_attribute_id' => $attributeId, 'source' => $source,
                ])
                : ['row' => null, 'error' => 'not_found']);
        }

        return $results;
    }

    /**
     * @param  array{workspace_id: string, kind: EnrichmentKind, custom_attribute_id: string|null, source: CreationSource}  $defaults
     * @return array{row: Enrichment|null, error: string|null}
     */
    private function one(User $user, Kind $handler, Model $record, ?Enrichment $row, bool $spent, array $defaults): array
    {
        if ($row instanceof Enrichment && ($row->status->inFlight() || $row->status === EnrichmentStatus::Restricted)) {
            return ['row' => $row, 'error' => $row->status === EnrichmentStatus::Restricted ? 'restricted' : null];
        }

        $inputs = $handler->inputs($user, $record);
        $reviewing = $row?->status === EnrichmentStatus::Review;
        if ($reviewing && (! $inputs instanceof LookupInputs || $inputs->fingerprint() === $row->inputs_fingerprint)) {
            return ['row' => $row, 'error' => null];
        }

        if (! $inputs instanceof LookupInputs) {
            $closed = in_array($row?->status, [EnrichmentStatus::Applied, EnrichmentStatus::Dismissed], true);

            return ['row' => $row, 'error' => $closed ? null : 'not_eligible'];
        }

        if ($spent) {
            return ['row' => $row, 'error' => 'allowance'];
        }

        if (! $row instanceof Enrichment) {
            return ['row' => Enrichment::query()->createOrFirst([
                'record_type' => $record->getMorphClass(), 'record_id' => $record->getKey(),
                'kind' => $defaults['kind'], 'custom_attribute_id' => $defaults['custom_attribute_id'],
            ], [
                'workspace_id' => $defaults['workspace_id'], 'status' => EnrichmentStatus::Pending, 'source' => $defaults['source'],
                'requested_by' => $user->getKey(), 'inputs_fingerprint' => $inputs->fingerprint(),
            ]), 'error' => null];
        }

        if ($row->inputs_fingerprint !== $inputs->fingerprint()) {
            $reopens = in_array($row->status, [
                EnrichmentStatus::Review, EnrichmentStatus::NoMatch, EnrichmentStatus::Failed, EnrichmentStatus::Expired,
            ], true);
            $row->update([
                'inputs_fingerprint' => $inputs->fingerprint(),
                ...($reopens ? ['status' => EnrichmentStatus::Pending, 'error' => null, 'candidates' => null] : []),
            ]);
        } elseif (in_array($row->error, ['allowance', 'forbidden'], true)) {
            $row->update(['error' => null]);
        }

        return ['row' => $row, 'error' => null];
    }
}
