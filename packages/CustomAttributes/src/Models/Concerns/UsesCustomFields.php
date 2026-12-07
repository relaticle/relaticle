<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Models\Concerns;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Relaticle\CustomAttributes\CustomFields;
use Relaticle\CustomAttributes\Data\RecordLinkPayload;
use Relaticle\CustomAttributes\Enums\CustomFieldsFeature;
use Relaticle\CustomAttributes\Enums\LinkSide;
use Relaticle\CustomAttributes\Exceptions\UniqueCustomFieldValueTaken;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomFields;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\Models\CustomFieldLink;
use Relaticle\CustomAttributes\Models\CustomFieldValue;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;
use Relaticle\CustomAttributes\QueryBuilders\CustomFieldQueryBuilder;
use Relaticle\CustomAttributes\Rules\UniqueCustomFieldValue;
use Relaticle\CustomAttributes\Services\Relationships\LinkReader;
use Relaticle\CustomAttributes\Services\Relationships\LinkWriter;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\CustomAttributes\Services\ValueResolver\LookupPreloader;

/**
 * @see HasCustomFields
 */
trait UsesCustomFields
{
    public function __construct($attributes = [])
    {
        if (count($this->getFillable()) !== 0) {
            $this->mergeFillable(['custom_fields']);
        }

        parent::__construct($attributes);

        $this->handleCustomFields();
    }

