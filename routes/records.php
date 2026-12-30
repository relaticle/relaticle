<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Web\Records\Controllers\RecordActivityController;
use App\Web\Records\Controllers\RecordAttributeController;
use App\Web\Records\Controllers\RecordAutofillController;
use App\Web\Records\Controllers\RecordAutofillSettingController;
use App\Web\Records\Controllers\RecordChangeController;
use App\Web\Records\Controllers\RecordExportController;
use App\Web\Records\Controllers\RecordFavoriteController;
use App\Web\Records\Controllers\RecordFilterOptionController;
use App\Web\Records\Controllers\RecordFormController;
use App\Web\Records\Controllers\RecordImageController;
use App\Web\Records\Controllers\RecordLinkConflictController;
use App\Web\Records\Controllers\RecordLinkController;
use App\Web\Records\Controllers\RecordOptionController;
use App\Web\Records\Controllers\RecordPreviewController;
use App\Web\Records\Controllers\RecordTableAutofillController;
use App\Web\Records\Controllers\RecordTableController;
use App\Web\Records\Controllers\RecordTableViewController;
use App\Web\Records\Controllers\RecordTableViewCopyController;
use App\Web\Records\Controllers\RecordTableViewOrderController;
use App\Web\Records\Controllers\RecordTaskTickController;
use App\Web\Records\Controllers\RecordValueController;
use App\Web\Records\Controllers\RelatedRecordController;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RelatedTables;
use Filament\Panel;
use Illuminate\Support\Facades\Route;
use Relaticle\EmailIntegration\Http\Controllers\EmailAccessRequestController;
use Relaticle\EmailIntegration\Http\Controllers\EmailController;
use Relaticle\EmailIntegration\Http\Controllers\EmailSharingController;
use Relaticle\EmailIntegration\Http\Controllers\EmailSummaryController;
use Relaticle\EmailIntegration\Http\Controllers\RecordEmailController;
use Relaticle\EmailIntegration\Http\Controllers\RecordMassSendController;
use Relaticle\EmailIntegration\Http\Controllers\RecordMeetingController;
use Relaticle\EmailIntegration\Http\Controllers\RecordMeetingLinkController;
use Relaticle\EmailIntegration\Http\Controllers\RecordMeetingResponseController;

/** @var Panel $panel */
Route::prefix('{records}')->whereIn('records', RecordPage::cases())->name('records.')->middleware(array_filter([
    $panel->isEmailVerificationRequired() ? $panel->getEmailVerifiedMiddleware() : null,
    'react.pages',
]))->group(function (): void {
    Route::put('table', [RecordTableController::class, 'update'])->name('update');
    Route::get('table/options', [RecordFilterOptionController::class, 'index'])->name('options');
    Route::get('table/{record}/preview', [RecordPreviewController::class, 'show'])->name('preview');
    Route::get('table/{record}/links/{attribute}', [RecordLinkController::class, 'index'])->name('links');
    Route::put('views/order', [RecordTableViewOrderController::class, 'update'])->name('views.order');
    Route::post('views', [RecordTableViewController::class, 'store'])->name('views.store');
    Route::put('views/{view}', [RecordTableViewController::class, 'update'])->name('views.update');
    Route::delete('views/{view}', [RecordTableViewController::class, 'destroy'])->name('views.destroy');
    Route::post('views/{view}/copy', [RecordTableViewCopyController::class, 'store'])->name('views.copy');
    Route::post('records/{change}', [RecordChangeController::class, 'update'])->name('records.update')->whereIn('change', RecordChangeController::CHANGES);
    Route::post('attributes', [RecordAttributeController::class, 'store'])->name('attributes.store');
    Route::get('autofill', [RecordTableAutofillController::class, 'index'])->name('autofill.index');
    Route::post('autofill', [RecordTableAutofillController::class, 'store'])->name('autofill.store');
    Route::post('autofill/quote', [RecordTableAutofillController::class, 'create'])->name('autofill.create');
    Route::get('autofill/{attribute}/settings', [RecordAutofillSettingController::class, 'edit'])->name('autofill.settings.edit');
    Route::put('autofill/{attribute}/settings', [RecordAutofillSettingController::class, 'update'])->name('autofill.settings.update');
    Route::post('mass-send', [RecordMassSendController::class, 'store'])->name('mass-send.store');
    Route::get('export', [RecordExportController::class, 'create'])->name('export.create');
    Route::post('export', [RecordExportController::class, 'store'])->name('export.store');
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
    Route::get('{record}/autofill', [RecordAutofillController::class, 'show'])->name('record.autofill.show');
    Route::post('{record}/autofill', [RecordAutofillController::class, 'store'])->name('record.autofill.store');
    Route::get('{record}/activity', [RecordActivityController::class, 'index'])->name('activity');
    Route::get('{record}/related/{entity}', [RelatedRecordController::class, 'index'])->name('related.index')->whereIn('entity', RelatedTables::ENTITIES);
    Route::post('{record}/related/{entity}/{change}', [RelatedRecordController::class, 'update'])->name('related.update')->whereIn('entity', RelatedTables::ENTITIES)->whereIn('change', RelatedRecordController::CHANGES);
    Route::post('{record}/tasks/{task}/tick', [RecordTaskTickController::class, 'store'])->name('tasks.tick');
    Route::delete('{record}/tasks/{task}/tick', [RecordTaskTickController::class, 'destroy'])->name('tasks.untick');
    Route::get('{record}/emails', [RecordEmailController::class, 'index'])->name('emails.index');
    Route::get('{record}/emails/{email}', [EmailController::class, 'show'])->name('emails.show');
    Route::get('{record}/emails/{email}/sharing', [EmailSharingController::class, 'edit'])->name('emails.sharing.edit');
    Route::put('{record}/emails/{email}/sharing', [EmailSharingController::class, 'update'])->name('emails.sharing.update');
    Route::post('{record}/emails/{email}/summary', [EmailSummaryController::class, 'store'])->name('emails.summary');
    Route::post('{record}/emails/{email}/requests', [EmailAccessRequestController::class, 'store'])->name('emails.requests.store');
    Route::put('{record}/emails/{email}/requests/{accessRequest}', [EmailAccessRequestController::class, 'update'])->name('emails.requests.update');
    Route::delete('{record}/emails/{email}/requests/{accessRequest}', [EmailAccessRequestController::class, 'destroy'])->name('emails.requests.destroy');
    Route::get('{record}/meetings', [RecordMeetingController::class, 'index'])->name('meetings.index');
    Route::get('{record}/meetings/{meeting}', [RecordMeetingController::class, 'show'])->name('meetings.show');
    Route::put('{record}/meetings/{meeting}/answer', [RecordMeetingResponseController::class, 'update'])->name('meetings.answer');
    Route::post('{record}/meetings/{meeting}/links', [RecordMeetingLinkController::class, 'store'])->name('meetings.link');
    Route::delete('{record}/meetings/{meeting}/links', [RecordMeetingLinkController::class, 'destroy'])->name('meetings.unlink');
    Route::put('{record}/favorite', [RecordFavoriteController::class, 'update'])->name('favorite.update');
    Route::delete('{record}/favorite', [RecordFavoriteController::class, 'destroy'])->name('favorite.destroy');
});
