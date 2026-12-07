<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Concerns\Shared;

use Filament\Support\Colors\Color;
use Relaticle\CustomAttributes\Enums\CustomAttributesFeature;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Models\CustomAttribute;

trait ConfiguresBadgeColors
{
    protected function applyBadgeColorsIfEnabled($component, CustomAttribute $customAttribute)
    {
        if ($customAttribute->typeData->acceptsArbitraryValues) {
            return $this->applyTagsBadgeColors($component, $customAttribute);
        }

        if (! $this->shouldApplyBadgeColors($customAttribute)) {
            return $component;
        }

        return $component->badge()
            ->color(function ($state) use ($customAttribute): array|string {
                $color = $customAttribute->options->where('name', $state)->first()?->settings->color;

                return filled($color) ? Color::hex($color) : 'gray';
            });
    }

    /**
     * Apply badge styling for tags (fields with arbitrary values).
     * Always displays as badges with predefined option colors or gray fallback.
     */
    private function applyTagsBadgeColors($component, CustomAttribute $customAttribute)
    {
        return $component->badge()
            ->color(function ($state) use ($customAttribute): array|string {
                if ($this->shouldApplyBadgeColors($customAttribute)) {
                    $option = $customAttribute->options->where('name', $state)->first();

                    if ($option?->settings->color) {
                        return Color::hex($option->settings->color);
                    }
                }

                return 'gray';
            });
    }

    private function shouldApplyBadgeColors(CustomAttribute $customAttribute): bool
    {
        return FeatureManager::isEnabled(CustomAttributesFeature::FIELD_OPTION_COLORS)
            && $customAttribute->settings->enable_option_colors
            && ! $customAttribute->requiresRelationship();
    }
}
