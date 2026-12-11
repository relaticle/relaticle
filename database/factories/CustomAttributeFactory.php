<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use Illuminate\Database\Eloquent\Factories\Factory;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;

/**
 * @extends Factory<CustomAttribute>
 */
final class CustomAttributeFactory extends Factory
{
    protected $model = CustomAttribute::class;

    public function definition(): array
    {
        return [
            'code' => fake()->unique()->word(),
            'name' => fake()->name(),
            'type' => fake()->randomElement(['text', 'number', 'link', 'textarea', 'date', 'select']),
            'entity_type' => fake()->randomElement(['company', 'people', 'opportunity', 'task', 'note']),
            'sort_order' => 1,
            'active' => true,
            'system_defined' => false,
            'settings' => new CustomAttributeSettingsData(encrypted: false),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    public function status(): static
    {
        return $this->state(['type' => CustomAttributeType::STATUS->value]);
    }

    /** @phpstan-return static */
    public function configure(): static
    {
        if (config('scribe.generating')) {
            return $this->state([
                'entity_type' => 'company',
                'code' => 'industry',
                'name' => 'Industry',
                'type' => 'select',
            ]);
        }

        return $this;
    }
}
