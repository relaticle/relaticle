<?php

declare(strict_types=1);

use App\Features\Billing;
use Filament\Panel;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Middleware\EnsureFeaturesAreActive;
use Relaticle\Cloud\Billing\Http\Controllers\BillingPortalController;
use Relaticle\Cloud\Billing\Http\Controllers\CancellationController;
use Relaticle\Cloud\Billing\Http\Controllers\CreditPackCheckoutController;
use Relaticle\Cloud\Billing\Http\Controllers\SubscriptionCheckoutController;
use Relaticle\Cloud\Billing\Http\Controllers\TrialController;
use Relaticle\Cloud\Billing\Http\Controllers\TrialExtensionController;

/** @var Panel $panel */
Route::middleware(array_filter([
    $panel->isEmailVerificationRequired() ? $panel->getEmailVerifiedMiddleware() : null,
    'react.pages',
]))->group(function (): void {
    Route::post('frame/checkout', [SubscriptionCheckoutController::class, 'store'])->name('checkout');

    Route::prefix('frame/billing')->name('frame.billing.')->middleware(EnsureFeaturesAreActive::using(Billing::class))->group(function (): void {
        Route::post('portal', [BillingPortalController::class, 'store'])->name('portal.store');
        Route::post('credits', [CreditPackCheckoutController::class, 'store'])->name('credits.store');
        Route::post('trial', [TrialController::class, 'store'])->name('trial.store');
        Route::post('trial-extension', [TrialExtensionController::class, 'store'])->name('trial-extension.store');
        Route::delete('cancellation', [CancellationController::class, 'destroy'])->name('cancellation.destroy');
    });
});
