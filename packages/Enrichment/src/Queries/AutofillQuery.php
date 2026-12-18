<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Queries;

use App\Models\CustomAttribute;
use App\Models\Scopes\WorkspaceScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Kinds\AttributesAutofill;
use Relaticle\Enrichment\Models\Enrichment;

final readonly class AutofillQuery
{
    /** @return Collection<int, CustomAttribute> */
    public function attributes(string $workspaceId, string $entityType): Collection
    {
        return CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $workspaceId)->where('entity_type', $entityType)
            ->active()->with('options')->orderBy('sort_order')->get()
            ->filter(AttributesAutofill::fills(...))
            ->values();
    }

    /** @return list<string> */
    public function emptyRecordIds(CustomAttribute $attribute): array
    {
        $model = Relation::getMorphedModel((string) $attribute->entity_type);
        if ($model === null || ! is_subclass_of($model, Model::class)) {
            return [];
        }

        $ids = $model::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $attribute->tenant_id)
            ->whereDoesntHave('customAttributeValues', static fn (Builder $value): Builder => $value
                ->where('custom_attribute_id', $attribute->getKey())->whereNotNull($attribute->getValueColumn()))
            ->orderBy('id')
            ->pluck('id')
            ->all();

        return array_values(array_filter($ids, is_string(...)));
    }

    /**
     * @param  list<string>  $recordIds
     * @return Collection<string, Enrichment>
     */
    public function rowsByRecord(CustomAttribute $attribute, array $recordIds): Collection
    {
        return Enrichment::query()->where('kind', EnrichmentKind::AttributesAutofill)->where('custom_attribute_id', $attribute->getKey())
            ->where('record_type', $attribute->entity_type)->whereIn('record_id', $recordIds)->get()->keyBy('record_id');
    }

    /** @return Collection<int, Enrichment> */
    public function rows(Model $record): Collection
    {
        return Enrichment::query()->forRecord($record)->where('kind', EnrichmentKind::AttributesAutofill)->get();
    }
}