    public function isFillable($key): bool
    {
        if ($key === 'custom_fields') {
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

        if (array_key_exists('custom_fields', $attributes) && ! array_key_exists('custom_fields', $fillable)) {
            $fillable['custom_fields'] = $attributes['custom_fields'];
        }

        return $fillable;
    }

    /**
     * @var array<int, array<string, mixed>>
     */
    protected static array $tempCustomFields = [];

    /**
     * @var array<int, true>
     */
    protected static array $changedCustomFieldValues = [];

    /**
     * @var array<int, true>
     */
    protected static array $customFieldsSavedWithRecordWrite = [];

    protected static function bootUsesCustomFields(): void
    {
        static::saving(function (Model $model): void {
            $model->handleCustomFields();
        });

        static::saved(function (Model $model): void {
            $model->saveCustomFieldsFromTemp();
        });

        static::deleting(function (self $model): void {
            if (in_array(SoftDeletes::class, class_uses_recursive($model), true) && ! $model->isForceDeleting()) {
                return;
            }

            $model->customFieldValues()->delete();
            $model->deleteCustomFieldLinks();
        });

        // A trashed record gives up its unique values, so it may only come back while they are still free.
        static::registerModelEvent('restoring', function (Model $model): void {
            $taken = $model->takenUniqueCustomFieldValues()->first();

            if ($taken !== null) {
                throw new UniqueCustomFieldValueTaken($model, $taken['customField'], $taken['value']);
            }
        });
    }

    /**
     * @return Collection<int, array{customField: CustomField, value: string}>
     */
    public function takenUniqueCustomFieldValues(): Collection
    {
        $tenantKey = (string) config('custom-fields.database.column_names.tenant_foreign_key');

        return $this->customFieldValues()
            ->with('customField')
            ->get()
            ->filter(fn (CustomFieldValue $value): bool => $value->customField?->active && $value->customField->settings->unique_per_entity_type)
            ->flatMap(fn (CustomFieldValue $value): Collection => TenantContextService::withTenant(
                $value->getAttribute($tenantKey),
                fn (): Collection => collect($value->getValue())
                    ->filter(fn (mixed $candidate): bool => is_scalar($candidate) && filled($candidate))
                    ->reject(fn (mixed $candidate): bool => validator(
                        ['value' => $candidate],
                        ['value' => [new UniqueCustomFieldValue($value->customField, $this->getKey())]],
                    )->passes())
                    ->map(fn (mixed $candidate): array => ['customField' => $value->customField, 'value' => (string) $candidate])
                    ->values(),
            ))
            ->values();
    }

    /**
     * A rejected link throws inside the saved hook, after the record row is written, so a
     * pending payload saves the record and its custom fields in one transaction.
     *
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        if (! $this->hasPendingCustomFields()) {
            return parent::save($options);
        }

        return (bool) $this->getConnection()->transaction(fn (): bool => parent::save($options));
    }

    /**
     * A payload reaches save() as an attribute or, through the constructor, already parked.
     */
    protected function hasPendingCustomFields(): bool
    {
        if (isset($this->custom_fields) && is_array($this->custom_fields)) {
            return true;
        }

        return isset(self::$tempCustomFields[spl_object_id($this)]);
    }

    /**
     * Handle the custom fields before saving the model.
     */
    protected function handleCustomFields(): void
    {
        if (isset($this->custom_fields) && is_array($this->custom_fields)) {
            $objectId = spl_object_id($this);
            self::$tempCustomFields[$objectId] = $this->custom_fields;
            unset($this->custom_fields);

            if (! $this->exists || $this->isDirty()) {
                self::$customFieldsSavedWithRecordWrite[$objectId] = true;
            }
        }
    }

    /**
     * Save custom fields from temporary storage after the model is created/updated.
     */
    protected function saveCustomFieldsFromTemp(): void
    {
        $objectId = spl_object_id($this);

        if (! isset(self::$tempCustomFields[$objectId]) || ! method_exists($this, 'saveCustomFields')) {
            return;
        }

        // A rejected payload rolls its record back, and PHP reuses object ids, so the entry goes either way.
        try {
            $this->saveCustomFields(self::$tempCustomFields[$objectId]);
        } finally {
            unset(self::$tempCustomFields[$objectId], self::$customFieldsSavedWithRecordWrite[$objectId]);
        }
    }

    /**
     * @return CustomFieldQueryBuilder<CustomField>
     */
    public function customFields(): CustomFieldQueryBuilder
    {
        $query = CustomFields::newCustomFieldModel()->query()->forEntity($this::class);
        $tenantId = TenantContextService::entityTenantId($this);

        return $tenantId === null ? $query : $query
            ->withoutGlobalScope(TenantScope::class)
            ->where(config('custom-fields.database.column_names.tenant_foreign_key'), $tenantId);
    }

    /**
     * @return MorphMany<CustomFieldValue, $this>
     */
    public function customFieldValues(): MorphMany
    {
        return $this->morphMany(CustomFields::valueModel(), 'entity')->withoutGlobalScope(TenantScope::class);
    }

    /**
     * @return MorphMany<CustomFieldLink, $this>
     */
    public function outgoingLinks(): MorphMany
    {
        return $this->outgoingLinkHistory()->whereNull('active_until');
    }

    /**
     * @return MorphMany<CustomFieldLink, $this>
     */
    public function incomingLinks(): MorphMany
    {
        return $this->incomingLinkHistory()->whereNull('active_until');
    }

    /**
     * @return MorphMany<CustomFieldLink, $this>
     */
    public function outgoingLinkHistory(): MorphMany
    {
        return $this->morphMany(CustomFields::linkModel(), 'from_entity')->withoutGlobalScope(TenantScope::class);
    }

    /**
     * @return MorphMany<CustomFieldLink, $this>
     */
    public function incomingLinkHistory(): MorphMany
    {
        return $this->morphMany(CustomFields::linkModel(), 'to_entity')->withoutGlobalScope(TenantScope::class);
    }

    /**
     * A force-deleted record leaves no edge behind, closed ones included. The record is already
     * identified, so the delete ignores the bound tenant.
     */
    protected function deleteCustomFieldLinks(): void
    {
        foreach (LinkSide::cases() as $side) {
            CustomFields::newLinkModel()
                ->newQuery()
                ->withoutGlobalScope(TenantScope::class)
                ->where($side->typeColumn(), $this->getMorphClass())
                ->where($side->idColumn(), $this->getKey())
                ->delete();
        }
    }

    protected function scopeWithCustomFieldValues(Builder $query): Builder
    {
        return $query
            ->with(['outgoingLinks', 'incomingLinks', 'customFieldValues.customField.options'])
            ->afterQuery(function ($records): void {
                if ($records instanceof EloquentCollection) {
                    resolve(LookupPreloader::class)->preload($records);
                }
            });
    }

    public function getCustomFieldValue(CustomField $customField): mixed
    {
        if ($this->writesLinksFor($customField)) {
            return resolve(LinkReader::class)->orderedIdsFor($this, $customField);
        }

        $fieldValue = $this->customFieldValues
            ->firstWhere('custom_field_id', $customField->getKey())
            ?->getValue();

        if ($fieldValue instanceof Collection) {
            $fieldValue = $fieldValue->toArray();
        }

        if (blank($fieldValue) || ! $customField->settings?->encrypted) {
            return $fieldValue;
        }

        return Crypt::decryptString($fieldValue);
    }

    public function saveCustomFieldValue(CustomField $customField, mixed $value, ?Model $tenant = null): void
    {
        if ($this->writesLinksFor($customField)) {
            $this->writeCustomFieldLinks($customField, $value);

            return;
        }

        $customFieldValue = $this->customFieldValues()->firstOrNew($this->customFieldValueKey($customField, $tenant));

        $this->writeCustomFieldValue($customFieldValue, $customField, $value);
    }

    /**
     * @return array<string, mixed>
     */
    protected function customFieldValueKey(CustomField $customField, ?Model $tenant): array
    {
        $key = ['custom_field_id' => $customField->getKey()];

        if (FeatureManager::isEnabled(CustomFieldsFeature::SYSTEM_MULTI_TENANCY)) {
            $key[config('custom-fields.database.column_names.tenant_foreign_key')] = $this->resolveTenantId($tenant, $customField);
        }

        return $key;
    }

    protected function writeCustomFieldValue(CustomFieldValue $customFieldValue, CustomField $customField, mixed $value): void
    {
        if ($customField->settings?->encrypted) {
            $customFieldValue->mergeCasts([$customField->getValueColumn() => 'encrypted']);
        }

        $customFieldValue->setValue($value);
        $customFieldValue->source = CustomFields::writeContext()->source;
        $customFieldValue->updated_at = now();
        $customFieldValue->save();

        // Provenance columns change on every write, so they never count as the value changing.
        $changed = array_diff_key($customFieldValue->getChanges(), array_flip([$customFieldValue->getUpdatedAtColumn(), 'source']));

        if ($changed !== [] || ($customFieldValue->wasRecentlyCreated && filled($value))) {
            self::$changedCustomFieldValues[spl_object_id($this)] = true;
        }
    }

    protected function writeCustomFieldLinks(CustomField $customField, mixed $value): void
    {
        $payload = RecordLinkPayload::fromValue($value);

        if (resolve(LinkWriter::class)->apply($this, $customField, $payload->ids, confirmed: $payload->confirmed)) {
            self::$changedCustomFieldValues[spl_object_id($this)] = true;
        }
    }

    /**
     * A field whose type points at records keeps its ids as links, never a value row.
     */
    protected function writesLinksFor(CustomField $customField): bool
    {
        return $customField->requiresRelationship();
    }

    /**
     * Resolve the tenant ID from available sources
     */
    protected function resolveTenantId(?Model $tenant, CustomField $customField): mixed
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

        // Fallback: Use the tenant from the custom field
        $tenantColumn = config('custom-fields.database.column_names.tenant_foreign_key');

        return $customField->{$tenantColumn};
    }

