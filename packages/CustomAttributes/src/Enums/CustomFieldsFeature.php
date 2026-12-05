<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Enums;

/**
 * Enum defining all available custom fields features
 * Features are grouped by scope: FIELD_, UI_, SYSTEM_
 */
enum CustomFieldsFeature: string
{
    // Field behavior features
    case FIELD_ENCRYPTION = 'field_encryption';
    case FIELD_OPTION_COLORS = 'field_option_colors';
    case FIELD_CODE_AUTO_GENERATE = 'field_code_auto_generate';
    case FIELD_MULTI_VALUE = 'field_multi_value';
    case FIELD_UNIQUE_VALUE = 'field_unique_value';
    case FIELD_DESCRIPTION = 'field_description';
    case FIELD_DESCRIPTION_POSITION = 'field_description_position';

    // Table/UI integration features
    case UI_TABLE_COLUMNS = 'ui_table_columns';
    case UI_TABLE_FILTERS = 'ui_table_filters';
    case UI_TOGGLEABLE_COLUMNS = 'ui_toggleable_columns';

    // System-level features
    case SYSTEM_MULTI_TENANCY = 'system_multi_tenancy';
}
