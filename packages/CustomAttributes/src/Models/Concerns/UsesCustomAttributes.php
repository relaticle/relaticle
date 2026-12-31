<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Models\Concerns;

use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\RecordLinkPayload;
use Relaticle\CustomAttributes\Enums\CustomAttributesFeature;
use Relaticle\CustomAttributes\Enums\LinkSide;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Exceptions\UniqueCustomAttributeValueTaken;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeLink;
use Relaticle\CustomAttributes\Models\CustomAttributeRelationship;
use Relaticle\CustomAttributes\Models\CustomAttributeValue;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;
use Relaticle\CustomAttributes\QueryBuilders\CustomAttributeQueryBuilder;
use Relaticle\CustomAttributes\Rules\UniqueCustomAttributeValue;
use Relaticle\CustomAttributes\Services\Relationships\LinkReader;
use Relaticle\CustomAttributes\Services\Relationships\LinkWriter;
use Relaticle\CustomAttributes\Services\Relationships\MissingRelationshipDefinitions;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\CustomAttributes\Services\ValueResolver\LookupPreloader;

/**
 * @see HasCustomAttributes
 */
trait UsesCustomAttributes
{
    public function __construct($attributes = [])
    {
        if (count($this->getFillable()) !== 0) {
            $this->mergeFillable(['custom_attributes']);
        }

        parent::__construct($attributes);

        $this->handleCustomAttributes();
    }

