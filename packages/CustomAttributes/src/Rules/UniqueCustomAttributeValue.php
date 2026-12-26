<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Relaticle\CustomAttributes\Contracts\FieldTypeDefinitionInterface;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Enums\CustomAttributesFeature;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldManager;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Services\TenantContextService;

final readonly class UniqueCustomAttributeValue implements ValidationRule
{
    public function __construct(
        private CustomAttribute $customAttribute,
        private string|int|null $ignoreEntityId = null,
        private bool $exceptHeldValues = false,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value)) {
            return;
        }

        $fieldType = resolve(FieldManager::class)->getFieldTypeInstance($this->customAttribute->type);

        $equivalentsByOriginal = collect(Arr::wrap($value))
            ->reject(fn (mixed $v): bool => blank($v) || ! is_scalar($v))
            ->mapWithKeys(fn (mixed $v): array => [(string) $v => $this->equivalents($fieldType, (string) $v)]);

        if ($this->exceptHeldValues && $this->ignoreEntityId !== null) {
            $held = $this->heldValues($fieldType);
            $equivalentsByOriginal = $equivalentsByOriginal->reject(fn (array $equivalents): bool => array_intersect($equivalents, $held) !== []);
        }

        if ($equivalentsByOriginal->isEmpty()) {
            return;
        }

        $takenValues = $this->findTakenValues($equivalentsByOriginal->flatten()->unique()->values()->all());

        if ($takenValues === []) {
            return;
        }

        $collision = $equivalentsByOriginal->search(
            fn (array $equivalents): bool => array_intersect($equivalents, $takenValues) !== []
        );

        if ($collision !== false) {
            $fail(__('custom-attributes::custom-attributes.validation.unique_value', [
                'value' => $collision,
            ]));
        }
    }

    /**
     * @return list<string>
     */
    private function equivalents(?FieldTypeDefinitionInterface $fieldType, string $value): array
    {
        $value = str_replace("\0", '', $value);

        return $fieldType instanceof BaseFieldType ? $fieldType->equivalentValues($value, $this->customAttribute) : [$value];
    }

    /**
     * Return the subset of normalized values that already exist on another entity.
     *
     * Executes a single query regardless of how many values are submitted,
     * avoiding the N+1 pattern of checking each value individually.
     *
     * @param  array<int, string>  $normalizedValues
     * @return array<int, string>
     */
    private function findTakenValues(array $normalizedValues): array
    {
        $valueColumn = $this->customAttribute->getValueColumn();
        $query = $this->baseQuery();

        if ($valueColumn === 'json_value') {
            $query->where(function (Builder $q) use ($normalizedValues): void {
                foreach ($normalizedValues as $value) {
                    $q->orWhereJsonContains('json_value', $value);
                }
            });

            $stored = $query->pluck('json_value')->flatten(1)->all();

            return array_values(array_intersect($normalizedValues, $stored));
        }

        return $query->whereIn($valueColumn, $normalizedValues)
            ->distinct()
            ->pluck($valueColumn)
            ->map(static fn (mixed $v): string => (string) $v)
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function heldValues(?FieldTypeDefinitionInterface $fieldType): array
    {
        $stored = $this->fieldValuesQuery()
            ->where('entity_id', $this->ignoreEntityId)
            ->first()?->getAttribute($this->customAttribute->getValueColumn());

        return collect($stored)
            ->filter(fn (mixed $value): bool => is_scalar($value) && filled($value))
            ->flatMap(fn (mixed $value): array => $this->equivalents($fieldType, (string) $value))
            ->unique()
            ->values()
            ->all();
    }

    private function fieldValuesQuery(): Builder
    {
        $entityType = $this->customAttribute->entity_type;
        $entityClass = Relation::getMorphedModel($entityType) ?? $entityType;

        $query = CustomAttributes::newValueModel()->newQuery()
            ->where('custom_attribute_id', $this->customAttribute->getKey())
            ->where('entity_type', (new $entityClass)->getMorphClass());

        if (FeatureManager::isEnabled(CustomAttributesFeature::SYSTEM_MULTI_TENANCY)) {
            $tenantFk = config('custom-attributes.database.column_names.tenant_foreign_key');
            $query->where($tenantFk, TenantContextService::getCurrentTenantId());
        }

        return $query;
    }

    private function baseQuery(): Builder
    {
        $entityType = $this->customAttribute->entity_type;
        $entityClass = Relation::getMorphedModel($entityType) ?? $entityType;

        $query = $this->fieldValuesQuery();

        if ($this->ignoreEntityId !== null) {
            $query->where('entity_id', '!=', $this->ignoreEntityId);
        }

        // Only the trashed rows are excluded: a host app's other entity scopes must never hide a taken value.
        if (in_array(SoftDeletes::class, class_uses_recursive($entityClass), true)) {
            $entity = new $entityClass;

            $query->whereNotIn('entity_id', $entity->newQueryWithoutScopes()
                ->select($entity->getKeyName())
                ->whereNotNull($entity->getQualifiedDeletedAtColumn()));
        }

        return $query;
    }
}
