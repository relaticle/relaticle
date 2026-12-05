<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Models;

use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Relaticle\CustomAttributes\CustomFields;
use Relaticle\CustomAttributes\Data\CustomFieldSectionSettingsData;
use Relaticle\CustomAttributes\Enums\CustomFieldSectionType;
use Relaticle\CustomAttributes\Enums\CustomFieldWidth;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Models\Concerns\Activable;
use Relaticle\CustomAttributes\Models\Scopes\SortOrderScope;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;
use Relaticle\CustomAttributes\Observers\CustomFieldSectionObserver;

/**
 * @property string $name
 * @property string $code
 * @property string $description
 * @property CustomFieldSectionType $type
 * @property CustomFieldWidth $width
 * @property string $entity_type
 * @property ?string $lookup_type
 * @property CustomFieldSectionSettingsData $settings
 * @property int $sort_order
 * @property bool $active
 * @property bool $system_defined
 *
 * @method static Builder<static> active()
 * @method static Builder<static> withDeactivated(bool $withDeactivated = true)
 * @method static Builder<static> withoutDeactivated()
 * @method static Builder<static> forEntityType(string $model)
 */
#[ScopedBy([TenantScope::class, SortOrderScope::class])]
#[ObservedBy(CustomFieldSectionObserver::class)]
#[\Illuminate\Database\Eloquent\Attributes\Unguarded]
class CustomFieldSection extends Model
{
    use Activable;

    protected $attributes = [
        'width' => CustomFieldWidth::_100,
    ];

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(array $attributes = [])
    {
        if ($this->table === null) {
            $this->setTable(config('custom-fields.database.table_names.custom_field_sections'));
        }

        parent::__construct($attributes);
    }

    protected function casts(): array
    {
        return [
            'type' => CustomFieldSectionType::class,
            'width' => CustomFieldWidth::class,
            'settings' => CustomFieldSectionSettingsData::class.':default',
            'system_defined' => 'boolean',
        ];
    }

    /**
     * @return HasMany<CustomField, self>
     */
    public function fields(): HasMany
    {
        /** @var HasMany<CustomField, self> */
        return $this->hasMany(CustomFields::customFieldModel());
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->settings->extra, $key, $default);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    protected function scopeForEntityType(Builder $query, string $model): Builder
    {
        return $query->where('entity_type', (Entities::getEntity($model)?->getAlias()) ?? $model);
    }

    /**
     * Determine if the model instance is user defined.
     */
    public function isSystemDefined(): bool
    {
        return $this->system_defined === true;
    }

    /**
     * Determine if the section contains any system-defined fields.
     */
    public function hasSystemDefinedFields(): bool
    {
        return $this->fields()->withDeactivated()->where('system_defined', true)->exists();
    }

    /**
     * Deactivate the section if it's not system-defined.
     */
    public function deactivate(): bool
    {
        if ($this->isSystemDefined()) {
            return false;
        }

        if ($this->fireModelEvent('deactivating') === false) {
            return false;
        }

        $this->{$this->getActiveColumn()} = false;

        $result = $this->save();

        $this->fireModelEvent('deactivated', false);

        return $result;
    }
}
