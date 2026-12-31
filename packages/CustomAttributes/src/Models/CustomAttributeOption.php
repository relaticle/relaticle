<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\CustomAttributeOptionSettingsData;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\CustomAttributes\Models\Concerns\KeepsCachedCasts;
use Relaticle\CustomAttributes\Models\Scopes\SortOrderScope;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;

/**
 * @property int $id
 * @property ?string $name
 * @property ?int $sort_order
 * @property CustomAttributeOptionSettingsData $settings
 * @property int $custom_attribute_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[ScopedBy([TenantScope::class, SortOrderScope::class])]
#[\Illuminate\Database\Eloquent\Attributes\Unguarded]
#[\Illuminate\Database\Eloquent\Attributes\Visible([
    'id',
    'name',
    'settings',
    'sort_order',
    'custom_attribute_id',
])]
class CustomAttributeOption extends Model
{
    use KeepsCachedCasts;

    protected static function boot(): void
    {
        parent::boot();

        static::saving(function (self $option): void {
            if (! isset($option->attributes['name']) || ! $option->custom_attribute_id || ! $option->isDirty('name')) {
                return;
            }

            // Get the raw name value from attributes
            $rawName = $option->attributes['name'];

            // Load the custom attribute if not loaded
            if (! $option->relationLoaded('customAttribute')) {
                $option->load('customAttribute');
            }

            // Check if encryption is enabled
            if ($option->customAttribute && $option->customAttribute->settings->encrypted) {
                $option->attributes['name'] = Crypt::encryptString($rawName);
            }
        });
    }

    /**
     * Handle decryption of option name based on parent field settings
     *
     * @return Attribute<?string, never>
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            get: function (?string $value) {
                if (in_array($value, [null, '', '0'], true)) {
                    return $value;
                }

                // Load parent field if not already loaded
                if (! $this->relationLoaded('customAttribute') && $this->custom_attribute_id) {
                    $this->load('customAttribute');
                }

                // If encryption is not enabled, return as-is
                if (! $this->customAttribute?->settings?->encrypted) {
                    return $value;
                }

                // Value is not encrypted, return as-is
                return Crypt::decryptString($value);
            }
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(array $attributes = [])
    {
        if ($this->table === null) {
            $this->setTable(
                config('custom-attributes.database.table_names.custom_attribute_options')
            );
        }

        parent::__construct($attributes);
    }

    /**
     * @return BelongsTo<CustomAttribute, self>
     */
    public function customAttribute(): BelongsTo
    {
        /** @var BelongsTo<CustomAttribute, self> */
        return $this->belongsTo(CustomAttributes::customAttributeModel())->withoutGlobalScope(TenantScope::class);
    }
    protected function casts(): array
    {
        return [
            'settings' => CustomAttributeOptionSettingsData::class.':default',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[\Illuminate\Database\Eloquent\Attributes\Scope]
    protected function whereCategory(Builder $query, OptionCategory ...$categories): Builder
    {
        return $query->whereIn('settings->category', array_map(
            static fn (OptionCategory $category): string => $category->value,
            $categories,
        ));
    }
}
