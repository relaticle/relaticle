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
use Relaticle\Enrichment\EnrichmentUsage;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Models\Enrichment;

final readonly class RequestEnrichments
{
    public const int MAX_ITEMS = 50;

    /**
     * @param  list<string>  $recordIds
     * @return list<array{record_id: string, row: Enrichment|null, error: string|null, inputs?: LookupInputs|null}>
     */
    public function execute(User $user, EnrichmentKind $kind, array $recordIds, CreationSource $source, ?string $attributeId = null): array
    {
        $workspaceId = resolve(CurrentWorkspace::class)->get()?->getKey();
        abort_unless(is_string($workspaceId) && EnrichmentAccess::offered($user, $workspaceId), 403);
        abort_if($recordIds === [] || count($recordIds) > self::MAX_ITEMS, 422);

        $model = $kind->model();
        $records = $model::query()->whereKey($recordIds)->with('customAttributeValues.customAttribute')->get()->keyBy(fn (Model $record): string => $record->getKey());
        $rows = Enrichment::query()
            ->where('record_type', new $model()->getMorphClass())
            ->whereIn('record_id', $recordIds)
            ->where('kind', $kind)
            ->where('custom_attribute_id', $attributeId)
            ->get()
            ->keyBy('record_id');
        $handler = $kind->handler();
        $spent = EnrichmentUsage::for($workspaceId)->remaining() === 0;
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
     * @return array{row: Enrichment|null, error: string|null, inputs?: LookupInputs|null}
     */
    private function one(User $user, Kind $handler, Model $record, ?Enrichment $row, bool $spent, array $defaults): array
    {
        if ($row instanceof Enrichment && ($row->status->inFlight() || $row->status === EnrichmentStatus::Restricted)) {
            return ['row' => $row, 'error' => $row->status === EnrichmentStatus::Restricted ? 'restricted' : null];
        }

        $inputs = $handler->inputs($user, $record);
        $reviewing = $row?->status === EnrichmentStatus::Review;
        if ($reviewing && (! $inputs instanceof LookupInputs || $inputs->matches($row->inputs_fingerprint))) {
            return ['row' => $row, 'error' => null, 'inputs' => $inputs];
        }

        if (! $inputs instanceof LookupInputs) {
            $closed = in_array($row?->status, [EnrichmentStatus::Applied, EnrichmentStatus::Dismissed], true);

            return ['row' => $row, 'error' => $closed ? null : 'not_eligible', 'inputs' => null];
        }

        if ($row instanceof Enrichment && ! $inputs->matches($row->inputs_fingerprint)) {
            $this->reopen($row, $inputs->fingerprint());
            if ($row->status->inFlight() || $row->status === EnrichmentStatus::Restricted) {
                return ['row' => $row, 'error' => $row->status === EnrichmentStatus::Restricted ? 'restricted' : null];
            }
        }

        if ($spent) {
            return ['row' => $row, 'error' => 'allowance', 'inputs' => $inputs];
        }

        if (! $row instanceof Enrichment) {
            return ['row' => Enrichment::query()->createOrFirst([
                'record_type' => $record->getMorphClass(), 'record_id' => $record->getKey(),
                'kind' => $defaults['kind'], 'custom_attribute_id' => $defaults['custom_attribute_id'],
            ], [
                'workspace_id' => $defaults['workspace_id'], 'status' => EnrichmentStatus::Pending, 'source' => $defaults['source'],
                'requested_by' => $user->getKey(), 'inputs_fingerprint' => $inputs->fingerprint(),
            ]), 'error' => null, 'inputs' => $inputs];
        }

        if (in_array($row->error, ['allowance', 'forbidden'], true)) {
            $row->update(['error' => null]);
        }

        return ['row' => $row, 'error' => null, 'inputs' => $inputs];
    }

    private function reopen(Enrichment $row, string $fingerprint): void
    {
        // Each write names the statuses it may change, so a row another member just queued keeps its job and its match.
        $reopened = Enrichment::query()->whereKey($row->getKey())
            ->whereIn('status', [EnrichmentStatus::Review, EnrichmentStatus::NoMatch, EnrichmentStatus::Failed, EnrichmentStatus::Expired])
            ->update(['inputs_fingerprint' => $fingerprint, 'status' => EnrichmentStatus::Pending, 'error' => null, 'candidates' => null]);
        if ($reopened === 0) {
            Enrichment::query()->whereKey($row->getKey())
                ->whereIn('status', [EnrichmentStatus::Pending, EnrichmentStatus::Applied, EnrichmentStatus::Dismissed])
                ->update(['inputs_fingerprint' => $fingerprint]);
        }

        $row->refresh();
    }
}
