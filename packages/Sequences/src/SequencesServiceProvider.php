<?php

declare(strict_types=1);

namespace Relaticle\Sequences;

use Illuminate\Support\ServiceProvider;

final class SequencesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'sequences');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'sequences');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }
}
