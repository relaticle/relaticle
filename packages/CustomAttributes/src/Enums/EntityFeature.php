<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Enums;

use Filament\Support\Contracts\HasLabel;

enum EntityFeature: string implements HasLabel
{
    case CUSTOM_ATTRIBUTES = 'custom_attributes';
    case LOOKUP_SOURCE = 'lookup_source';
    case SCOPED_MANAGEMENT = 'scoped_management';

    public function getLabel(): string
    {
        return match ($this) {
            self::CUSTOM_ATTRIBUTES => __('custom-attributes::custom-attributes.enums.entity_feature.labels.custom_attributes'),
            self::LOOKUP_SOURCE => __('custom-attributes::custom-attributes.enums.entity_feature.labels.lookup_source'),
            self::SCOPED_MANAGEMENT => __('custom-attributes::custom-attributes.enums.entity_feature.labels.scoped_management'),
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::CUSTOM_ATTRIBUTES => __('custom-attributes::custom-attributes.enums.entity_feature.descriptions.custom_attributes'),
            self::LOOKUP_SOURCE => __('custom-attributes::custom-attributes.enums.entity_feature.descriptions.lookup_source'),
            self::SCOPED_MANAGEMENT => __('custom-attributes::custom-attributes.enums.entity_feature.descriptions.scoped_management'),
        };
    }
}
