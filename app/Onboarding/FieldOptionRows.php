<?php

declare(strict_types=1);

namespace App\Onboarding;

use App\Enums\CustomAttributeType;
use App\Models\CustomAttributeOption;
use Carbon\CarbonImmutable;
use Relaticle\CustomAttributes\Data\CustomAttributeOptionSettingsData;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\CustomAttributes\Exceptions\FieldTypeNotOptionableException;

final readonly class FieldOptionRows
{
    /**
     * @param  array<int|string, string>  $names
     * @param  array<string, string>  $colors
     * @param  array<string, OptionCategory>  $categories
     * @return list<array<string, mixed>>
     */
    public static function build(string $workspaceId, string $fieldId, string $fieldType, array $names, array $colors, array $categories, CarbonImmutable $now): array
    {
        if ($names === []) {
            return [];
        }

        throw_unless(CustomAttributeType::from($fieldType)->isChoice(), FieldTypeNotOptionableException::class);

        $rows = [];

        foreach ($names as $sortOrder => $name) {
            $rows[] = [
                'id' => (new CustomAttributeOption)->newUniqueId(),
                'custom_attribute_id' => $fieldId,
                'tenant_id' => $workspaceId,
                'name' => $name,
                'sort_order' => $sortOrder,
                'settings' => isset($colors[$name]) || isset($categories[$name])
                    ? json_encode(new CustomAttributeOptionSettingsData(
                        color: $colors[$name] ?? null,
                        category: $categories[$name] ?? null,
                    ))
                    : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        return $rows;
    }
}
