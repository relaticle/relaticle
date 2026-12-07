<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomAttributeValue>
 */
final class CustomAttributeValueFactory extends Factory
{
    protected $model = CustomAttributeValue::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Workspace::factory(),
            'entity_type' => 'company',
            'entity_id' => static fn (array $attributes): string => (string) Company::factory()->create([
                'workspace_id' => $attributes['tenant_id'],
            ])->getKey(),
            'custom_attribute_id' => static fn (array $attributes): string => (string) CustomAttribute::factory()->create([
                'tenant_id' => $attributes['tenant_id'],
                'entity_type' => 'company',
                'type' => 'text',
            ])->getKey(),
            'string_value' => fake()->word(),
        ];
    }

    /**
     * @param  list<string>  $values
     */
    public function withJsonValue(array $values): static
    {
        return $this->state(fn (array $attributes): array => [
            'string_value' => null,
            'text_value' => null,
            'boolean_value' => null,
            'integer_value' => null,
            'float_value' => null,
            'date_value' => null,
            'datetime_value' => null,
            'json_value' => $values,
        ]);
    }
}
