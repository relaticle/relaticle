<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Factories\Concerns;

use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Section;
use Relaticle\CustomAttributes\Enums\CustomFieldsFeature;
use Relaticle\CustomAttributes\Enums\CustomFieldWidth;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Models\CustomFieldSection;

trait AppliesSectionWidth
{
    private function applyWidth(Section|Fieldset $component, CustomFieldSection $section): void
    {
        if (
            FeatureManager::isEnabled(CustomFieldsFeature::UI_SECTION_WIDTH_CONTROL)
            && $section->width instanceof CustomFieldWidth
            && $section->width !== CustomFieldWidth::_100
        ) {
            $component->columnSpan($section->width->getSpanValue());

            return;
        }

        $component->columnSpanFull();
    }
}
