<?php

declare(strict_types=1);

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
});
