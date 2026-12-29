<?php

declare(strict_types=1);

use App\Features\EmailIntegration;
use App\Http\Controllers\ChatListController;
use App\Http\Controllers\ChatPanelController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\FavoriteFolderController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\InboxNotificationController;
use App\Http\Controllers\InboxRequestController;
use App\Http\Controllers\SearchController;
use Filament\Panel;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Middleware\EnsureFeaturesAreActive;
use Relaticle\EmailIntegration\Http\Controllers\ComposerController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerDraftController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerImageController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerRecipientController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerReplyController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerSendController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerSignatureController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerTemplateController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerTemplateTextController;

/** @var Panel $panel */
Route::prefix('frame')->name('frame.')->middleware(array_filter([
    $panel->isEmailVerificationRequired() ? $panel->getEmailVerifiedMiddleware() : null,
    'react.companies',
]))->group(function (): void {
    Route::post('folders', [FavoriteFolderController::class, 'store'])->name('folders.store');
    Route::put('folders/{folder}', [FavoriteFolderController::class, 'update'])->name('folders.update');
    Route::delete('folders/{folder}', [FavoriteFolderController::class, 'destroy'])->name('folders.destroy');
    Route::put('favorites/{favorite}', [FavoriteController::class, 'update'])->name('favorites.update');
    Route::delete('favorites/{favorite}', [FavoriteController::class, 'destroy'])->name('favorites.destroy');
    Route::get('search', SearchController::class)->name('search');
    Route::get('chat', ChatPanelController::class)->name('chat');
    Route::get('chats', ChatListController::class)->name('chats');
    Route::get('inbox', [InboxController::class, 'show'])->name('inbox.show');
    Route::put('inbox', [InboxController::class, 'update'])->name('inbox.update');
    Route::put('inbox/{notification}', [InboxNotificationController::class, 'update'])->whereUuid('notification')->name('inbox.notifications.update');
    Route::delete('inbox/{notification}', [InboxNotificationController::class, 'destroy'])->whereUuid('notification')->name('inbox.notifications.destroy');
    Route::put('requests/{kind}/{inboxRequest}', [InboxRequestController::class, 'update'])->name('inbox.requests.update');

    Route::prefix('composer')->name('composer.')->middleware(EnsureFeaturesAreActive::using(EmailIntegration::class))->group(function (): void {
        Route::get('/', [ComposerController::class, 'show'])->name('show');
        Route::post('/', [ComposerController::class, 'store'])->name('store');
        Route::get('replies/{email}', [ComposerReplyController::class, 'show'])->name('replies.show');
        Route::post('replies/{email}', [ComposerReplyController::class, 'store'])->name('replies.store');
        Route::post('recipients', ComposerRecipientController::class)->name('recipients');
        Route::post('drafts', [ComposerDraftController::class, 'store'])->name('drafts.store');
        Route::delete('drafts/{draft}', [ComposerDraftController::class, 'destroy'])->name('drafts.destroy');
        Route::delete('drafts/{draft}/files/{file}', [ComposerDraftController::class, 'destroyFile'])->name('drafts.files.destroy');
        Route::post('emails', [ComposerSendController::class, 'store'])->name('emails.store');
        Route::delete('emails/{email}', [ComposerSendController::class, 'destroy'])->name('emails.destroy');
        Route::post('images', [ComposerImageController::class, 'store'])->name('images.store');
        Route::post('templates', [ComposerTemplateController::class, 'store'])->name('templates.store');
        Route::post('templates/{template}/text', ComposerTemplateTextController::class)->name('templates.text');
        Route::post('signatures', [ComposerSignatureController::class, 'store'])->name('signatures.store');
    });
});
