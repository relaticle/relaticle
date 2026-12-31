<?php

declare(strict_types=1);

use App\Web\Records\Enums\RecordPage;
use Illuminate\Support\Facades\Route;
use Relaticle\ImportWizard\Http\Controllers\ImportController;
use Relaticle\ImportWizard\Http\Controllers\ImportFailureController;
use Relaticle\ImportWizard\Http\Controllers\ImportFileController;
use Relaticle\ImportWizard\Http\Controllers\ImportFormatController;
use Relaticle\ImportWizard\Http\Controllers\ImportMappingController;
use Relaticle\ImportWizard\Http\Controllers\ImportPreviewController;
use Relaticle\ImportWizard\Http\Controllers\ImportReviewController;
use Relaticle\ImportWizard\Http\Controllers\ImportRunController;
use Relaticle\ImportWizard\Http\Controllers\ImportStepController;
use Relaticle\ImportWizard\Http\Controllers\ImportValidationController;
use Relaticle\ImportWizard\Http\Controllers\ImportValueController;

Route::prefix('imports')->name('imports.')->group(function (): void {
    Route::post('{records}', [ImportFileController::class, 'store'])->middleware('throttle:60,1,import-files')->name('store')->whereIn('records', RecordPage::cases());
    Route::delete('{import}', [ImportController::class, 'destroy'])->name('destroy');
    Route::put('{import}/step', [ImportStepController::class, 'update'])->name('step');
    Route::put('{import}/mapping', [ImportMappingController::class, 'update'])->name('mapping');
    Route::get('{import}/review', [ImportReviewController::class, 'show'])->name('review');
    Route::put('{import}/value', [ImportValueController::class, 'update'])->name('value');
    Route::put('{import}/format', [ImportFormatController::class, 'update'])->name('format');
    Route::post('{import}/validation', [ImportValidationController::class, 'store'])->name('validation');
    Route::get('{import}/preview', [ImportPreviewController::class, 'show'])->name('preview');
    Route::get('{import}/run', [ImportRunController::class, 'show'])->name('run.show');
    Route::post('{import}/run', [ImportRunController::class, 'store'])->name('run.store');
    Route::post('{import}/failure', [ImportFailureController::class, 'store'])->name('failure');
});
