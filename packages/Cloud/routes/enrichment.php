<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureHostedWorkspaceAccess;
use App\Http\Middleware\EnsureTokenHasAbility;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\SetApiWorkspaceContext;
use App\Http\Middleware\SetCurrentSource;
use Illuminate\Support\Facades\Route;
use Relaticle\Cloud\Enrichment\Http\Controllers\EnrichmentController;

$domain = config('app.api_domain');
Route::group([
    'domain' => $domain,
    'prefix' => $domain ? 'v1/enrichments' : 'api/v1/enrichments',
    'as' => 'enrichments.',
    'middleware' => ['api', ForceJsonResponse::class, 'auth:sanctum,api', SetApiWorkspaceContext::class, 'throttle:api',
        EnsureTokenHasAbility::class.':read,update', SetCurrentSource::class.':api', EnsureHostedWorkspaceAccess::class],
], static function (): void {
    Route::post('/', [EnrichmentController::class, 'store'])->name('store');
    Route::get('{id}', [EnrichmentController::class, 'show'])->name('show');
    Route::post('{id}/run', [EnrichmentController::class, 'run'])->name('run');
    Route::post('{id}/apply', [EnrichmentController::class, 'apply'])->name('apply');
    Route::post('{id}/dismiss', [EnrichmentController::class, 'dismiss'])->name('dismiss');
});
