<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Concerns\Shared;

use Filament\Support\Colors\Color;
use Relaticle\CustomAttributes\Enums\CustomFieldsFeature;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Models\CustomField;

trait ConfiguresBadgeColors
{
    protected function applyBadgeColorsIfEnabled($component, CustomField $customField)
    {
        if ($customField->typeData->acceptsArbitraryValues) {
            return $this->applyTagsBadgeColors($component, $customField);
        }

        if (! $this->shouldApplyBadgeColors($customField)) {
            return $component;
        }

        return $component->badge()
            ->color(function ($state) use ($customField): array|string {
                $color = $customField->options->where('name', $state)->first()?->settings->color;

                return filled($color) ? Color::hex($color) : 'gray';
            });
    }

    /**
     * Apply badge styling for tags (fields with arbitrary values).
     * Always displays as badges with predefined option colors or gray fallback.
     */
    private function applyTagsBadgeColors($component, CustomField $customField)
    {
        return $component->badge()
            ->color(function ($state) use ($customField): array|string {
                if ($this->shouldApplyBadgeColors($customField)) {
                    $option = $customField->options->where('name', $state)->first();

                    if ($option?->settings->color) {
                        return Color::hex($option->settings->color);
                    }
                }

                return 'gray';
            });
    }

    private function shouldApplyBadgeColors(CustomField $customField): bool
    {
        return FeatureManager::isEnabled(CustomFieldsFeature::FIELD_OPTION_COLORS)
            && $customField->settings->enable_option_colors
            && ! $customField->requiresRelationship();
    }
}
