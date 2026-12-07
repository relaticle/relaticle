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
use Relaticle\CustomAttributes\Contracts\ValueResolvers;
use Relaticle\CustomAttributes\Enums\CustomFieldsFeature;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Livewire\ManageFieldsTable;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\Providers\EntityServiceProvider;
use Relaticle\CustomAttributes\Providers\FieldTypeServiceProvider;
use Relaticle\CustomAttributes\Providers\ValidationServiceProvider;
use Relaticle\CustomAttributes\Services\Relationships\MissingRelationshipDefinitions;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\CustomAttributes\Services\ValueResolver\LookupCache;
use Relaticle\CustomAttributes\Services\ValueResolver\ValueResolver;

final class CustomFieldsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(FieldTypeServiceProvider::class);
        $this->app->register(ValidationServiceProvider::class);
        $this->app->register(EntityServiceProvider::class);

        $this->app->singleton(ValueResolvers::class, ValueResolver::class);
        $this->app->scoped(LookupCache::class);
        $this->app->scoped(MissingRelationshipDefinitions::class);

        $this->app->singleton(TenantContextService::class);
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

                    CustomField::resolveRelationUsing('team', fn (CustomField $customField) => $customField->belongsTo($tenantModel, config('custom-fields.database.column_names.tenant_foreign_key')));

                    $tenantModelInstance->resolveRelationUsing('customFields', fn (Model $tenantModel) => $tenantModel->hasMany(CustomField::class, config('custom-fields.database.column_names.tenant_foreign_key')));
                }
            }
        }

        Livewire::component('manage-fields-table', ManageFieldsTable::class);
    }
}
