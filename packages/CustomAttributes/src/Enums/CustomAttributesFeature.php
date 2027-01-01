<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Enums;

/**
 * Enum defining all available custom attributes features
 * Features are grouped by scope: FIELD_, SYSTEM_
 */
enum CustomAttributesFeature: string
{
    // Field behavior features
    case FIELD_OPTION_COLORS = 'field_option_colors';
    case FIELD_CODE_AUTO_GENERATE = 'field_code_auto_generate';
    case FIELD_MULTI_VALUE = 'field_multi_value';
    case FIELD_UNIQUE_VALUE = 'field_unique_value';

    // System-level features
    case SYSTEM_MULTI_TENANCY = 'system_multi_tenancy';
}
