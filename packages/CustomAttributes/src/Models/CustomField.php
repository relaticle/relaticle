<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Models;

use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Override;
use Relaticle\CustomAttributes\CustomFields;
use Relaticle\CustomAttributes\Data\CustomFieldSettingsData;
use Relaticle\CustomAttributes\Data\FieldTypeData;
use Relaticle\CustomAttributes\Data\Settings\CurrencyFieldSettingsData;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\CustomAttributes\Exceptions\RelationshipDefinitionDoesNotExistException;
use Relaticle\CustomAttributes\Facades\CustomFieldsType;
use Relaticle\CustomAttributes\Models\Concerns\Activable;
use Relaticle\CustomAttributes\Models\Concerns\HasFieldType;
use Relaticle\CustomAttributes\Models\Scopes\SortOrderScope;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;
use Relaticle\CustomAttributes\Observers\CustomFieldObserver;
use Relaticle\CustomAttributes\QueryBuilders\CustomFieldQueryBuilder;

/**
 * @property string $name
 * @property string $code
 * @property string $type
 * @property string $entity_type
 * @property CustomFieldSettingsData $settings
 * @property int $sort_order
 * @property bool $active
 * @property bool $system_defined
 * @property FieldTypeData $typeData
 * @property-read ?CustomFieldRelationship $fromEndDefinition
 * @property-read ?CustomFieldRelationship $toEndDefinition
 *
 * @method static CustomFieldQueryBuilder<CustomField> query()
 * @method static CustomFieldQueryBuilder<CustomField> where($column, $operator = null, $value = null, $boolean = 'and')
 * @method static CustomFieldQueryBuilder<CustomField> whereIn($column, $values, $boolean = 'and', $not = false)
 * @method static CustomFieldQueryBuilder<CustomField> active()
 * @method static CustomFieldQueryBuilder<CustomField> forEntity(string $model)
 * @method static CustomFieldQueryBuilder<CustomField> forMorphEntity(string $entity)
 * @method static CustomFieldQueryBuilder<CustomField> forType(string $type)
 * @method static CustomFieldQueryBuilder<CustomField> withDeactivated(bool $withDeactivated = true)
 * @method static CustomFieldQueryBuilder<CustomField> withRelationshipDefinition()
 */
#[ScopedBy([TenantScope::class, SortOrderScope::class])]
#[ObservedBy(CustomFieldObserver::class)]
#[\Illuminate\Database\Eloquent\Attributes\Guarded(['id'])]
class CustomField extends Model
{
    use Activable;
    use HasFieldType;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(array $attributes = [])
    {
        if ($this->table === null) {
            $this->setTable(config('custom-fields.database.table_names.custom_fields'));
        }

        parent::__construct($attributes);
    }

