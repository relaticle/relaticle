<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\FeatureSystem;

use Relaticle\CustomAttributes\Enums\CustomAttributesFeature;

/**
 * Simple service for runtime feature checking
 */
final class FeatureManager
{
    /**
     * Check if a specific feature is enabled
     */
    public static function isEnabled(CustomAttributesFeature $feature): bool
    {
        $config = config('custom-attributes.features');

        return $config->isEnabled($feature);
    }
}
