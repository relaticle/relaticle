<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Relaticle\Cloud\SelfHosted\Http\Controllers\UpdateCheckController;

// Outside the web group: self-hosted servers send no session or CSRF token.
Route::post('self-hosted/update-check', UpdateCheckController::class)
    ->middleware('throttle:30,1')
    ->name('self-hosted.update-check');