    /**
     * @return CustomFieldQueryBuilder<self>
     */
    #[Override]
    public function newEloquentBuilder($query): CustomFieldQueryBuilder
    {
        return new CustomFieldQueryBuilder($query);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => 'string',
            'active' => 'boolean',
            'system_defined' => 'boolean',
            'settings' => CustomFieldSettingsData::class.':default',
        ];
    }

    /**
     * @return HasMany<CustomFieldValue, self>
     */
    public function values(): HasMany
    {
        /** @var HasMany<CustomFieldValue, self> */
        return $this->hasMany(CustomFields::valueModel())->withoutGlobalScope(TenantScope::class);
    }

    /**
     * @return HasMany<CustomFieldOption, self>
     */
    public function options(): HasMany
    {
        /** @var HasMany<CustomFieldOption, self> */
        return $this->hasMany(CustomFields::optionModel())
            ->withoutGlobalScope(TenantScope::class)
            ->with('customField')
            ->orderBy('sort_order');
    }

    /**
     * @return EloquentCollection<int, CustomFieldOption>
     */
    public function optionsInCategory(OptionCategory ...$categories): EloquentCollection
    {
        if ($this->relationLoaded('options')) {
            return $this->options
                ->filter(fn (CustomFieldOption $option): bool => in_array($option->settings->category, $categories, true))
                ->values();
        }

        return $this->options()->whereCategory(...$categories)->get();
    }

    /**
     * The definition whose from end this field renders.
     *
     * @return HasOne<CustomFieldRelationship, $this>
     */
    public function fromEndDefinition(): HasOne
    {
        return $this->hasOne(CustomFields::relationshipModel(), 'from_field_id')->withoutGlobalScope(TenantScope::class);
    }

    /**
     * The definition whose to end this field renders.
     *
     * @return HasOne<CustomFieldRelationship, $this>
     */
    public function toEndDefinition(): HasOne
    {
        return $this->hasOne(CustomFields::relationshipModel(), 'to_field_id')->withoutGlobalScope(TenantScope::class);
    }

    /**
     * The definition this field is a presentation slot of, from either end.
     */
    public function relationshipDefinition(): ?CustomFieldRelationship
    {
        $key = $this->getKey();

        // An unsaved field owns no slot, and its null key would read as whereNull and match
        // every one-way definition. Returning before once() keeps nothing memoised for it.
        if ($key === null) {
            return null;
        }

        // Only a field type that points at records is ever a slot, and every save asks each
        // field in turn, so the rest never pay for a definition lookup.
        if (! $this->requiresRelationship()) {
            return null;
        }

        if ($this->relationLoaded('fromEndDefinition') && $this->relationLoaded('toEndDefinition')) {
            return $this->fromEndDefinition ?? $this->toEndDefinition;
        }

        return once(fn (): ?CustomFieldRelationship => CustomFields::newRelationshipModel()
            ->newQuery()
            ->withoutGlobalScope(TenantScope::class)
            ->where(fn (Builder $query): Builder => $query
                ->where('from_field_id', $key)
                ->orWhere('to_field_id', $key))
            ->first());
    }

    /**
     * The definition a record field writes one end of. A write has no sensible answer without
     * one, so it stops here; the surfaces that only render skip themselves instead.
     */
    public function relationshipDefinitionOrFail(): CustomFieldRelationship
    {
        return $this->relationshipDefinition()
            ?? throw RelationshipDefinitionDoesNotExistException::forField($this->code);
    }

    /**
     * A retired type has no definition, and it points at nothing.
     */
    public function requiresRelationship(): bool
    {
        return CustomFieldsType::getFieldType($this->type)?->requiresRelationship === true;
    }

    /**
     * Whether the field's type configures both ends of its relationship. The surfaces that
     * draw chips and confirm a move belong to that type; a one-way field keeps the plain ones
     * it has always had.
     */
    public function supportsPairing(): bool
    {
        return CustomFieldsType::getFieldType($this->type)?->supportsPairing === true;
    }

    /**
     * The entity this field points at: the far end of its relationship definition. A field
     * that is not a relationship slot points nowhere.
     */
    public function targetEntityType(): ?string
    {
        return $this->relationshipDefinition()?->farEnd($this)->entityType;
    }

    /**
     * Cardinality owns multiplicity for a record field: allow_multiple describes a value row,
     * and a relationship slot has none.
     */
    public function allowsMultipleRecords(): bool
    {
        $definition = $this->relationshipDefinition();

        if (! $definition instanceof CustomFieldRelationship) {
            return $this->settings->allow_multiple;
        }

        return ! $definition->cardinality->isSingleOn($definition->nearEnd($this)->side);
    }

    protected function typeData(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes): ?FieldTypeData => CustomFieldsType::getFieldType($attributes['type'])
        );
    }

    /**
     * Determine if the model instance is user defined.
     */
    public function isSystemDefined(): bool
    {
        return $this->system_defined === true;
    }

    /**
     * A relationship slot keeps no value row, so what stands in the way of deleting it is
     * an active edge on its definition.
     */
    public function hasValues(): bool
    {
        $definition = $this->relationshipDefinition();

        if (! $definition instanceof CustomFieldRelationship) {
            return $this->values()->exists();
        }

        return CustomFields::newLinkModel()
            ->newQuery()
            ->where('relationship_id', $definition->getKey())
            ->whereNull('active_until')
            ->exists();
    }

    /**
     * Deactivate the field if it's not system-defined.
     */
    public function deactivate(): bool
    {
        if ($this->isSystemDefined()) {
            return false;
        }

        // Call the trait's deactivate logic directly
        if ($this->fireModelEvent('deactivating') === false) {
            return false;
        }

        $this->{$this->getActiveColumn()} = false;

        $result = $this->save();

        $this->fireModelEvent('deactivated', false);

        return $result;
    }

    public function getValueColumn(): string
    {
        return CustomFields::newValueModel()::getValueColumn($this->type);
    }

    public function getFieldName(): string
    {
        return 'custom_fields.'.$this->code;
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->settings->additional, $key, $default);
    }

    public function getCurrencySettings(): CurrencyFieldSettingsData
    {
        $additional = $this->settings->additional ?? [];

        // Apply config default for currency_code
        $additional['currency_code'] ??= config('custom-fields.currency.default_code', 'USD');

        return CurrencyFieldSettingsData::fromAdditional($additional);
    }

    public function getDecimalPlaces(): int
    {
        return $this->getCurrencySettings()->decimalPlaces;
    }

    public function getCurrencyCode(): string
    {
        return $this->getCurrencySettings()->currencyCode;
    }

    public function getCurrencyDisplayType(): string
    {
        return $this->getCurrencySettings()->displayType;
    }
}
