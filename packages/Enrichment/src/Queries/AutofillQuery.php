<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Queries;

use App\Models\CustomAttribute;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Kinds\AttributesAutofill;
use Relaticle\Enrichment\Models\Enrichment;

final readonly class AutofillQuery
{
    private const int CHUNK = 100;

    public function __construct(private AttributesAutofill $autofill) {}

    /** @return Collection<int, CustomAttribute> */
    public function attributes(string $workspaceId, string $entityType): Collection
    {
        return new Collection(resolve(WorkspaceCustomAttributes::class)->forEntity($workspaceId, $entityType)
            ->filter(AttributesAutofill::fills(...))
            ->values()
            ->all());
    }

    // A run fills empty values and replaces the ones autofill wrote, so a column run offers both.
    /** @return list<string> */
    public function fillableRecordIds(CustomAttribute $attribute): array
    {
        $model = Relation::getMorphedModel((string) $attribute->entity_type);
        if ($model === null || ! is_subclass_of($model, Model::class)) {
            return [];
        }

        $ids = $model::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $attribute->tenant_id)
            ->whereDoesntHave('customAttributeValues', static fn (Builder $value): Builder => $value
                ->where('custom_attribute_id', $attribute->getKey())
                ->where(static fn (Builder $blocked): Builder => $blocked
                    ->whereNotNull('cleared_at')
                    ->orWhere(static fn (Builder $filled): Builder => $filled
                        ->whereNotNull($attribute->getValueColumn())
                        ->where(static fn (Builder $source): Builder => $source->whereNull('source')->orWhere('source', '!=', WriteSource::Ai)))))
            ->orderBy('id')
            ->pluck('id')
            ->all();

        return array_values(array_filter($ids, is_string(...)));
    }

    // The records a run would replace: open to the member, not already running, and empty or last written by autofill.
    /**
     * @param  list<string>  $recordIds
     * @return array<string, Enrichment|null>
     */
    public function openRecords(User $user, CustomAttribute $attribute, array $recordIds): array
    {
        $model = Relation::getMorphedModel((string) $attribute->entity_type);
        if ($model === null || ! is_subclass_of($model, Model::class)) {
            return [];
        }

        $open = [];
        foreach (array_chunk($recordIds, self::CHUNK) as $chunk) {
            $records = $model::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $attribute->tenant_id)
                ->whereKey($chunk)
                ->with(['customAttributeValues' => static fn (Relation $values): Relation => $values->where('custom_attribute_id', $attribute->getKey()), 'customAttributeValues.customAttribute'])
                ->get();
            $rows = $this->rowsByRecord($attribute, array_values(array_map(strval(...), $records->modelKeys())));
            foreach ($records as $record) {
                $row = $rows->get($record->getKey());
                if ($user->can('update', $record) && $row?->status->inFlight() !== true && $this->autofill->open($row, $record, $attribute)) {
                    $open[(string) $record->getKey()] = $row;
                }
            }
        }

        return $open;
    }

    /**
     * @param  list<string>  $recordIds
     * @return Collection<string, Enrichment>
     */
    public function rowsByRecord(CustomAttribute $attribute, array $recordIds): Collection
    {
        return Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $attribute->tenant_id)
            ->where('kind', EnrichmentKind::AttributesAutofill)->where('custom_attribute_id', $attribute->getKey())
            ->where('record_type', $attribute->entity_type)->whereIn('record_id', $recordIds)->get()->keyBy('record_id');
    }

    /**
     * @param  list<string>  $recordIds
     * @return list<string>
     */
    public function pendingRecordIds(CustomAttribute $attribute, array $recordIds): array
    {
        $ids = $this->rowsByRecord($attribute, $recordIds)
            ->filter(static fn (Enrichment $row): bool => $row->status->inFlight())
            ->keys()
            ->all();

        return array_values(array_map(strval(...), $ids));
    }

    /** @return Collection<int, Enrichment> */
    public function rows(Model $record): Collection
    {
        return Enrichment::query()->forRecord($record)->where('kind', EnrichmentKind::AttributesAutofill)->get();
    }
}
