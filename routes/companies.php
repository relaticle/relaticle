<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Http\Controllers\CompanyActivityController;
use App\Http\Controllers\CompanyAttributeController;
use App\Http\Controllers\CompanyAutofillController;
use App\Http\Controllers\CompanyAutofillSettingController;
use App\Http\Controllers\CompanyExportController;
use App\Http\Controllers\CompanyFavoriteController;
use App\Http\Controllers\CompanyFilterOptionController;
use App\Http\Controllers\CompanyLinkController;
use App\Http\Controllers\CompanyPreviewController;
use App\Http\Controllers\CompanyRecordAutofillController;
use App\Http\Controllers\CompanyRecordsController;
use App\Http\Controllers\CompanyRelatedRecordsController;
use App\Http\Controllers\CompanyTableController;
use App\Http\Controllers\CompanyTaskTickController;
use App\Http\Controllers\CompanyViewController;
use App\Http\Controllers\CompanyViewCopyController;
use App\Http\Controllers\CompanyViewOrderController;
use App\Http\Controllers\RecordFormController;
use App\Http\Controllers\RecordImageController;
use App\Http\Controllers\RecordLinkConflictController;
use App\Http\Controllers\RecordOptionController;
use App\Http\Controllers\RecordValueController;
use App\Services\Companies\RelatedTables;
use Filament\Panel;
use Illuminate\Support\Facades\Route;
use Relaticle\EmailIntegration\Http\Controllers\CompanyEmailAccessRequestController;
use Relaticle\EmailIntegration\Http\Controllers\CompanyEmailController;
use Relaticle\EmailIntegration\Http\Controllers\CompanyEmailSharingController;
use Relaticle\EmailIntegration\Http\Controllers\CompanyEmailSummaryController;
use Relaticle\EmailIntegration\Http\Controllers\CompanyMassSendController;
use Relaticle\EmailIntegration\Http\Controllers\CompanyMeetingController;
use Relaticle\EmailIntegration\Http\Controllers\CompanyMeetingLinkController;
use Relaticle\EmailIntegration\Http\Controllers\CompanyMeetingResponseController;