    /**
     * @param  array<string, mixed>  $customFields
     */
    public function saveCustomFields(array $customFields, ?Model $tenant = null): void
    {
        $objectId = spl_object_id($this);
        unset(self::$changedCustomFieldValues[$objectId]);

        $fields = $this->customFields()->with('options')->get();
        $existing = $this->customFieldValues()->whereIn('custom_field_id', $fields->modelKeys())->get()->groupBy('custom_field_id');

        foreach ($fields as $customField) {
            if ($this->writesLinksFor($customField)) {
                // An absent key says nothing about a relationship's edges, so they stay as they are.
                if (array_key_exists($customField->code, $customFields)) {
                    $this->writeCustomFieldLinks($customField, $customFields[$customField->code]);
                }

                continue;
            }

            $key = $this->customFieldValueKey($customField, $tenant);
            $customFieldValue = $existing->get($customField->getKey(), collect())
                ->first(fn (CustomFieldValue $row): bool => collect($key)->every(fn (mixed $expected, string $column): bool => $row->getAttribute($column) === $expected))
                ?? $this->customFieldValues()->make($key);

            $customFieldValue->setRelation('customField', $customField);
            $this->writeCustomFieldValue($customFieldValue, $customField, $customFields[$customField->code] ?? null);
        }

        if (! isset(self::$changedCustomFieldValues[$objectId])) {
            return;
        }

        unset(self::$changedCustomFieldValues[$objectId]);

        if (isset(self::$customFieldsSavedWithRecordWrite[$objectId])) {
            return;
        }

        $this->stampUpdatedAtForCustomFields();
    }

    protected function stampUpdatedAtForCustomFields(): void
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
