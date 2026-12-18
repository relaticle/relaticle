<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use App\Models\Company;
use App\Models\People;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Relaticle\Enrichment\Actions\StoreEnrichedImage;
use Relaticle\Enrichment\Console\Commands\PruneEnrichmentsCommand;
use Relaticle\Enrichment\Console\Commands\RunQueuedEnrichmentsCommand;
use Relaticle\Enrichment\Enums\TregEndpoint;
use Relaticle\Enrichment\Models\Enrichment;

final class EnrichmentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/enrichment.php', 'enrichment');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'enrichment');
        ProtectEnrichedEdits::register();

        if (! $this->active()) {
            return;
        }

        // A private factory keeps profile queries out of global HTTP events and tracing middleware.
        $this->app->scoped('enrichment.http', static fn (): HttpFactory => (new HttpFactory)
            ->preventStrayRequests()
            ->allowStrayRequests(app()->isProduction() && EnrichmentGate::configured()
                ? [...TregEndpoint::allowList(), 'https://'.StoreEnrichedImage::HOST.'/*']
                : []));
        $this->app->when([TregClient::class, StoreEnrichedImage::class])->needs(HttpFactory::class)->give('enrichment.http');
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'enrichment');

        Gate::define('offer-enrichment', EnrichmentAccess::offered(...));
        Gate::define('use-enrichment', EnrichmentAccess::allowed(...));

        if ($this->active()) {
            $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        }

        // The record's own workspace filters the delete, so a purge job or command with no workspace bound still reaches its rows.
        foreach ([People::class, Company::class] as $model) {
            $model::forceDeleted(static function (People|Company $record): void {
                foreach (Enrichment::query()->forRecord($record)->pluck('id') as $id) {
                    EnrichmentUsage::release($id);
                }

                Enrichment::query()->forRecord($record)->delete();
            });
        }

        if ($this->app->runningInConsole()) {
            $this->commands([RunQueuedEnrichmentsCommand::class, PruneEnrichmentsCommand::class]);
        }
    }

    private function active(): bool
    {
        return $this->app->runningUnitTests() || EnrichmentGate::configured();
    }
}