/** @var Panel $panel */
Route::prefix('companies')->name('companies-table.')->middleware(array_filter([
    $panel->isEmailVerificationRequired() ? $panel->getEmailVerifiedMiddleware() : null,
    'react.companies',
]))->group(function (): void {
    Route::put('table', [CompanyTableController::class, 'update'])->name('update');
    Route::get('table/options', [CompanyFilterOptionController::class, 'index'])->name('options');
    Route::get('table/{company}/preview', [CompanyPreviewController::class, 'show'])->name('preview');
    Route::get('table/{company}/links/{attribute}', [CompanyLinkController::class, 'index'])->name('links');
    Route::put('views/order', [CompanyViewOrderController::class, 'update'])->name('views.order');
    Route::post('views', [CompanyViewController::class, 'store'])->name('views.store');
    Route::put('views/{view}', [CompanyViewController::class, 'update'])->name('views.update');
    Route::delete('views/{view}', [CompanyViewController::class, 'destroy'])->name('views.destroy');
    Route::post('views/{view}/copy', [CompanyViewCopyController::class, 'store'])->name('views.copy');
    Route::post('records/{change}', [CompanyRecordsController::class, 'update'])->name('records.update')->whereIn('change', CompanyRecordsController::CHANGES);
    Route::post('attributes', [CompanyAttributeController::class, 'store'])->name('attributes.store');
    Route::get('autofill', [CompanyAutofillController::class, 'index'])->name('autofill.index');
    Route::post('autofill', [CompanyAutofillController::class, 'store'])->name('autofill.store');
    Route::post('autofill/quote', [CompanyAutofillController::class, 'create'])->name('autofill.create');
    Route::get('autofill/{attribute}/settings', [CompanyAutofillSettingController::class, 'edit'])->name('autofill.settings.edit');
    Route::put('autofill/{attribute}/settings', [CompanyAutofillSettingController::class, 'update'])->name('autofill.settings.update');
    Route::post('mass-send', [CompanyMassSendController::class, 'store'])->name('mass-send.store');
    Route::get('export', [CompanyExportController::class, 'create'])->name('export.create');
    Route::post('export', [CompanyExportController::class, 'store'])->name('export.store');
    Route::post('images', [RecordImageController::class, 'store'])->name('forms.images')->middleware('throttle:60,1');
    Route::get('options', [RecordOptionController::class, 'index'])->name('forms.options');
    Route::get('conflicts/{attribute}', [RecordLinkConflictController::class, 'show'])->name('forms.conflicts');
    Route::get('forms/{entity}', [RecordFormController::class, 'create'])->name('forms.create')->whereIn('entity', CrmEntity::cases());
    Route::post('forms/{entity}', [RecordFormController::class, 'store'])->name('forms.store')->whereIn('entity', CrmEntity::cases());
    Route::get('forms/{entity}/{record}', [RecordFormController::class, 'edit'])->name('forms.edit')->whereIn('entity', CrmEntity::cases());
    Route::put('forms/{entity}/{record}', [RecordFormController::class, 'update'])->name('forms.update')->whereIn('entity', CrmEntity::cases());
    Route::get('values/{record}/{attribute}', [RecordValueController::class, 'show'])->name('values.show');
    Route::put('values/{record}/{attribute}', [RecordValueController::class, 'update'])->name('values.update');
    Route::delete('values/{record}/{attribute}', [RecordValueController::class, 'destroy'])->name('values.destroy');
    Route::get('{company}/autofill', [CompanyRecordAutofillController::class, 'show'])->name('record.autofill.show');
    Route::post('{company}/autofill', [CompanyRecordAutofillController::class, 'store'])->name('record.autofill.store');
    Route::get('{company}/activity', [CompanyActivityController::class, 'index'])->name('activity');
    Route::get('{company}/related/{entity}', [CompanyRelatedRecordsController::class, 'index'])->name('related.index')->whereIn('entity', RelatedTables::ENTITIES);
    Route::post('{company}/related/{entity}/{change}', [CompanyRelatedRecordsController::class, 'update'])->name('related.update')->whereIn('entity', RelatedTables::ENTITIES)->whereIn('change', CompanyRelatedRecordsController::CHANGES);
    Route::post('{company}/tasks/{task}/tick', [CompanyTaskTickController::class, 'store'])->name('tasks.tick');
    Route::delete('{company}/tasks/{task}/tick', [CompanyTaskTickController::class, 'destroy'])->name('tasks.untick');
    Route::get('{company}/emails', [CompanyEmailController::class, 'index'])->name('emails.index');
    Route::get('{company}/emails/{email}', [CompanyEmailController::class, 'show'])->name('emails.show');
    Route::get('{company}/emails/{email}/sharing', [CompanyEmailSharingController::class, 'edit'])->name('emails.sharing.edit');
    Route::put('{company}/emails/{email}/sharing', [CompanyEmailSharingController::class, 'update'])->name('emails.sharing.update');
    Route::post('{company}/emails/{email}/summary', [CompanyEmailSummaryController::class, 'store'])->name('emails.summary');
    Route::post('{company}/emails/{email}/requests', [CompanyEmailAccessRequestController::class, 'store'])->name('emails.requests.store');
    Route::put('{company}/emails/{email}/requests/{accessRequest}', [CompanyEmailAccessRequestController::class, 'update'])->name('emails.requests.update');
    Route::delete('{company}/emails/{email}/requests/{accessRequest}', [CompanyEmailAccessRequestController::class, 'destroy'])->name('emails.requests.destroy');
    Route::get('{company}/meetings', [CompanyMeetingController::class, 'index'])->name('meetings.index');
    Route::get('{company}/meetings/{meeting}', [CompanyMeetingController::class, 'show'])->name('meetings.show');
    Route::put('{company}/meetings/{meeting}/answer', [CompanyMeetingResponseController::class, 'update'])->name('meetings.answer');
    Route::post('{company}/meetings/{meeting}/links', [CompanyMeetingLinkController::class, 'store'])->name('meetings.link');
    Route::delete('{company}/meetings/{meeting}/links', [CompanyMeetingLinkController::class, 'destroy'])->name('meetings.unlink');
    Route::put('{company}/favorite', [CompanyFavoriteController::class, 'update'])->name('favorite.update');
    Route::delete('{company}/favorite', [CompanyFavoriteController::class, 'destroy'])->name('favorite.destroy');
});
