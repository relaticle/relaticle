<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CustomFieldSection;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Relaticle\CustomAttributes\Data\CustomFieldSectionSettingsData;
use Relaticle\CustomAttributes\Enums\CustomFieldSectionType;

/**
 * @extends Factory<CustomFieldSection>
 */
final class CustomFieldSectionFactory extends Factory
{
    protected $model = CustomFieldSection::class;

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
            'code' => 'section_'.fake()->unique()->lexify('????????'),
            'name' => fake()->words(2, true),
            'type' => CustomFieldSectionType::SECTION,
            'sort_order' => 1,
            'active' => true,
            'system_defined' => false,
            'settings' => new CustomFieldSectionSettingsData,
        ];
    }
}
