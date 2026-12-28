<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\FieldTypeData;
use Relaticle\CustomAttributes\Enums\FieldDataType;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;
use Relaticle\CustomAttributes\Support\SafeValueConverter;
use RuntimeException;

/**
 * @property int $id
 * @property string $entity_type
 * @property int $entity_id
 * @property int $custom_attribute_id
 * @property ?string $string_value
 * @property ?string $text_value
 * @property ?int $integer_value
 * @property ?float $float_value
 * @property ?Collection<int, mixed> $json_value
 * @property ?bool $boolean_value
 * @property ?CarbonImmutable $date_value
 * @property ?CarbonImmutable $datetime_value
 * @property ?WriteSource $source
 * @property ?float $confidence
 * @property ?string $reasoning
 * @property ?list<string> $citations
 * @property ?CarbonImmutable $updated_at
 * @property ?CarbonImmutable $cleared_at
 * @property CustomAttribute $customAttribute
 * @property Model $entity
 */
#[ScopedBy([TenantScope::class])]
#[\Illuminate\Database\Eloquent\Attributes\Unguarded]
#[\Illuminate\Database\Eloquent\Attributes\WithoutTimestamps]
class CustomAttributeValue extends Model
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(array $attributes = [])
    {
        if ($this->table === null) {
            $this->setTable(
                config('custom-attributes.database.table_names.custom_attribute_values')
            );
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
            'string_value' => 'string',
            'text_value' => 'string',
            'integer_value' => 'integer',
            'float_value' => 'float',
            'json_value' => 'collection',
            'boolean_value' => 'boolean',
            'date_value' => 'date',
            'datetime_value' => 'datetime',
            'source' => WriteSource::class,
            'confidence' => 'float',
            'citations' => 'array',
            'updated_at' => 'datetime',
            'cleared_at' => 'datetime',
        ];
    }

    /**
     * @throws RuntimeException
     */
    public static function getValueColumn(string $fieldType): string
    {
        $resolvedFieldType = CustomAttributesType::getFieldType($fieldType);

        throw_unless($resolvedFieldType instanceof FieldTypeData, RuntimeException::class, "Unable to resolve the value column for unregistered field type [{$fieldType}].");

        $dataType = $resolvedFieldType->dataType;

        return match ($dataType) {
            FieldDataType::STRING, FieldDataType::FILE => 'string_value',
            FieldDataType::TEXT => 'text_value',
            FieldDataType::NUMERIC => 'integer_value',
            FieldDataType::SINGLE_CHOICE => CustomAttributes::optionModelUsesStringKeys() ? 'string_value' : 'integer_value',
            FieldDataType::FLOAT => 'float_value',
            FieldDataType::DATE => 'date_value',
            FieldDataType::DATE_TIME => 'datetime_value',
            FieldDataType::BOOLEAN => 'boolean_value',
            FieldDataType::MULTI_CHOICE => 'json_value',
        };
    }

    /**
     * @return BelongsTo<CustomAttribute, self>
     */
    public function customAttribute(): BelongsTo
    {
        /** @var BelongsTo<CustomAttribute, self> */
        return $this->belongsTo(CustomAttributes::customAttributeModel())->withoutGlobalScope(TenantScope::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function entity(): MorphTo
    {
        return $this->morphTo();
    }

    public function getValue(): mixed
    {
        // A deactivated field resolves to null here, and a disabled type has no column.
        if (! $this->hasResolvableFieldType()) {
            return null;
        }

        $column = static::getValueColumn($this->customAttribute->type);

        return $this->{$column};
    }

    /**
     * @throws RuntimeException
     */
    public function setValue(mixed $value): void
    {
        if (! $this->customAttribute instanceof CustomAttribute) {
            throw new RuntimeException("Unable to set a value for custom attribute [{$this->custom_attribute_id}]: the field is inactive or outside the current scope.");
        }

        $column = static::getValueColumn($this->customAttribute->type);

        // Convert the value to a database-safe format based on the field type
        $safeValue = SafeValueConverter::toDbSafe(
            $value,
            $this->customAttribute->type,
            $this->customAttribute,
        );

        $this->{$column} = $safeValue;
    }

    private function hasResolvableFieldType(): bool
    {
        return $this->customAttribute instanceof CustomAttribute
            && CustomAttributesType::getFieldType($this->customAttribute->type) instanceof FieldTypeData;
    }
}
