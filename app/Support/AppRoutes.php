<?php

declare(strict_types=1);

namespace App\Support;

use App\Http\Middleware\DenySearchIndexing;
use Closure;
use Illuminate\Support\Facades\Route;

/**
 * Where the app lives: on a domain of its own, or below a path of the website.
 */
final readonly class AppRoutes
{
    public static function load(Closure|string $routes): void
    {
        $app = Route::middleware(['web', DenySearchIndexing::class])->name('app.');
        $domain = config('app.app_panel_domain');

        filled($domain) ? $app->domain($domain) : $app->prefix(config()->string('app.app_panel_path'));

        $app->group($routes);
    }

    public static function inWorkspace(Closure|string $routes): void
    {
        Route::prefix('{workspace:slug}')->middleware('workspace')->group($routes);
    }
}
