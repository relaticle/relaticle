<?php

declare(strict_types=1);

use App\Http\Middleware\SetUserLocale;
use Illuminate\Support\Facades\Route;
use Relaticle\Sequences\Data\StepFiles;
use Relaticle\Sequences\Http\Controllers\StepFileController;
use Relaticle\Sequences\Http\Controllers\UnsubscribeController;

// No session and no CSRF check: a mail client's one-click POST carries neither, and the token is the authority.
Route::middleware(['no-referrer', SetUserLocale::class])->group(static function (): void {
    Route::get('/sequences/unsubscribe/{token}', [UnsubscribeController::class, 'show'])
        ->middleware('throttle:sequences-unsubscribe-view')->name('sequences.unsubscribe.show');
    Route::post('/sequences/unsubscribe/{token}', [UnsubscribeController::class, 'store'])
        ->middleware('throttle:sequences-unsubscribe-confirm')->name('sequences.unsubscribe.store');
});

Route::get('/sequences/files/{holder}/{id}/{file}', StepFileController::class)->middleware(['web', 'auth', 'verified', 'no-referrer'])
    ->whereIn('holder', [StepFiles::SEQUENCE, StepFiles::RUN])->whereUlid('id')->where('file', '[0-9a-f]{64}')->name('sequences.file');
