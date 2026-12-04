<?php

declare(strict_types=1);

namespace Relaticle\Documentation;

use App\Features\Documentation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Pennant\Feature;
use Relaticle\Documentation\Console\StampTranslationsCommand;
use Relaticle\Documentation\Facts\CoreFacts;
use Relaticle\Documentation\Facts\DocFacts;
use Relaticle\Documentation\Support\DocsRepository;

final class DocumentationServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/documentation.php', 'documentation');

        $this->app->singleton(DocFacts::class, function (): DocFacts {
            $facts = new DocFacts;
            CoreFacts::register($facts);

            return $facts;
        });

        $this->app->singleton(DocsRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([StampTranslationsCommand::class]);
        }

        if (! Feature::for(null)->active(Documentation::class)) {
            return;
        }

        $this->registerRoutes();
        $this->registerPublishing();
    }

    /**
     * Register the package routes.
     */
    private function registerRoutes(): void
    {
        Route::middleware('web')
            ->group(function (): void {
                $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
            });
    }

    /**
     * Register publishable resources.
     */
    private function registerPublishing(): void
    {
        if ($this->app->runningInConsole()) {
            // Config
            $this->publishes([
                __DIR__.'/../config/documentation.php' => config_path('documentation.php'),
            ], 'documentation-config');

            // Content
            $this->publishes([
                __DIR__.'/../resources/content' => resource_path('content/documentation'),
            ], 'documentation-content');
        }
    }
}
