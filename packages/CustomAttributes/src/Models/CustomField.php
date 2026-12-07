<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Models;

use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Override;
use Relaticle\CustomAttributes\CustomFields;
use Relaticle\CustomAttributes\Data\CustomFieldSettingsData;
use Relaticle\CustomAttributes\Data\FieldTypeData;
use Relaticle\CustomAttributes\Data\Settings\CurrencyFieldSettingsData;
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
 * @property ?string $lookup_type
 * @property CustomFieldSettingsData $settings
 * @property int $sort_order
 * @property bool $active
 * @property bool $system_defined
 * @property FieldTypeData $typeData
 *
 * @method static CustomFieldQueryBuilder<CustomField> query()
 * @method static CustomFieldQueryBuilder<CustomField> where($column, $operator = null, $value = null, $boolean = 'and')
 * @method static CustomFieldQueryBuilder<CustomField> whereIn($column, $values, $boolean = 'and', $not = false)
 * @method static CustomFieldQueryBuilder<CustomField> active()
 * @method static CustomFieldQueryBuilder<CustomField> forEntity(string $model)
 * @method static CustomFieldQueryBuilder<CustomField> forMorphEntity(string $entity)
 * @method static CustomFieldQueryBuilder<CustomField> forType(string $type)
 * @method static CustomFieldQueryBuilder<CustomField> withDeactivated(bool $withDeactivated = true)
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

    public function hasValues(): bool
    {
        return $this->values()->exists();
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
