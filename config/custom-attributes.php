<?php

declare(strict_types=1);

use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\NoteResource;
use App\Filament\Resources\PeopleResource;
use App\Filament\Resources\TaskResource;
use App\Models\Company;
use App\Models\Note;
use App\Models\People;
use App\Models\Task;
use Relaticle\CustomAttributes\EntitySystem\EntityConfigurator;
use Relaticle\CustomAttributes\EntitySystem\EntityModel;
use Relaticle\CustomAttributes\Enums\AvatarShape;
use Relaticle\CustomAttributes\Enums\CustomAttributesFeature;
use Relaticle\CustomAttributes\FeatureSystem\FeatureConfigurator;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldTypeConfigurator;

return [
    /*
    |--------------------------------------------------------------------------
    | Entity Configuration
    |--------------------------------------------------------------------------
    |
    | Configure entities (models that can have custom attributes) using the
    | clean, type-safe fluent builder interface.
    |
    */
    'entity_configuration' => EntityConfigurator::configure()
        ->discover(app_path('Models'))
        ->models([
            EntityModel::configure(
                modelClass: People::class,
                labelSingular: 'Person',
                labelPlural: 'People',
                primaryAttribute: 'name',
                resourceClass: PeopleResource::class,
                avatarConfiguration: EntityModel::avatar(attribute: 'avatar'),
            ),
            EntityModel::configure(
                modelClass: Company::class,
                primaryAttribute: 'name',
                resourceClass: CompanyResource::class,
                avatarConfiguration: EntityModel::avatar(attribute: 'logo', shape: AvatarShape::Square),
            ),
            EntityModel::configure(
                modelClass: Note::class,
                primaryAttribute: 'title',
                resourceClass: NoteResource::class,
                recordPage: null,
            ),
            EntityModel::configure(
                modelClass: Task::class,
                primaryAttribute: 'title',
                resourceClass: TaskResource::class,
                recordPage: null,
            ),
        ])
        ->cache(),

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
