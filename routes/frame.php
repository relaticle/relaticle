<?php

declare(strict_types=1);

use App\Features\AccountDeletion;
use App\Features\EmailIntegration;
use App\Web\Account\Controllers\AccessTokenController;
use App\Web\Account\Controllers\AccountController;
use App\Web\Account\Controllers\BrowserSessionController;
use App\Web\Account\Controllers\ConnectedAppController;
use App\Web\Account\Controllers\EmailChangeController;
use App\Web\Account\Controllers\IdentityCheckController;
use App\Web\Account\Controllers\NotificationPreferenceController;
use App\Web\Account\Controllers\PasskeyController;
use App\Web\Account\Controllers\PasswordController;
use App\Web\Account\Controllers\ProfileController;
use App\Web\Account\Controllers\ProfilePhotoController;
use App\Web\Account\Controllers\RecoveryCodeController;
use App\Web\Account\Controllers\SocialAccountController;
use App\Web\Account\Controllers\TwoFactorController;
use App\Web\Attributes\Controllers\AttributeActivationController;
use App\Web\Attributes\Controllers\AttributeController;
use App\Web\Attributes\Controllers\AttributeHolderController;
use App\Web\Attributes\Controllers\AttributeOrderController;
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
use App\Web\Workspaces\Controllers\ActivityController;
use App\Web\Workspaces\Controllers\MemberController;
use App\Web\Workspaces\Controllers\PendingInvitationController;
use App\Web\Workspaces\Controllers\WorkspaceAssistantController;
use App\Web\Workspaces\Controllers\WorkspaceController;
use App\Web\Workspaces\Controllers\WorkspaceDeletionController;
use App\Web\Workspaces\Controllers\WorkspaceInvitationController;
use App\Web\Workspaces\Controllers\WorkspaceLogoController;
use App\Web\Workspaces\Controllers\WorkspaceMembershipController;
use App\Web\Workspaces\Controllers\WorkspaceSlugController;
use Filament\Panel;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Middleware\EnsureFeaturesAreActive;
use Relaticle\Chat\Http\Controllers\AssistantSettingsController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerDraftController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerImageController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerRecipientController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerReplyController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerSendController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerSignatureController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerTemplateController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerTemplateTextController;
use Relaticle\EmailIntegration\Http\Controllers\DefaultMailboxController;
use Relaticle\EmailIntegration\Http\Controllers\EmailAccessRequestController;
use Relaticle\EmailIntegration\Http\Controllers\EmailController;
use Relaticle\EmailIntegration\Http\Controllers\EmailDraftController;
use Relaticle\EmailIntegration\Http\Controllers\EmailPrivacyController;
use Relaticle\EmailIntegration\Http\Controllers\EmailSharingController;
use Relaticle\EmailIntegration\Http\Controllers\EmailSummaryController;
use Relaticle\EmailIntegration\Http\Controllers\EmailVisibilityController;
use Relaticle\EmailIntegration\Http\Controllers\InboxEmailController;
use Relaticle\EmailIntegration\Http\Controllers\MailboxBlocklistController;
use Relaticle\EmailIntegration\Http\Controllers\MailboxController;
use Relaticle\EmailIntegration\Http\Controllers\MailboxImportRetryController;
use Relaticle\EmailIntegration\Http\Controllers\MeetingController;
use Relaticle\EmailIntegration\Http\Controllers\MeetingDayController;
use Relaticle\EmailIntegration\Http\Controllers\MeetingLinkController;
use Relaticle\EmailIntegration\Http\Controllers\MeetingResponseController;
use Relaticle\EmailIntegration\Http\Controllers\OutboxController;
use Relaticle\EmailIntegration\Http\Controllers\OutboxRetryController;
use Relaticle\EmailIntegration\Http\Controllers\SignatureController;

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

    require base_path('packages/ImportWizard/routes/frame.php');

    Route::delete('guide', [GuideController::class, 'destroy'])->name('guide.destroy');
    Route::delete('sample-data', [SampleDataController::class, 'destroy'])->name('sample-data.destroy');
    Route::get('invitations/create', [WorkspaceInvitationController::class, 'create'])->name('invitations.create');
    Route::post('invitations', [WorkspaceInvitationController::class, 'store'])->name('invitations.store');
    Route::put('invitations/{invitation}', [WorkspaceInvitationController::class, 'update'])->name('invitations.update');
    Route::delete('invitations/{invitation}', [WorkspaceInvitationController::class, 'destroy'])->name('invitations.destroy');
    Route::put('pending-invitations/{invitation}', [PendingInvitationController::class, 'update'])->name('pending-invitations.update');
    Route::delete('pending-invitations/{invitation}', [PendingInvitationController::class, 'destroy'])->name('pending-invitations.destroy');
    Route::post('deletion', [WorkspaceDeletionController::class, 'store'])->name('deletion.store');
    Route::delete('deletion', [WorkspaceDeletionController::class, 'destroy'])->name('deletion.destroy');

    Route::prefix('workspace')->name('workspace.')->group(function (): void {
        Route::put('/', [WorkspaceController::class, 'update'])->middleware('throttle:5,1,workspace-name')->name('update');
        Route::get('slug', [WorkspaceSlugController::class, 'show'])->name('slug.show');
        Route::put('logo', [WorkspaceLogoController::class, 'update'])->middleware('throttle:5,1,workspace-logo')->name('logo.update');
        Route::put('assistant', [WorkspaceAssistantController::class, 'update'])->middleware('throttle:5,1,workspace-assistant')->name('assistant.update');
        Route::delete('membership', [WorkspaceMembershipController::class, 'destroy'])->name('membership.destroy');
        Route::put('members/{member}', [MemberController::class, 'update'])->name('members.update');
        Route::delete('members/{member}', [MemberController::class, 'destroy'])->name('members.destroy');
        Route::get('activity/{activity}', [ActivityController::class, 'show'])->whereNumber('activity')->name('activity.show');
        Route::get('attributes/{entity}/new', [AttributeController::class, 'create'])->name('attributes.create');
        Route::post('attributes/{entity}', [AttributeController::class, 'store'])->name('attributes.store');
        Route::put('attributes/{entity}/order', [AttributeOrderController::class, 'update'])->name('attributes.order.update');
        Route::get('attributes/{attribute}/edit', [AttributeController::class, 'edit'])->name('attributes.edit');
        Route::put('attributes/{attribute}', [AttributeController::class, 'update'])->name('attributes.update');
        Route::delete('attributes/{attribute}', [AttributeController::class, 'destroy'])->name('attributes.destroy');
        Route::get('attributes/{attribute}/holders', [AttributeHolderController::class, 'index'])->name('attributes.holders.index');
        Route::post('attributes/{attribute}/activation', [AttributeActivationController::class, 'store'])->name('attributes.activation.store');
        Route::delete('attributes/{attribute}/activation', [AttributeActivationController::class, 'destroy'])->name('attributes.activation.destroy');
    });

    Route::prefix('account')->name('account.')->group(function (): void {
        Route::post('identity', [IdentityCheckController::class, 'store'])->name('identity.store');
        Route::put('profile', [ProfileController::class, 'update'])->middleware('throttle:5,1,account-profile')->name('profile.update');
        Route::delete('photo', [ProfilePhotoController::class, 'destroy'])->name('photo.destroy');
        Route::post('email', [EmailChangeController::class, 'store'])->name('email.store');
        Route::delete('/', [AccountController::class, 'destroy'])->middleware(EnsureFeaturesAreActive::using(AccountDeletion::class))->name('destroy');
        // One save asks twice: the first answer checks the password, the second comes after the proof of identity.
        Route::put('password', [PasswordController::class, 'update'])->middleware('throttle:10,1,account-password')->name('password.update');
        Route::put('passkeys/{key}', [PasskeyController::class, 'update'])->whereNumber('key')->name('passkeys.update');
        Route::delete('passkeys/{key}', [PasskeyController::class, 'destroy'])->whereNumber('key')->name('passkeys.destroy');
        Route::post('two-factor', [TwoFactorController::class, 'store'])->name('two-factor.store');
        Route::put('two-factor', [TwoFactorController::class, 'update'])->name('two-factor.update');
        Route::delete('two-factor', [TwoFactorController::class, 'destroy'])->name('two-factor.destroy');
        Route::get('recovery-codes', [RecoveryCodeController::class, 'index'])->name('recovery-codes.index');
        Route::post('recovery-codes', [RecoveryCodeController::class, 'store'])->name('recovery-codes.store');
        Route::delete('sign-in-accounts/{account}', [SocialAccountController::class, 'destroy'])->name('sign-in-accounts.destroy');
        Route::delete('sessions', [BrowserSessionController::class, 'destroy'])->name('sessions.destroy');
        Route::put('notifications', [NotificationPreferenceController::class, 'update'])->name('notifications.update');
        Route::put('assistant', [AssistantSettingsController::class, 'update'])->name('assistant.update');
        Route::post('tokens', [AccessTokenController::class, 'store'])->middleware('throttle:5,1,account-tokens')->name('tokens.store');
        Route::put('tokens/{token}', [AccessTokenController::class, 'update'])->whereNumber('token')->name('tokens.update');
        Route::delete('tokens/{token}', [AccessTokenController::class, 'destroy'])->whereNumber('token')->name('tokens.destroy');
        Route::delete('apps/{app}', [ConnectedAppController::class, 'destroy'])->name('apps.destroy');
    });

    Route::middleware(EnsureFeaturesAreActive::using(EmailIntegration::class))->group(function (): void {
        Route::get('inbox-emails/{about}/{id}', [InboxEmailController::class, 'show'])->name('inbox-emails.show')->whereIn('about', ['email', 'request', 'access']);
        Route::delete('email-drafts', [EmailDraftController::class, 'destroy'])->name('email-drafts.destroy');
        Route::delete('outbox', [OutboxController::class, 'destroy'])->name('outbox.destroy');
        Route::put('outbox/{email}', [OutboxController::class, 'update'])->name('outbox.update');
        Route::post('outbox/{email}/retry', [OutboxRetryController::class, 'store'])->name('outbox.retry');
        Route::put('mailboxes/{account}', [MailboxController::class, 'update'])->name('mailboxes.update');
        Route::delete('mailboxes/{account}', [MailboxController::class, 'destroy'])->name('mailboxes.destroy');
        Route::put('mailboxes/{account}/default', [DefaultMailboxController::class, 'update'])->name('mailboxes.default');
        Route::post('mailboxes/{account}/blocklist', [MailboxBlocklistController::class, 'store'])->name('mailboxes.blocklist.store');
        Route::put('mailboxes/{account}/blocklist/{entry}', [MailboxBlocklistController::class, 'update'])->name('mailboxes.blocklist.update');
        Route::delete('mailboxes/{account}/blocklist/{entry}', [MailboxBlocklistController::class, 'destroy'])->name('mailboxes.blocklist.destroy');
        Route::post('mailboxes/{account}/retry', [MailboxImportRetryController::class, 'store'])->name('mailboxes.retry');
        Route::get('emails/{email}', [EmailController::class, 'show'])->name('emails.show');
        Route::get('emails/{email}/sharing', [EmailSharingController::class, 'edit'])->name('emails.sharing.edit');
        Route::put('emails/{email}/sharing', [EmailSharingController::class, 'update'])->name('emails.sharing.update');
        Route::post('emails/{email}/summary', [EmailSummaryController::class, 'store'])->name('emails.summary');
        Route::post('emails/{email}/requests', [EmailAccessRequestController::class, 'store'])->name('emails.requests.store');
        Route::put('emails/{email}/requests/{accessRequest}', [EmailAccessRequestController::class, 'update'])->name('emails.requests.update');
        Route::delete('emails/{email}/requests/{accessRequest}', [EmailAccessRequestController::class, 'destroy'])->name('emails.requests.destroy');
        Route::post('signatures', [SignatureController::class, 'store'])->name('signatures.store');
        Route::put('signatures/{signature}', [SignatureController::class, 'update'])->name('signatures.update');
        Route::delete('signatures/{signature}', [SignatureController::class, 'destroy'])->name('signatures.destroy');
        Route::put('record-creation', [EmailPrivacyController::class, 'update'])->name('record-creation.update');
        Route::post('email-visibility', [EmailVisibilityController::class, 'store'])->name('email-visibility.store');
        Route::put('email-visibility/{entry}', [EmailVisibilityController::class, 'update'])->name('email-visibility.update');
        Route::delete('email-visibility/{entry}', [EmailVisibilityController::class, 'destroy'])->name('email-visibility.destroy');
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
        Route::post('drafts', [ComposerDraftController::class, 'store'])->middleware('throttle:60,1,composer-drafts')->name('drafts.store');
        Route::delete('drafts/{draft}', [ComposerDraftController::class, 'destroy'])->name('drafts.destroy');
        Route::delete('drafts/{draft}/files/{file}', [ComposerDraftController::class, 'destroyFile'])->name('drafts.files.destroy');
        Route::post('emails', [ComposerSendController::class, 'store'])->name('emails.store');
        Route::delete('emails/{email}', [ComposerSendController::class, 'destroy'])->name('emails.destroy');
        Route::post('images', [ComposerImageController::class, 'store'])->middleware('throttle:60,1,composer-images')->name('images.store');
        Route::post('templates', [ComposerTemplateController::class, 'store'])->name('templates.store');
        Route::delete('templates', [ComposerTemplateController::class, 'destroy'])->name('templates.destroy');
        Route::get('templates/{template}', [ComposerTemplateController::class, 'edit'])->name('templates.edit');
        Route::put('templates/{template}', [ComposerTemplateController::class, 'update'])->name('templates.update');
        Route::post('templates/{template}/text', ComposerTemplateTextController::class)->name('templates.text');
        Route::post('signatures', [ComposerSignatureController::class, 'store'])->name('signatures.store');
    });
});

require base_path('routes/setup.php');
