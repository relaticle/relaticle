<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Relaticle\CustomAttributes\Console\Commands\CleanupOrphanedValuesCommand;
use Relaticle\CustomAttributes\Console\Commands\ClearCacheCommand;
use Relaticle\CustomAttributes\Console\Commands\UpgradeCommand;
use Relaticle\CustomAttributes\Contracts\ValueResolvers;
use Relaticle\CustomAttributes\Enums\CustomAttributesFeature;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Livewire\ManageFieldsTable;
use Relaticle\CustomAttributes\Livewire\ValueMenu;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Providers\EntityServiceProvider;
use Relaticle\CustomAttributes\Providers\FieldTypeServiceProvider;
use Relaticle\CustomAttributes\Providers\ValidationServiceProvider;
use Relaticle\CustomAttributes\Services\Relationships\MissingRelationshipDefinitions;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\CustomAttributes\Services\ValueResolver\LookupCache;
use Relaticle\CustomAttributes\Services\ValueResolver\ValueResolver;

final class CustomAttributesServiceProvider extends ServiceProvider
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
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'custom-attributes');
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/components', 'custom-attributes');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'custom-attributes');

        if ($this->app->runningInConsole()) {
            $this->commands([
                CleanupOrphanedValuesCommand::class,
                ClearCacheCommand::class,
                UpgradeCommand::class,
            ]);
        }

        if (FeatureManager::isEnabled(CustomAttributesFeature::SYSTEM_MULTI_TENANCY)) {
            foreach (Filament::getPanels() as $panel) {
                $tenantModel = $panel->getTenantModel();
                if ($tenantModel !== null) {
                    $tenantModelInstance = resolve($tenantModel);

                    CustomAttribute::resolveRelationUsing('team', fn (CustomAttribute $customAttribute) => $customAttribute->belongsTo($tenantModel, config('custom-attributes.database.column_names.tenant_foreign_key')));

                    $tenantModelInstance->resolveRelationUsing('customAttributes', fn (Model $tenantModel) => $tenantModel->hasMany(CustomAttribute::class, config('custom-attributes.database.column_names.tenant_foreign_key')));
                }
            }
        }

        Livewire::component('manage-fields-table', ManageFieldsTable::class);
        Livewire::component('custom-attributes-value-menu', ValueMenu::class);
    }
}
