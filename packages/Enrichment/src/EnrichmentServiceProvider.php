<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use Illuminate\Support\ServiceProvider;

final class EnrichmentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/enrichment.php', 'enrichment');
    }
}
