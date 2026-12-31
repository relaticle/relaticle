<?php

declare(strict_types=1);

use App\Web\Auth\Controllers\AccountDeletionController;
use App\Web\Auth\Controllers\EmailVerificationController;
use App\Web\Auth\Controllers\NewPasswordController;
use App\Web\Auth\Controllers\PasswordResetLinkController;
use App\Web\Auth\Controllers\SignInController;
use App\Web\Auth\Controllers\SignInMethodController;
use App\Web\Auth\Controllers\SignUpController;
use App\Web\Workspaces\Controllers\PendingInvitationController;
use Filament\Panel;
use Illuminate\Support\Facades\Route;
use Spatie\Honeypot\ProtectAgainstSpam;

/** @var Panel $panel */
Route::middleware('react.pages')->group(function () use ($panel): void {
    Route::middleware(ProtectAgainstSpam::class)->group(function (): void {
        Route::post('login', [SignInController::class, 'store'])->name('auth.login.store');
        Route::post('login/method', [SignInMethodController::class, 'store'])->name('auth.login.method');
        Route::post('register', [SignUpController::class, 'store'])->name('auth.register.store');
    });

    Route::post('password-reset/request', [PasswordResetLinkController::class, 'store'])->name('auth.password-reset.request.store');
    // The signature covers the address, so nobody asks here whether another one has an account.
    Route::post('password-reset/reset', [NewPasswordController::class, 'store'])->middleware('signed')->name('auth.password-reset.reset.store');

    Route::middleware($panel->getAuthMiddleware())->group(function (): void {
        Route::post('email-verification/prompt', [EmailVerificationController::class, 'store'])->name('auth.email-verification.prompt.store');
        Route::delete('scheduled-deletion', [AccountDeletionController::class, 'destroy'])->name('scheduled-deletion.destroy');

        // A new member answers an invitation before they have a workspace of their own.
        Route::put('pending-invitations/{invitation}', [PendingInvitationController::class, 'update'])->name('pending-invitations.update');
        Route::delete('pending-invitations/{invitation}', [PendingInvitationController::class, 'destroy'])->name('pending-invitations.destroy');
    });
});
