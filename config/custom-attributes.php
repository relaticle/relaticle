<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use Relaticle\CustomAttributes\Data\EntityData;
use Relaticle\CustomAttributes\Enums\CustomAttributesFeature;
use Relaticle\CustomAttributes\FeatureSystem\FeatureConfigurator;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldTypeConfigurator;

return [
    /*
    |--------------------------------------------------------------------------
    | Entities
    |--------------------------------------------------------------------------
    |
    | The record types that carry custom attributes, in the order the settings
    | page lists them.
    |
    */
    'entities' => array_map(
        static fn (CrmEntity $type): EntityData => new EntityData($type->model(), $type->titleColumn(), $type->icon(), $type->words()),
        [CrmEntity::Opportunity, CrmEntity::People, CrmEntity::Company, CrmEntity::Note, CrmEntity::Task],
    ),

    /*
    |--------------------------------------------------------------------------
    | Advanced Field Type Configuration
    |--------------------------------------------------------------------------
    |
    | Configure field types using the powerful fluent builder API.
    | This provides advanced control over validation, security, and behavior.
    |
    */
    'field_type_configuration' => FieldTypeConfigurator::configure()
        // Control which field types are available globally
        ->enabled([]) // Empty = all enabled, or specify: ['text', 'email', 'select']
        ->discover(true),

    /*
    |--------------------------------------------------------------------------
    | Features Configuration
    |--------------------------------------------------------------------------
    |
    | Configure package features using the type-safe enum-based configurator.
    | This consolidates all feature settings into a single, organized system.
    |
    */
    'features' => FeatureConfigurator::configure()
        ->enable(
            CustomAttributesFeature::FIELD_OPTION_COLORS,
            CustomAttributesFeature::FIELD_MULTI_VALUE,
            CustomAttributesFeature::FIELD_UNIQUE_VALUE,
            CustomAttributesFeature::FIELD_CODE_AUTO_GENERATE,
            CustomAttributesFeature::UI_TABLE_COLUMNS,
            CustomAttributesFeature::UI_TOGGLEABLE_COLUMNS,
            CustomAttributesFeature::SYSTEM_MULTI_TENANCY,
        ),

    /*
    |--------------------------------------------------------------------------
    | Management Interface
    |--------------------------------------------------------------------------
    |
    | Configure the Custom Attributes management interface in Filament.
    |
    */
    'management' => [
        'slug' => 'custom-attributes',
        'navigation_sort' => 100,
        'cluster' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Currency Configuration
    |--------------------------------------------------------------------------
    |
    | Default currency for currency attributes. A null currency list means
    | every currency PHP's intl extension knows, keyed by ISO code.
    |
    */
    'currency' => [
        'default_code' => env('CUSTOM_ATTRIBUTES_DEFAULT_CURRENCY', 'USD'),
        'currencies' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Database Configuration
    |--------------------------------------------------------------------------
    |
    | Configure database table names.
    |
    */
    'database' => [
        'table_names' => [
            'custom_attribute_sections' => 'custom_attribute_sections',
            'custom_attributes' => 'custom_attributes',
            'custom_attribute_values' => 'custom_attribute_values',
            'custom_attribute_options' => 'custom_attribute_options',
            'custom_attribute_relationships' => 'custom_attribute_relationships',
            'custom_attribute_links' => 'custom_attribute_links',
        ],
        'column_names' => [
            'tenant_foreign_key' => 'tenant_id',
        ],
    ],
];
