<?php

declare(strict_types=1);

use App\Features\EmailIntegration;
use App\Http\Controllers\SyncUserTimezoneController;
use App\Http\Middleware\CheckScheduledDeletion;
use App\Support\AppRoutes;
use App\Web\Account\Controllers\AccessTokenController;
use App\Web\Account\Controllers\AppearanceController;
use App\Web\Account\Controllers\NotificationPreferenceController;
use App\Web\Account\Controllers\ProfileController;
use App\Web\Account\Controllers\SecurityController;
use App\Web\Attributes\Controllers\AttributeController;
use App\Web\Auth\Controllers\AccountDeletionController;
use App\Web\Auth\Controllers\EmailChangeController;
use App\Web\Auth\Controllers\EmailVerificationController;
use App\Web\Auth\Controllers\NewPasswordController;
use App\Web\Auth\Controllers\PasswordResetLinkController;
use App\Web\Auth\Controllers\SignInController;
use App\Web\Auth\Controllers\SignInMethodController;
use App\Web\Auth\Controllers\SignUpController;
use App\Web\Boards\Controllers\BoardPageController;
use App\Web\Chats\Controllers\ChatPageController;
use App\Web\Frame\Controllers\PageErrorController;
use App\Web\Home\Controllers\EntranceController;
use App\Web\Home\Controllers\HomeController;
use App\Web\Notes\Controllers\NoteCardsController;
use App\Web\Onboarding\Controllers\WorkspaceCheckController;
use App\Web\Onboarding\Controllers\WorkspaceController as NewWorkspaceController;
use App\Web\Onboarding\Controllers\WorkspacePreviewController;
use App\Web\Onboarding\Controllers\WorkspaceSetupController;
use App\Web\Records\Controllers\RecordPageController;
use App\Web\Records\Controllers\RecordTypesController;
use App\Web\Records\Enums\RecordPage;
use App\Web\Search\Controllers\SearchPageController;
use App\Web\Settings\Controllers\AllSettingsController;
use App\Web\Workspaces\Controllers\ActivityController;
use App\Web\Workspaces\Controllers\MemberController;
use App\Web\Workspaces\Controllers\PendingInvitationController;
use App\Web\Workspaces\Controllers\WorkspaceController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Middleware\EnsureFeaturesAreActive;
use Relaticle\Chat\Http\Controllers\AssistantSettingsController;
use Relaticle\EmailIntegration\Http\Controllers\EmailAccessRequestController;
use Relaticle\EmailIntegration\Http\Controllers\EmailPageController;
use Relaticle\EmailIntegration\Http\Controllers\EmailPrivacyController;
use Relaticle\EmailIntegration\Http\Controllers\MailboxController;
use Relaticle\EmailIntegration\Http\Controllers\SignatureController;
use Relaticle\ImportWizard\Http\Controllers\ImportController;
use Relaticle\ImportWizard\Http\Controllers\ImportHistoryController;
use Spatie\Honeypot\ProtectAgainstSpam;

Route::get('register', static fn (): RedirectResponse => to_route('app.login'))->name('register');
Route::post('page-errors', [PageErrorController::class, 'store'])->middleware('throttle:20,1,page-errors')->name('page-errors.store');

