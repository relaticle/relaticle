<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes;

use Illuminate\Support\ServiceProvider;
use Relaticle\CustomAttributes\Console\Commands\CleanupOrphanedValuesCommand;
use Relaticle\CustomAttributes\Console\Commands\UpgradeCommand;
use Relaticle\CustomAttributes\Contracts\ValueResolvers;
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

        $this->app->singleton(ValueResolvers::class, ValueResolver::class);
        $this->app->scoped(LookupCache::class);
        $this->app->scoped(MissingRelationshipDefinitions::class);

        $this->app->singleton(TenantContextService::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'custom-attributes');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'custom-attributes');

        if ($this->app->runningInConsole()) {
            $this->commands([
                CleanupOrphanedValuesCommand::class,
                UpgradeCommand::class,
            ]);
        }
    }
}
