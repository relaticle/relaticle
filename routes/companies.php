<?php

declare(strict_types=1);

use App\Http\Controllers\CompanyFavoriteController;
use App\Http\Controllers\CompanyFilterOptionController;
use App\Http\Controllers\CompanyLinkController;
use App\Http\Controllers\CompanyTableController;
use App\Http\Controllers\CompanyViewController;
use App\Http\Controllers\CompanyViewCopyController;
use App\Http\Controllers\CompanyViewOrderController;
use Filament\Panel;
use Illuminate\Support\Facades\Route;

/** @var Panel $panel */
Route::prefix('companies')->name('companies-table.')->middleware(array_filter([
    $panel->isEmailVerificationRequired() ? $panel->getEmailVerifiedMiddleware() : null,
    'react.companies',
]))->group(function (): void {
    Route::put('table', [CompanyTableController::class, 'update'])->name('update');
    Route::get('table/options', [CompanyFilterOptionController::class, 'index'])->name('options');
    Route::get('table/{company}/links/{attribute}', [CompanyLinkController::class, 'index'])->name('links');
    Route::put('views/order', [CompanyViewOrderController::class, 'update'])->name('views.order');
    Route::post('views', [CompanyViewController::class, 'store'])->name('views.store');
    Route::put('views/{view}', [CompanyViewController::class, 'update'])->name('views.update');
    Route::delete('views/{view}', [CompanyViewController::class, 'destroy'])->name('views.destroy');
    Route::post('views/{view}/copy', [CompanyViewCopyController::class, 'store'])->name('views.copy');
    Route::put('{company}/favorite', [CompanyFavoriteController::class, 'update'])->name('favorite.update');
    Route::delete('{company}/favorite', [CompanyFavoriteController::class, 'destroy'])->name('favorite.destroy');
});
