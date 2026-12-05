<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Relaticle\CustomAttributes\Console\Commands\CleanupOrphanedValuesCommand;
use Relaticle\CustomAttributes\Console\Commands\ClearCacheCommand;
use Relaticle\CustomAttributes\Console\Commands\UpgradeCommand;
use Relaticle\CustomAttributes\Contracts\CustomsFieldsMigrators;
use Relaticle\CustomAttributes\Contracts\ValueResolvers;
use Relaticle\CustomAttributes\Enums\CustomFieldsFeature;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Filament\Integration\Migrations\CustomFieldsMigrator;
use Relaticle\CustomAttributes\Livewire\ManageCustomField;
use Relaticle\CustomAttributes\Livewire\ManageCustomFieldSection;
use Relaticle\CustomAttributes\Livewire\ManageCustomFieldWidth;
use Relaticle\CustomAttributes\Livewire\ManageFieldsTable;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\Models\CustomFieldSection;
use Relaticle\CustomAttributes\Providers\EntityServiceProvider;
use Relaticle\CustomAttributes\Providers\FieldTypeServiceProvider;
use Relaticle\CustomAttributes\Providers\ImportsServiceProvider;
use Relaticle\CustomAttributes\Providers\ValidationServiceProvider;
use Relaticle\CustomAttributes\Services\ModelAttributeDiscoveryService;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\CustomAttributes\Services\ValueResolver\LookupCache;
use Relaticle\CustomAttributes\Services\ValueResolver\ValueResolver;
use Relaticle\CustomAttributes\Services\Visibility\BackendVisibilityService;

final class CustomFieldsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(FieldTypeServiceProvider::class);
        $this->app->register(ImportsServiceProvider::class);
        $this->app->register(ValidationServiceProvider::class);
        $this->app->register(EntityServiceProvider::class);

        $this->app->singleton(CustomsFieldsMigrators::class, CustomFieldsMigrator::class);
        $this->app->singleton(ValueResolvers::class, ValueResolver::class);
        $this->app->scoped(LookupCache::class);

        $this->app->singleton(TenantContextService::class);
        $this->app->singleton(BackendVisibilityService::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'custom-fields');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'custom-fields');

        if ($this->app->runningInConsole()) {
            $this->commands([
                CleanupOrphanedValuesCommand::class,
                ClearCacheCommand::class,
                UpgradeCommand::class,
            ]);
        }

        if (FeatureManager::isEnabled(CustomFieldsFeature::SYSTEM_MULTI_TENANCY)) {
            foreach (Filament::getPanels() as $panel) {
                $tenantModel = $panel->getTenantModel();
                if ($tenantModel !== null) {
                    $tenantModelInstance = resolve($tenantModel);

                    CustomFieldSection::resolveRelationUsing('team', fn (CustomField $customField) => $customField->belongsTo($tenantModel, config('custom-fields.database.column_names.tenant_foreign_key')));

                    CustomField::resolveRelationUsing('team', fn (CustomField $customField) => $customField->belongsTo($tenantModel, config('custom-fields.database.column_names.tenant_foreign_key')));

                    $tenantModelInstance->resolveRelationUsing('customFields', fn (Model $tenantModel) => $tenantModel->hasMany(CustomField::class, config('custom-fields.database.column_names.tenant_foreign_key')));
                }
            }
        }

        Livewire::component('manage-custom-field-section', ManageCustomFieldSection::class);
        Livewire::component('manage-custom-field', ManageCustomField::class);
        Livewire::component('manage-custom-field-width', ManageCustomFieldWidth::class);
        Livewire::component('manage-fields-table', ManageFieldsTable::class);

        $this->app->terminating(function (): void {
            ModelAttributeDiscoveryService::clearCache();
            BackendVisibilityService::clearCache();
        });
    }
}
