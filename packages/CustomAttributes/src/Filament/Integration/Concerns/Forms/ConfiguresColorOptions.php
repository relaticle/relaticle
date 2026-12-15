<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Concerns\Forms;

use Relaticle\CustomAttributes\Enums\CustomAttributesFeature;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Models\CustomAttribute;

trait ConfiguresColorOptions
{
    protected function hasColorOptionsEnabled(CustomAttribute $customAttribute): bool
    {
        return FeatureManager::isEnabled(CustomAttributesFeature::FIELD_OPTION_COLORS)
            && $customAttribute->settings->enable_option_colors;
    }

    /**
     * @return array<int|string, string>
     */
    protected function getSelectColoredOptions(CustomAttribute $customAttribute): array
    {
        return $customAttribute->options
            ->mapWithKeys(function (mixed $option): array {
                $color = $option->settings->color;
                $text = $option->name;

                if ($color) {
                    return [
                        $option->id => str(
                            '<span style="display: flex; align-items: center; gap: 0.3rem;">
                            <span style=" width: 0.7rem;
  height: 0.7rem;
  border-radius: 50%;
  display: inline-block;
  background-color:{BACKGROUND_COLOR}"></span>
                            <span>{LABEL}</span>
                            </span>'
                        )
                            ->replace(['{BACKGROUND_COLOR}', '{LABEL}'], [e($color), e($text)])
                            ->toString(),
                    ];
                }

                return [$option->id => e($text)];
            })
            ->all();
    }
}