    public function isFillable($key): bool
    {
        if ($key === 'custom_attributes') {
            return true;
        }

        return parent::isFillable($key);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function fillableFromArray(array $attributes): array
    {
        $fillable = parent::fillableFromArray($attributes);

        if (array_key_exists('custom_attributes', $attributes) && ! array_key_exists('custom_attributes', $fillable)) {
            $fillable['custom_attributes'] = $attributes['custom_attributes'];
        }

        return $fillable;
    }

    /**
     * @var array<int, array<string, mixed>>
     */
    protected static array $tempCustomAttributes = [];

    /**
     * @var array<int, true>
     */
    protected static array $changedCustomAttributeValues = [];

    /**
     * @var array<int, true>
     */
    protected static array $customAttributesSavedWithRecordWrite = [];

    /**
     * @var array<int, true>
     */
    protected static array $lockedForCustomAttributes = [];

    protected static function bootUsesCustomAttributes(): void
    {
        static::saving(function (Model $model): void {
            $model->handleCustomAttributes();
        });

        static::saved(function (Model $model): void {
            $model->saveCustomAttributesFromTemp();
        });

        static::deleting(function (self $model): void {
            if (in_array(SoftDeletes::class, class_uses_recursive($model), true) && ! $model->isForceDeleting()) {
                return;
            }

            $model->customAttributeValues()->delete();
            $model->deleteCustomAttributeLinks();
        });

        // A trashed record gives up its unique values, so it may only come back while they are still free.
        static::registerModelEvent('restoring', function (Model $model): void {
            $taken = $model->takenUniqueCustomAttributeValues()->first();

            if ($taken !== null) {
                throw new UniqueCustomAttributeValueTaken($model, $taken['customAttribute'], $taken['value']);
            }
        });
    }

    /**
     * @return Collection<int, array{customAttribute: CustomAttribute, value: string}>
     */
    public function takenUniqueCustomAttributeValues(): Collection
    {
        $tenantKey = (string) config('custom-attributes.database.column_names.tenant_foreign_key');

        return $this->customAttributeValues()
            ->with('customAttribute')
            ->get()
            ->filter(fn (CustomAttributeValue $value): bool => $value->customAttribute?->active && $value->customAttribute->settings->unique_per_entity_type)
            ->flatMap(fn (CustomAttributeValue $value): Collection => TenantContextService::withTenant(
                $value->getAttribute($tenantKey),
                fn (): Collection => collect($value->getValue())
                    ->filter(fn (mixed $candidate): bool => is_scalar($candidate) && filled($candidate))
                    ->reject(fn (mixed $candidate): bool => validator(
                        ['value' => $candidate],
                        ['value' => [new UniqueCustomAttributeValue($value->customAttribute, $this->getKey())]],
                    )->passes())
                    ->map(fn (mixed $candidate): array => ['customAttribute' => $value->customAttribute, 'value' => (string) $candidate])
                    ->values(),
            ))
            ->values();
    }

    /**
     * A rejected link throws inside the saved hook, after the record row is written, so a
     * pending payload saves the record and its custom attributes in one transaction.
     *
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        if (! $this->hasPendingCustomAttributes()) {
            return parent::save($options);
        }

        try {
            return (bool) $this->getConnection()->transaction(fn (): bool => parent::save($options));
        } finally {
            $this->forgetCustomAttributeSave();
        }
    }

    /**
     * A payload reaches save() as an attribute or, through the constructor, already parked.
     */
    protected function hasPendingCustomAttributes(): bool
    {
        if (isset($this->custom_attributes) && is_array($this->custom_attributes)) {
            return true;
        }

        return isset(self::$tempCustomAttributes[spl_object_id($this)]);
    }

    /**
     * Handle the custom attributes before saving the model.
     */
    protected function handleCustomAttributes(): void
    {
        if (isset($this->custom_attributes) && is_array($this->custom_attributes)) {
            $objectId = spl_object_id($this);
            self::$tempCustomAttributes[$objectId] = $this->custom_attributes;
            unset($this->custom_attributes);

            if (! $this->exists || $this->isDirty()) {
                self::$customAttributesSavedWithRecordWrite[$objectId] = true;
            }
        }
    }

    public function flushPendingCustomAttributes(): void
    {
        $this->saveCustomAttributesFromTemp();
    }

    /**
     * Save custom attributes from temporary storage after the model is created/updated.
     */
    protected function saveCustomAttributesFromTemp(): void
    {
        $objectId = spl_object_id($this);

        if (! isset(self::$tempCustomAttributes[$objectId]) || ! method_exists($this, 'saveCustomAttributes')) {
            return;
        }

        try {
            $this->saveCustomAttributes(self::$tempCustomAttributes[$objectId]);
        } finally {
            $this->forgetCustomAttributeSave();
        }
    }

    // A failed save rolls its record back and frees the lock, and PHP reuses object ids, so nothing of it may stay.
    protected function forgetCustomAttributeSave(): void
    {
        $objectId = spl_object_id($this);

        unset(self::$tempCustomAttributes[$objectId], self::$customAttributesSavedWithRecordWrite[$objectId], self::$lockedForCustomAttributes[$objectId]);
    }

    public function lockForCustomAttributeWrite(): void
    {
        $objectId = spl_object_id($this);

        // A save that wrote the record's row, or locked it for an earlier value, holds it until its transaction ends.
        if (isset(self::$customAttributesSavedWithRecordWrite[$objectId]) || isset(self::$lockedForCustomAttributes[$objectId])) {
            return;
        }

        $this->newQueryWithoutScopes()->whereKey($this->getKey())->lockForUpdate()->first();

        if (isset(self::$tempCustomAttributes[$objectId])) {
            self::$lockedForCustomAttributes[$objectId] = true;
        }
    }

    /**
     * @return CustomAttributeQueryBuilder<CustomAttribute>
     */
    public function customAttributes(): CustomAttributeQueryBuilder
    {
        $query = CustomAttributes::newCustomAttributeModel()->query()->forEntity($this::class);
        $tenantId = TenantContextService::entityTenantId($this);

        return $tenantId === null ? $query : $query
            ->withoutGlobalScope(TenantScope::class)
            ->where(config('custom-attributes.database.column_names.tenant_foreign_key'), $tenantId);
    }

    /**
     * @return MorphMany<CustomAttributeValue, $this>
     */
    public function customAttributeValues(): MorphMany
    {
        return $this->morphMany(CustomAttributes::valueModel(), 'entity')->withoutGlobalScope(TenantScope::class);
    }

    /**
     * @return MorphMany<CustomAttributeLink, $this>
     */
    public function outgoingLinks(): MorphMany
    {
        return $this->outgoingLinkHistory()->whereNull('active_until');
    }

    /**
     * @return MorphMany<CustomAttributeLink, $this>
     */
    public function incomingLinks(): MorphMany
    {
        return $this->incomingLinkHistory()->whereNull('active_until');
    }

    /**
     * @return MorphMany<CustomAttributeLink, $this>
     */
    public function outgoingLinkHistory(): MorphMany
    {
        return $this->morphMany(CustomAttributes::linkModel(), 'from_entity')->withoutGlobalScope(TenantScope::class);
    }

    /**
     * @return MorphMany<CustomAttributeLink, $this>
     */
    public function incomingLinkHistory(): MorphMany
    {
        return $this->morphMany(CustomAttributes::linkModel(), 'to_entity')->withoutGlobalScope(TenantScope::class);
    }

    /**
     * A force-deleted record leaves no edge behind, closed ones included. The record is already
     * identified, so the delete ignores the bound tenant.
     */
    protected function deleteCustomAttributeLinks(): void
    {
        foreach (LinkSide::cases() as $side) {
            CustomAttributes::newLinkModel()
                ->newQuery()
                ->withoutGlobalScope(TenantScope::class)
                ->where($side->typeColumn(), $this->getMorphClass())
                ->where($side->idColumn(), $this->getKey())
                ->delete();
        }
    }

    protected function scopeWithCustomAttributeValues(Builder $query): Builder
    {
        return $query
            ->with(['outgoingLinks', 'incomingLinks', 'customAttributeValues.customAttribute.options'])
            ->afterQuery(function ($records): void {
                if ($records instanceof EloquentCollection) {
                    resolve(LookupPreloader::class)->preload($records);
                }
            });
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function scopeOrderByCustomAttribute(Builder $query, CustomAttribute $customAttribute, string $direction): Builder
    {
        $values = CustomAttributes::newValueModel()->getTable();
        $sortKey = $values.'.'.$customAttribute->getValueColumn();

        $value = $customAttribute->values()->getQuery()
            ->whereColumn($values.'.entity_id', $this->qualifyColumn($this->getKeyName()))
            ->where($values.'.entity_type', $this->getMorphClass())
            ->limit(1);

        if ($customAttribute->isChoiceField() && ! $customAttribute->isMultiChoiceField()) {
            $options = CustomAttributes::newOptionModel()->getTable();
            $value->join($options, $options.'.id', '=', $sortKey);
            $sortKey = $options.'.sort_order';
        }

        $descending = strtolower($direction) === 'desc';

        // Postgres sorts null first when descending, so records holding a value are ranked ahead.
        if ($descending) {
            $query->orderBy($value->clone()->selectRaw('1')->whereNotNull($sortKey));
        }

        return $query->orderBy($value->select($sortKey), $descending ? 'desc' : 'asc');
    }

    public function getCustomAttributeValue(CustomAttribute $customAttribute): mixed
    {
        if ($this->writesLinksFor($customAttribute)) {
            if (! $customAttribute->relationshipDefinition() instanceof CustomAttributeRelationship) {
                resolve(MissingRelationshipDefinitions::class)->report($customAttribute);

                return [];
            }

            return resolve(LinkReader::class)->orderedIdsFor($this, $customAttribute);
        }

        $key = $customAttribute->getKey();
        $fieldValue = $this->getRelationValue('customAttributeValues')
            ->first(static fn (CustomAttributeValue $value): bool => $value->custom_attribute_id === $key)
            ?->getValue();

        if ($fieldValue instanceof Collection) {
            $fieldValue = $fieldValue->toArray();
        }

        if (blank($fieldValue) || ! $customAttribute->settings?->encrypted) {
            return $fieldValue;
        }

        return Crypt::decryptString($fieldValue);
    }

    public function saveCustomAttributeValue(CustomAttribute $customAttribute, mixed $value, ?Model $tenant = null): void
    {
        if ($this->writesLinksFor($customAttribute)) {
            $this->writeCustomAttributeLinks($customAttribute, $value);

            return;
        }

        $customAttributeValue = $this->customAttributeValues()->firstOrNew($this->customAttributeValueKey($customAttribute, $tenant));

        $this->writeCustomAttributeValue($customAttributeValue, $customAttribute, $value);
    }

    /**
     * @return array<string, mixed>
     */
    protected function customAttributeValueKey(CustomAttribute $customAttribute, ?Model $tenant): array
    {
        $key = ['custom_attribute_id' => $customAttribute->getKey()];

        if (FeatureManager::isEnabled(CustomAttributesFeature::SYSTEM_MULTI_TENANCY)) {
            $key[config('custom-attributes.database.column_names.tenant_foreign_key')] = $this->resolveTenantId($tenant, $customAttribute);
        }

        return $key;
    }

    protected function writeCustomAttributeValue(CustomAttributeValue $customAttributeValue, CustomAttribute $customAttribute, mixed $value): void
    {
        if ($customAttribute->settings?->encrypted) {
            $customAttributeValue->mergeCasts([$customAttribute->getValueColumn() => 'encrypted']);
        }

        $customAttributeValue->setRelation('entity', $this);
        $customAttributeValue->setValue($value);
        $context = CustomAttributes::writeContext();
        $targeted = $context->attributeCode === null || $context->attributeCode === $customAttribute->code;
        $hasValue = filled($customAttributeValue->getAttribute($customAttribute->getValueColumn()));
        $restamp = $targeted && $context->confidence !== null;

        // A rated write restamps an unchanged value too, so its rating stays the latest one.
        if ($targeted && ($customAttributeValue->isDirty() || $restamp || (! $customAttributeValue->exists && $hasValue))) {
            $customAttributeValue->source = $context->source;
            $customAttributeValue->updated_at = now();
            $customAttributeValue->confidence = $context->confidence;
            $customAttributeValue->reasoning = $context->reasoning;
            $customAttributeValue->citations = $context->citations === [] ? null : $context->citations;
            $customAttributeValue->cleared_at = $this->clearedAtAfter($customAttributeValue, $customAttribute);
        } elseif (! $customAttributeValue->exists || $customAttributeValue->isDirty()) {
            $customAttributeValue->source ??= WriteSource::User;
            $customAttributeValue->updated_at = now();
            $customAttributeValue->cleared_at = $this->clearedAtAfter($customAttributeValue, $customAttribute);
        }

        $customAttributeValue->save();

        if ($customAttributeValue->wasChanged() || ($customAttributeValue->wasRecentlyCreated && filled($value))) {
            self::$changedCustomAttributeValues[spl_object_id($this)] = true;
        }
    }

    // A blank row written with a new record is no clear, so only emptying a held value stamps one. Enrichment and
    // autofill never write an empty value, so every clear, an approved chat proposal included, is a member's.
    protected function clearedAtAfter(CustomAttributeValue $customAttributeValue, CustomAttribute $customAttribute): ?CarbonImmutable
    {
        $column = $customAttribute->getValueColumn();

        return match (true) {
            filled($customAttributeValue->getAttribute($column)) => null,
            $customAttributeValue->exists && filled($customAttributeValue->getOriginal($column)) => now(),
            default => $customAttributeValue->cleared_at,
        };
    }

    protected function writeCustomAttributeLinks(CustomAttribute $customAttribute, mixed $value): void
    {
        $payload = RecordLinkPayload::fromValue($value);

        if (resolve(LinkWriter::class)->apply($this, $customAttribute, $payload->ids, confirmed: $payload->confirmed)) {
            self::$changedCustomAttributeValues[spl_object_id($this)] = true;
        }
    }

    /**
     * A field whose type points at records keeps its ids as links, never a value row.
     */
    protected function writesLinksFor(CustomAttribute $customAttribute): bool
    {
        return $customAttribute->requiresRelationship();
    }

    /**
     * Resolve the tenant ID from available sources
     */
    protected function resolveTenantId(?Model $tenant, CustomAttribute $customAttribute): mixed
    {
        // First priority: Explicitly provided tenant
        if ($tenant instanceof Model) {
            return $tenant->getKey();
        }

        // Second priority: Current Filament tenant
        $filamentTenant = Filament::getTenant();
        if ($filamentTenant !== null) {
            return $filamentTenant->getKey();
        }

        // Fallback: Use the tenant from the custom attribute
        $tenantColumn = config('custom-attributes.database.column_names.tenant_foreign_key');

        return $customAttribute->{$tenantColumn};
    }

    /**
     * @param  array<string, mixed>  $customAttributes
     */
    public function saveCustomAttributes(array $customAttributes, ?Model $tenant = null): void
    {
        $objectId = spl_object_id($this);
        unset(self::$changedCustomAttributeValues[$objectId]);

        $fields = $this->customAttributes()->with('options')->get();
        $existing = $this->customAttributeValues()->whereIn('custom_attribute_id', $fields->modelKeys())->get()->groupBy('custom_attribute_id');

        foreach ($fields as $customAttribute) {
            if ($this->writesLinksFor($customAttribute)) {
                // An absent key says nothing about a relationship's edges, so they stay as they are.
                if (array_key_exists($customAttribute->code, $customAttributes)) {
                    $this->writeCustomAttributeLinks($customAttribute, $customAttributes[$customAttribute->code]);
                }

                continue;
            }

            // A read-only input is disabled in forms, so its key is absent there rather than cleared.
            if ($customAttribute->settings->read_only && ! array_key_exists($customAttribute->code, $customAttributes)) {
                continue;
            }

            $key = $this->customAttributeValueKey($customAttribute, $tenant);
            $customAttributeValue = $existing->get($customAttribute->getKey(), collect())
                ->first(fn (CustomAttributeValue $row): bool => collect($key)->every(fn (mixed $expected, string $column): bool => $row->getAttribute($column) === $expected))
                ?? $this->customAttributeValues()->make($key);

            $customAttributeValue->setRelation('customAttribute', $customAttribute);
            $this->writeCustomAttributeValue($customAttributeValue, $customAttribute, $customAttributes[$customAttribute->code] ?? null);
        }

        if (! isset(self::$changedCustomAttributeValues[$objectId])) {
            return;
        }

        unset(self::$changedCustomAttributeValues[$objectId]);

        if (isset(self::$customAttributesSavedWithRecordWrite[$objectId])) {
            return;
        }

        $this->stampUpdatedAtForCustomAttributes();
    }

    protected function stampUpdatedAtForCustomAttributes(): void
    {
        $column = $this->getUpdatedAtColumn();

        if (! $this->exists || ! $this->usesTimestamps() || $column === null) {
            return;
        }

        $timestamp = $this->freshTimestamp();

        // A query, not touch(): touch() saves every dirty attribute, and inside the saved hook the record is still dirty.
        $this->setKeysForSaveQuery($this->newModelQuery())->toBase()->update([$column => $this->fromDateTime($timestamp)]);

        $this->setAttribute($column, $timestamp);
        $this->syncOriginalAttribute($column);
    }
}
