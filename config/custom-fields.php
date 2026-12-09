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
use Relaticle\CustomAttributes\Enums\CustomFieldsFeature;
use Relaticle\CustomAttributes\FeatureSystem\FeatureConfigurator;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldTypeConfigurator;

return [
    /*
    |--------------------------------------------------------------------------
    | Entity Configuration
    |--------------------------------------------------------------------------
    |
    | Configure entities (models that can have custom fields) using the
    | clean, type-safe fluent builder interface.
    |
    */
    'entity_configuration' => EntityConfigurator::configure()
        ->discover(app_path('Models'))
        ->models([
            EntityModel::configure(
                modelClass: People::class,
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
            CustomFieldsFeature::FIELD_OPTION_COLORS,
            CustomFieldsFeature::FIELD_MULTI_VALUE,
            CustomFieldsFeature::FIELD_UNIQUE_VALUE,
            CustomFieldsFeature::FIELD_CODE_AUTO_GENERATE,
            CustomFieldsFeature::UI_TABLE_COLUMNS,
            CustomFieldsFeature::UI_TOGGLEABLE_COLUMNS,
            CustomFieldsFeature::SYSTEM_MULTI_TENANCY,
        ),

    /*
    |--------------------------------------------------------------------------
    | Management Interface
    |--------------------------------------------------------------------------
    |
    | Configure the Custom Fields management interface in Filament.
    |
    */
    'management' => [
        'slug' => 'custom-fields',
        'navigation_sort' => 100,
        'cluster' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Currency Configuration
    |--------------------------------------------------------------------------
    |
    | Default currency settings for currency field types.
    |
    */
    'currency' => [
        'default_code' => env('CUSTOM_FIELDS_DEFAULT_CURRENCY', 'USD'),

        // Override the currency list (null = auto-detect from PHP intl/ICU).
        // Format: ['USD' => 'US Dollar', 'EUR' => 'Euro', ...]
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
            'custom_field_sections' => 'custom_field_sections',
            'custom_fields' => 'custom_fields',
            'custom_field_values' => 'custom_field_values',
            'custom_field_options' => 'custom_field_options',
        ],
        'column_names' => [
            'tenant_foreign_key' => 'tenant_id',
        ],
    ],
];
