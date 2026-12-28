<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Http\Controllers\CompanyAttributeController;
use App\Http\Controllers\CompanyExportController;
use App\Http\Controllers\CompanyFavoriteController;
use App\Http\Controllers\CompanyFilterOptionController;
use App\Http\Controllers\CompanyLinkController;
use App\Http\Controllers\CompanyRecordsController;
use App\Http\Controllers\CompanyTableController;
use App\Http\Controllers\CompanyViewController;
use App\Http\Controllers\CompanyViewCopyController;
use App\Http\Controllers\CompanyViewOrderController;
use App\Http\Controllers\RecordFormController;
use App\Http\Controllers\RecordImageController;
use App\Http\Controllers\RecordLinkConflictController;
use App\Http\Controllers\RecordOptionController;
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
    Route::post('records/{change}', [CompanyRecordsController::class, 'update'])->name('records.update')->whereIn('change', CompanyRecordsController::CHANGES);
    Route::post('attributes', [CompanyAttributeController::class, 'store'])->name('attributes.store');
    Route::get('export', [CompanyExportController::class, 'create'])->name('export.create');
    Route::post('export', [CompanyExportController::class, 'store'])->name('export.store');
    Route::post('images', [RecordImageController::class, 'store'])->name('forms.images')->middleware('throttle:60,1');
    Route::get('options', [RecordOptionController::class, 'index'])->name('forms.options');
    Route::get('conflicts/{attribute}', [RecordLinkConflictController::class, 'show'])->name('forms.conflicts');
    Route::get('forms/{entity}', [RecordFormController::class, 'create'])->name('forms.create')->whereIn('entity', CrmEntity::cases());
    Route::post('forms/{entity}', [RecordFormController::class, 'store'])->name('forms.store')->whereIn('entity', CrmEntity::cases());
    Route::get('forms/{entity}/{record}', [RecordFormController::class, 'edit'])->name('forms.edit')->whereIn('entity', CrmEntity::cases());
    Route::put('forms/{entity}/{record}', [RecordFormController::class, 'update'])->name('forms.update')->whereIn('entity', CrmEntity::cases());
    Route::put('{company}/favorite', [CompanyFavoriteController::class, 'update'])->name('favorite.update');
    Route::delete('{company}/favorite', [CompanyFavoriteController::class, 'destroy'])->name('favorite.destroy');
});
