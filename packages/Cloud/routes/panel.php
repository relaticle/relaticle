<?php

declare(strict_types=1);

use Filament\Panel;
use Illuminate\Support\Facades\Route;
use Relaticle\Cloud\Billing\Http\Controllers\SubscriptionCheckoutController;

/** @var Panel $panel */
Route::post('frame/checkout', [SubscriptionCheckoutController::class, 'store'])->name('checkout')->middleware(array_filter([
    $panel->isEmailVerificationRequired() ? $panel->getEmailVerifiedMiddleware() : null,
    'react.companies',
]));
