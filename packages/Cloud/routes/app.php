<?php

declare(strict_types=1);

use App\Features\Billing;
use App\Support\AppRoutes;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Middleware\EnsureFeaturesAreActive;
use Relaticle\Cloud\Billing\Http\Controllers\BillingController;
use Relaticle\Cloud\Billing\Http\Controllers\BillingPortalController;
use Relaticle\Cloud\Billing\Http\Controllers\CancellationController;
use Relaticle\Cloud\Billing\Http\Controllers\CreditPackCheckoutController;
use Relaticle\Cloud\Billing\Http\Controllers\SubscriptionCheckoutController;
use Relaticle\Cloud\Billing\Http\Controllers\TrialController;
use Relaticle\Cloud\Billing\Http\Controllers\TrialExtensionController;
use Relaticle\Cloud\Billing\Http\Middleware\ServePausedBilling;

AppRoutes::inWorkspace(static function (): void {
    Route::get('billing', [BillingController::class, 'index'])->middleware([ServePausedBilling::class, 'react.pages'])->name('billing');

    Route::middleware('inertia')->group(static function (): void {
        Route::post('frame/checkout', [SubscriptionCheckoutController::class, 'store'])->name('checkout');

        Route::prefix('frame/billing')->name('frame.billing.')->middleware(EnsureFeaturesAreActive::using(Billing::class))->group(static function (): void {
            Route::post('portal', [BillingPortalController::class, 'store'])->name('portal.store');
            Route::post('credits', [CreditPackCheckoutController::class, 'store'])->name('credits.store');
            Route::post('trial', [TrialController::class, 'store'])->name('trial.store');
            Route::post('trial-extension', [TrialExtensionController::class, 'store'])->name('trial-extension.store');
            Route::delete('cancellation', [CancellationController::class, 'destroy'])->name('cancellation.destroy');
        });
    });
});
