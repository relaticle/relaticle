<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class EnrichmentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/enrichment.php', 'enrichment');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'enrichment');

        if (! $this->active()) {
            return;
        }

        // A private factory keeps profile queries out of global HTTP events and tracing middleware.
        $this->app->scoped('enrichment.http', static fn (): HttpFactory => (new HttpFactory)
            ->preventStrayRequests()
            ->allowStrayRequests(app()->isProduction() && LinkedInPilot::configured() ? [
                'https://treg.to/orgs/'.config('enrichment.treg.org').'/settings',
                'https://treg.to/call/descovo.people.identity.resolve',
                'https://treg.to/call/harvestapi.linkedin.profile.search?*',
                'https://treg.to/call/harvestapi.linkedin.user.profile?*',
            ] : []));
        $this->app->when(TregClient::class)->needs(HttpFactory::class)->give('enrichment.http');
        ProtectLinkedInEdits::register();
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'enrichment');

        Gate::define('offer-enrichment', EnrichmentAccess::offered(...));
        Gate::define('use-enrichment', EnrichmentAccess::allowed(...));

        if ($this->active()) {
            $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        }
    }

    private function active(): bool
    {
        return $this->app->runningUnitTests() || LinkedInPilot::configured();
    }
}
