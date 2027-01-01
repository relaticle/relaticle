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
use NumberFormatter;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Data\FieldTypeData;
use Relaticle\CustomAttributes\Data\Settings\CurrencyFieldSettingsData;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\CustomAttributes\Exceptions\RelationshipDefinitionDoesNotExistException;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Models\Concerns\Activable;
use Relaticle\CustomAttributes\Models\Concerns\HasFieldType;
use Relaticle\CustomAttributes\Models\Concerns\KeepsCachedCasts;
use Relaticle\CustomAttributes\Models\Scopes\SortOrderScope;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;
use Relaticle\CustomAttributes\Observers\CustomAttributeObserver;
use Relaticle\CustomAttributes\QueryBuilders\CustomAttributeQueryBuilder;

/**
 * @property string $name
 * @property string $code
 * @property string $type
 * @property string $entity_type
 * @property CustomAttributeSettingsData $settings
 * @property int $sort_order
 * @property bool $active
 * @property bool $system_defined
 * @property FieldTypeData $typeData
 * @property-read ?CustomAttributeRelationship $fromEndDefinition
 * @property-read ?CustomAttributeRelationship $toEndDefinition
 *
 * @method static CustomAttributeQueryBuilder<CustomAttribute> query()
 * @method static CustomAttributeQueryBuilder<CustomAttribute> where($column, $operator = null, $value = null, $boolean = 'and')
 * @method static CustomAttributeQueryBuilder<CustomAttribute> whereIn($column, $values, $boolean = 'and', $not = false)
 * @method static CustomAttributeQueryBuilder<CustomAttribute> active()
 * @method static CustomAttributeQueryBuilder<CustomAttribute> forEntity(string $model)
 * @method static CustomAttributeQueryBuilder<CustomAttribute> forMorphEntity(string $entity)
 * @method static CustomAttributeQueryBuilder<CustomAttribute> forType(string $type)
 * @method static CustomAttributeQueryBuilder<CustomAttribute> withDeactivated(bool $withDeactivated = true)
 * @method static CustomAttributeQueryBuilder<CustomAttribute> withRelationshipDefinition()
 */
#[ScopedBy([TenantScope::class, SortOrderScope::class])]
#[ObservedBy(CustomAttributeObserver::class)]
#[\Illuminate\Database\Eloquent\Attributes\Guarded(['id'])]
#[\Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder(CustomAttributeQueryBuilder::class)]
class CustomAttribute extends Model
{
    use Activable;
    use HasFieldType;
    use KeepsCachedCasts;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(array $attributes = [])
    {
        if ($this->table === null) {
            $this->setTable(config('custom-attributes.database.table_names.custom_attributes'));
        }

        parent::__construct($attributes);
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
            'settings' => CustomAttributeSettingsData::class.':default',
        ];
    }

    /**
     * @return HasMany<CustomAttributeValue, self>
     */
    public function values(): HasMany
    {
        /** @var HasMany<CustomAttributeValue, self> */
        return $this->hasMany(CustomAttributes::valueModel())->withoutGlobalScope(TenantScope::class);
    }

    /**
     * @return HasMany<CustomAttributeOption, self>
     */
    public function options(): HasMany
    {
        /** @var HasMany<CustomAttributeOption, self> */
        return $this->hasMany(CustomAttributes::optionModel())
            ->withoutGlobalScope(TenantScope::class)
            ->chaperone('customAttribute')
            ->orderBy('sort_order');
    }

    /**
     * @return EloquentCollection<int, CustomAttributeOption>
     */
    public function optionsInCategory(OptionCategory ...$categories): EloquentCollection
    {
        if ($this->relationLoaded('options')) {
            return $this->options
                ->filter(fn (CustomAttributeOption $option): bool => in_array($option->settings->category, $categories, true))
                ->values();
        }

        return $this->options()->whereCategory(...$categories)->get();
    }

    /**
     * The definition whose from end this field renders.
     *
     * @return HasOne<CustomAttributeRelationship, $this>
     */
    public function fromEndDefinition(): HasOne
    {
        return $this->hasOne(CustomAttributes::relationshipModel(), 'from_field_id')->withoutGlobalScope(TenantScope::class);
    }

    /**
     * The definition whose to end this field renders.
     *
     * @return HasOne<CustomAttributeRelationship, $this>
     */
    public function toEndDefinition(): HasOne
    {
        return $this->hasOne(CustomAttributes::relationshipModel(), 'to_field_id')->withoutGlobalScope(TenantScope::class);
    }

    /**
     * The definition this field is a presentation slot of, from either end.
     */
    public function relationshipDefinition(): ?CustomAttributeRelationship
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

        return once(fn (): ?CustomAttributeRelationship => CustomAttributes::newRelationshipModel()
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
    public function relationshipDefinitionOrFail(): CustomAttributeRelationship
    {
        return $this->relationshipDefinition()
            ?? throw RelationshipDefinitionDoesNotExistException::forField($this->code);
    }

    /**
     * A retired type has no definition, and it points at nothing.
     */
    public function requiresRelationship(): bool
    {
        return CustomAttributesType::getFieldType($this->type)?->requiresRelationship === true;
    }

    /**
     * Whether the field's type configures both ends of its relationship. The surfaces that
     * draw chips and confirm a move belong to that type; a one-way field keeps the plain ones
     * it has always had.
     */
    public function supportsPairing(): bool
    {
        return CustomAttributesType::getFieldType($this->type)?->supportsPairing === true;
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

        if (! $definition instanceof CustomAttributeRelationship) {
            return $this->settings->allow_multiple;
        }

        return ! $definition->cardinality->isSingleOn($definition->nearEnd($this)->side);
    }

    protected function typeData(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes): ?FieldTypeData => CustomAttributesType::getFieldType($attributes['type'])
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

        if (! $definition instanceof CustomAttributeRelationship) {
            return $this->values()->exists();
        }

        return CustomAttributes::newLinkModel()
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
        return CustomAttributes::newValueModel()::getValueColumn($this->type);
    }

    public function getFieldName(): string
    {
        return 'custom_attributes.'.$this->code;
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->settings->additional, $key, $default);
    }

    public function getCurrencySettings(): CurrencyFieldSettingsData
    {
        $additional = $this->settings->additional ?? [];

        // Apply config default for currency_code
        $additional['currency_code'] ??= config('custom-attributes.currency.default_code', 'USD');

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

    /**
     * What stands before an amount in an input: "$", "€", or the code itself.
     */
    public function currencyPrefix(): string
    {
        $currencyCode = $this->getCurrencyCode();

        if ($this->getCurrencyDisplayType() === 'code' || ! class_exists(NumberFormatter::class)) {
            return $currencyCode;
        }

        $formatter = new NumberFormatter('en_US', NumberFormatter::CURRENCY);
        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, 0);

        $symbol = str_replace(['0', ' ', "\xC2\xA0"], '', (string) $formatter->formatCurrency(0, $currencyCode));

        return $symbol === '' ? $currencyCode : $symbol;
    }
}
