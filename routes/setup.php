<?php

declare(strict_types=1);

use App\Web\Onboarding\Controllers\SetupInvitationController;
use App\Web\Onboarding\Controllers\SetupMailboxController;
use App\Web\Onboarding\Controllers\SetupSharingController;
use App\Web\Onboarding\Controllers\SetupUseCaseController;
use Filament\Panel;
use Illuminate\Support\Facades\Route;

/** @var Panel $panel */
Route::prefix('setup')->name('setup.')->middleware(array_filter([
    $panel->isEmailVerificationRequired() ? $panel->getEmailVerifiedMiddleware() : null,
    'react.pages',
]))->group(function (): void {
    Route::post('mailbox', [SetupMailboxController::class, 'store'])->name('mailbox.store');
    Route::put('mailbox', [SetupMailboxController::class, 'update'])->name('mailbox.update');
    Route::delete('mailbox', [SetupMailboxController::class, 'destroy'])->name('mailbox.destroy');
    Route::put('sharing', [SetupSharingController::class, 'update'])->name('sharing.update');
    Route::put('use-case', [SetupUseCaseController::class, 'update'])->name('use-case.update');
    Route::post('invitations', [SetupInvitationController::class, 'store'])->name('invitations.store');
});
