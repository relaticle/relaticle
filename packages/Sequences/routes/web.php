<?php

declare(strict_types=1);

use App\Http\Middleware\SetUserLocale;
use Illuminate\Support\Facades\Route;
use Relaticle\Sequences\Http\Controllers\UnsubscribeController;

// No session and no CSRF check: a mail client's one-click POST carries neither, and the token is the authority.
Route::middleware(['no-referrer', SetUserLocale::class])->group(static function (): void {
    Route::get('/sequences/unsubscribe/{token}', [UnsubscribeController::class, 'show'])
        ->middleware('throttle:sequences-unsubscribe-view')->name('sequences.unsubscribe.show');
    Route::post('/sequences/unsubscribe/{token}', [UnsubscribeController::class, 'store'])
        ->middleware('throttle:sequences-unsubscribe-confirm')->name('sequences.unsubscribe.store');
});
