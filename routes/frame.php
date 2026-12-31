<?php

declare(strict_types=1);

use App\Features\EmailIntegration;
use App\Web\Chats\Controllers\ChatListController;
use App\Web\Chats\Controllers\ChatPanelController;
use App\Web\Favorites\Controllers\FavoriteController;
use App\Web\Favorites\Controllers\FavoriteFolderController;
use App\Web\Inbox\Controllers\InboxController;
use App\Web\Inbox\Controllers\InboxNotificationController;
use App\Web\Inbox\Controllers\InboxRequestController;
use App\Web\Onboarding\Controllers\GuideController;
use App\Web\Onboarding\Controllers\SampleDataController;
use App\Web\Search\Controllers\SearchController;
use App\Web\Workspaces\Controllers\PendingInvitationController;
use App\Web\Workspaces\Controllers\WorkspaceDeletionController;
use App\Web\Workspaces\Controllers\WorkspaceInvitationController;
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
use Relaticle\EmailIntegration\Http\Controllers\EmailAccessRequestController;
use Relaticle\EmailIntegration\Http\Controllers\EmailController;
use Relaticle\EmailIntegration\Http\Controllers\EmailDraftController;
use Relaticle\EmailIntegration\Http\Controllers\EmailSharingController;
use Relaticle\EmailIntegration\Http\Controllers\EmailSummaryController;
use Relaticle\EmailIntegration\Http\Controllers\InboxEmailController;
use Relaticle\EmailIntegration\Http\Controllers\MailboxImportRetryController;
use Relaticle\EmailIntegration\Http\Controllers\MeetingController;
use Relaticle\EmailIntegration\Http\Controllers\MeetingDayController;
use Relaticle\EmailIntegration\Http\Controllers\MeetingLinkController;
use Relaticle\EmailIntegration\Http\Controllers\MeetingResponseController;
use Relaticle\EmailIntegration\Http\Controllers\OutboxController;
use Relaticle\EmailIntegration\Http\Controllers\OutboxRetryController;

/** @var Panel $panel */
Route::prefix('frame')->name('frame.')->middleware(array_filter([
    $panel->isEmailVerificationRequired() ? $panel->getEmailVerifiedMiddleware() : null,
    'react.pages',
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

    Route::delete('guide', [GuideController::class, 'destroy'])->name('guide.destroy');
    Route::delete('sample-data', [SampleDataController::class, 'destroy'])->name('sample-data.destroy');
    Route::get('invitations/create', [WorkspaceInvitationController::class, 'create'])->name('invitations.create');
    Route::post('invitations', [WorkspaceInvitationController::class, 'store'])->name('invitations.store');
    Route::put('pending-invitations/{invitation}', [PendingInvitationController::class, 'update'])->name('pending-invitations.update');
    Route::delete('pending-invitations/{invitation}', [PendingInvitationController::class, 'destroy'])->name('pending-invitations.destroy');
    Route::delete('deletion', [WorkspaceDeletionController::class, 'destroy'])->name('deletion.destroy');

    Route::middleware(EnsureFeaturesAreActive::using(EmailIntegration::class))->group(function (): void {
        Route::get('inbox-emails/{about}/{id}', [InboxEmailController::class, 'show'])->name('inbox-emails.show')->whereIn('about', ['email', 'request', 'access']);
        Route::delete('email-drafts', [EmailDraftController::class, 'destroy'])->name('email-drafts.destroy');
        Route::delete('outbox', [OutboxController::class, 'destroy'])->name('outbox.destroy');
        Route::put('outbox/{email}', [OutboxController::class, 'update'])->name('outbox.update');
        Route::post('outbox/{email}/retry', [OutboxRetryController::class, 'store'])->name('outbox.retry');
        Route::post('mailboxes/{account}/retry', [MailboxImportRetryController::class, 'store'])->name('mailboxes.retry');
        Route::get('emails/{email}', [EmailController::class, 'show'])->name('emails.show');
        Route::get('emails/{email}/sharing', [EmailSharingController::class, 'edit'])->name('emails.sharing.edit');
        Route::put('emails/{email}/sharing', [EmailSharingController::class, 'update'])->name('emails.sharing.update');
        Route::post('emails/{email}/summary', [EmailSummaryController::class, 'store'])->name('emails.summary');
        Route::post('emails/{email}/requests', [EmailAccessRequestController::class, 'store'])->name('emails.requests.store');
        Route::put('emails/{email}/requests/{accessRequest}', [EmailAccessRequestController::class, 'update'])->name('emails.requests.update');
        Route::get('meetings', [MeetingDayController::class, 'show'])->name('meetings.day');
        Route::get('meetings/{meeting}', [MeetingController::class, 'show'])->name('meetings.show');
        Route::put('meetings/{meeting}/answer', [MeetingResponseController::class, 'update'])->name('meetings.answer');
        Route::post('meetings/{meeting}/links', [MeetingLinkController::class, 'store'])->name('meetings.link');
        Route::delete('meetings/{meeting}/links', [MeetingLinkController::class, 'destroy'])->name('meetings.unlink');
    });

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
        Route::delete('templates', [ComposerTemplateController::class, 'destroy'])->name('templates.destroy');
        Route::get('templates/{template}', [ComposerTemplateController::class, 'edit'])->name('templates.edit');
        Route::put('templates/{template}', [ComposerTemplateController::class, 'update'])->name('templates.update');
        Route::post('templates/{template}/text', ComposerTemplateTextController::class)->name('templates.text');
        Route::post('signatures', [ComposerSignatureController::class, 'store'])->name('signatures.store');
    });
});