Route::middleware('react.pages')->group(static function (): void {
    Route::get('login', [SignInController::class, 'index'])->name('login');
    Route::get('password-reset/request', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::get('password-reset/reset', [NewPasswordController::class, 'create'])->middleware('signed')->name('password.reset');
});

Route::middleware('inertia')->group(static function (): void {
    Route::middleware(ProtectAgainstSpam::class)->group(static function (): void {
        Route::post('login/password', [SignInController::class, 'store'])->name('login.store');
        Route::post('login/method', [SignInMethodController::class, 'store'])->name('login.method');
        Route::post('register', [SignUpController::class, 'store'])->name('register.store');
    });

    Route::post('password-reset/request', [PasswordResetLinkController::class, 'store'])->name('password.request.store');
    // The signature covers the address, so nobody asks here whether another one has an account.
    Route::post('password-reset/reset', [NewPasswordController::class, 'store'])->middleware('signed')->name('password.reset.store');
});

Route::middleware(['auth', CheckScheduledDeletion::class])->group(static function (): void {
    Route::post('logout', [SignInController::class, 'destroy'])->name('logout');
    Route::post('timezone', SyncUserTimezoneController::class)->name('timezone');

    Route::prefix('email-verification')->group(static function (): void {
        Route::get('prompt', [EmailVerificationController::class, 'show'])->middleware('react.pages')->name('verification');
        Route::post('prompt', [EmailVerificationController::class, 'store'])->middleware('inertia')->name('verification.store');
        Route::get('verify/{id}/{hash}', [EmailVerificationController::class, 'update'])->middleware(['signed', 'throttle:6,1,email-verification'])->name('verification.verify');
    });

    Route::prefix('email-change-verification/verify/{id}/{email}')->middleware(['signed', 'throttle:6,1,email-change'])->group(static function (): void {
        Route::get('/', [EmailChangeController::class, 'update'])->name('email-change.verify');
        Route::get('block', [EmailChangeController::class, 'destroy'])->name('email-change.block');
    });

    Route::get('scheduled-deletion', [AccountDeletionController::class, 'show'])->middleware('react.pages')->name('scheduled-deletion');
    Route::delete('scheduled-deletion', [AccountDeletionController::class, 'destroy'])->middleware('inertia')->name('scheduled-deletion.destroy');

    // A new member answers an invitation before they have a workspace of their own.
    Route::put('pending-invitations/{invitation}', [PendingInvitationController::class, 'update'])->middleware('inertia')->name('pending-invitations.update');
    Route::delete('pending-invitations/{invitation}', [PendingInvitationController::class, 'destroy'])->middleware('inertia')->name('pending-invitations.destroy');

    Route::middleware('verified:app.verification')->group(static function (): void {
        Route::get('/', EntranceController::class)->name('entrance');
        Route::get('new', [NewWorkspaceController::class, 'create'])->middleware('react.pages')->name('new');

        Route::prefix('new')->name('new.')->middleware('inertia')->group(static function (): void {
            Route::post('/', [NewWorkspaceController::class, 'store'])->name('store');
            Route::post('check', WorkspaceCheckController::class)->name('check');
            Route::get('preview', WorkspacePreviewController::class)->name('preview');
        });
    });
});

// Addresses of older versions, still in bookmarks and mails.
Route::name('moved.')->group(static function (): void {
    Route::get('{workspace}/tasks-board', static fn (string $workspace): RedirectResponse => to_route('app.tasks.board', $workspace, 301))->name('tasks-board');
    Route::get('{workspace}/opportunities-board', static fn (string $workspace): RedirectResponse => to_route('app.opportunities.board', $workspace, 301))->name('opportunities-board');
    Route::get('{workspace}/team/{page?}', static fn (string $workspace, ?string $page = null): RedirectResponse => to_route(rtrim("app.workspace.{$page}", '.'), $workspace, 301))
        ->whereIn('page', ['members', 'activity', 'custom-attributes'])
        ->name('team');
});

AppRoutes::inWorkspace(static function (): void {
    // Ahead of the pages, whose companies/{record} would answer for companies/export.
    Route::middleware('inertia')->group(static function (): void {
        require __DIR__.'/frame.php';
        require __DIR__.'/setup.php';
        require __DIR__.'/records.php';
    });

    Route::middleware('react.pages')->group(static function (): void {
        // On its own domain this address is one free segment, and a fixed one such as /two-factor-challenge wins over it.
        Route::get('/', [HomeController::class, 'index'])->fallback()->name('home');
        Route::get('setup', [WorkspaceSetupController::class, 'show'])->name('setup');
        Route::get('records', [RecordTypesController::class, 'index'])->name('records');
        Route::get('search', [SearchPageController::class, 'show'])->name('search');
        Route::get('chats/{conversationId?}', [ChatPageController::class, 'show'])->name('chats');
        Route::get('import-history', [ImportHistoryController::class, 'index'])->name('import-history');

        foreach (RecordPage::cases() as $records) {
            Route::prefix($records->value)->name("{$records->value}.")->group(static function () use ($records): void {
                Route::get('import', [ImportController::class, 'show'])->name('import')->defaults('records', $records->value);

                if ($records->hasBoard()) {
                    Route::get('board', [BoardPageController::class, 'index'])->name('board')->defaults('records', $records->value);
                }

                if ($records === RecordPage::Notes) {
                    Route::get('/', [NoteCardsController::class, 'index'])->name('index');
                    Route::get('list', [RecordPageController::class, 'index'])->name('list')->defaults('records', $records->value);

                    return;
                }

                Route::get('/', [RecordPageController::class, 'index'])->name('index')->defaults('records', $records->value);

                if (! $records->opensInForm()) {
                    Route::get('{record}', [RecordPageController::class, 'show'])->name('view')->defaults('records', $records->value);
                }
            });
        }

        Route::prefix('settings')->name('settings.')->group(static function (): void {
            Route::get('all', [AllSettingsController::class, 'index'])->name('all');
            Route::get('profile', [ProfileController::class, 'index'])->name('profile');
            Route::get('security', [SecurityController::class, 'index'])->name('security');
            Route::get('notifications', [NotificationPreferenceController::class, 'index'])->name('notifications');
            Route::get('assistant', [AssistantSettingsController::class, 'index'])->name('assistant');
            Route::get('access-tokens', [AccessTokenController::class, 'index'])->name('access-tokens');
            Route::get('appearance', [AppearanceController::class, 'index'])->name('appearance');
        });

        Route::prefix('workspace')->group(static function (): void {
            Route::get('/', [WorkspaceController::class, 'index'])->name('workspace');
            Route::get('members', [MemberController::class, 'index'])->name('workspace.members');
            Route::get('activity', [ActivityController::class, 'index'])->name('workspace.activity');
            Route::get('custom-attributes', [AttributeController::class, 'index'])->name('workspace.custom-attributes');
        });

        Route::middleware(EnsureFeaturesAreActive::using(EmailIntegration::class))->group(static function (): void {
            Route::get('email', [EmailPageController::class, 'index'])->name('email');

            Route::prefix('workspace/email')->group(static function (): void {
                Route::get('/', [MailboxController::class, 'index'])->name('workspace.email');
                Route::get('accounts/{account}', [MailboxController::class, 'edit'])->name('workspace.email.account');
                Route::get('privacy', [EmailPrivacyController::class, 'index'])->name('workspace.email.privacy');
                Route::get('signatures', [SignatureController::class, 'index'])->name('workspace.email.signatures');
                Route::get('access-requests', [EmailAccessRequestController::class, 'index'])->name('workspace.email.access-requests');
            });
        });
    });

    Route::get('settings', static fn (): RedirectResponse => to_route('app.settings.profile'))->name('settings');
});
