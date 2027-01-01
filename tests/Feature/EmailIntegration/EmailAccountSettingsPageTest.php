<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Http\Controllers\MailboxController;
use Relaticle\EmailIntegration\Http\Controllers\SignatureController;
use Relaticle\EmailIntegration\Http\Presenters\MailboxCard;
use Relaticle\EmailIntegration\Http\Requests\MailboxSettingsRequest;
use Relaticle\EmailIntegration\Http\ViewModels\MailboxViewModel;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailSignature;
use Relaticle\EmailIntegration\Services\PrivacyService;
use Relaticle\EmailIntegration\Support\SharingTierChangeConfirmation;

mutates(MailboxController::class, MailboxViewModel::class, MailboxCard::class, MailboxSettingsRequest::class, PrivacyService::class, SignatureController::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    $this->frame = "/app/{$this->workspace->slug}/frame";
    $this->settings = ['sync_inbox' => true, 'sync_sent' => true, 'hourly_send_limit' => null, 'daily_send_limit' => null];

    $this->account = settingsMailbox($this->user, $this->workspace);
});

function saveMailbox(ConnectedAccount $mailbox, array $values): TestResponse
{
    return test()->putJson(test()->frame."/mailboxes/{$mailbox->getKey()}", [...test()->settings, ...$values]);
}

function mailboxPage(ConnectedAccount $mailbox): TestResponse
{
    return test()->get(route('app.workspace.email.account', ['workspace' => $mailbox->workspace_id === test()->workspace->id ? test()->workspace : $mailbox->workspace, 'account' => $mailbox->getKey()]));
}

it('shows the level of the mailbox, or the level of the workspace it inherits', function (?EmailPrivacyTier $own, EmailPrivacyTier $shown): void {
    $this->workspace->update(['default_email_sharing_tier' => EmailPrivacyTier::SUBJECT]);
    $this->account->forceFill(['sharing_tier' => $own])->save();

    mailboxPage($this->account)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('settings.sharing_tier', $shown->value)
        ->where('levels', fn (Collection $levels): bool => $levels->pluck('value')->all() === array_column(EmailPrivacyTier::cases(), 'value')));
})->with([
    'its own level' => [EmailPrivacyTier::FULL, EmailPrivacyTier::FULL],
    'the level of the workspace' => [null, EmailPrivacyTier::SUBJECT],
]);

it('opens the settings of a mailbox while billing is on', function (): void {
    withHostedBilling();

    $this->workspace->forceFill(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(7)])->save();

    mailboxPage($this->account)->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('EmailSettings/Mailbox'));
});

it('saves the level on this mailbox and leaves the other mailbox of the owner alone', function (): void {
    $other = settingsMailbox($this->user, $this->workspace, ['email_address' => 'second@northwind.test']);

    saveMailbox($this->account, ['sharing_tier' => 'subject', 'is_confirmed' => true])->assertOk();

    expect($this->account->fresh()->sharing_tier)->toBe(EmailPrivacyTier::SUBJECT)
        ->and($other->fresh()->sharing_tier)->toBeNull();
});

it('lets a plain member set the level of their own mailbox', function (): void {
    $member = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $mailbox = settingsMailbox($member, $this->workspace);
    $this->actingAs($member);

    mailboxPage($mailbox)->assertOk();
    saveMailbox($mailbox, ['sharing_tier' => 'full', 'is_confirmed' => true, 'phrase' => SharingTierChangeConfirmation::phrase()])->assertOk();

    expect($mailbox->fresh()->sharing_tier)->toBe(EmailPrivacyTier::FULL);
});

it('stamps the new level on the synced mail of this mailbox and keeps mail whose level was set by hand', function (): void {
    $email = Email::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->user->id, 'connected_account_id' => $this->account->getKey(), 'privacy_tier' => EmailPrivacyTier::METADATA_ONLY, 'privacy_tier_customized' => false]);
    $customized = Email::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->user->id, 'connected_account_id' => $this->account->getKey(), 'privacy_tier' => EmailPrivacyTier::PRIVATE, 'privacy_tier_customized' => true]);

    saveMailbox($this->account, ['sharing_tier' => 'full', 'is_confirmed' => true, 'phrase' => SharingTierChangeConfirmation::phrase()])->assertOk();

    expect($email->fresh()->privacy_tier)->toBe(EmailPrivacyTier::FULL)
        ->and($customized->fresh()->privacy_tier)->toBe(EmailPrivacyTier::PRIVATE);
});

it('changes no mail of the member in another workspace', function (): void {
    $elsewhere = Workspace::factory()->create(['user_id' => $this->user->getKey(), 'default_email_sharing_tier' => EmailPrivacyTier::METADATA_ONLY]);
    $this->user->workspaces()->attach($elsewhere, ['role' => 'admin']);
    $elsewhereEmail = Email::factory()->create(['workspace_id' => $elsewhere->getKey(), 'user_id' => $this->user->id, 'connected_account_id' => settingsMailbox($this->user, $elsewhere)->getKey(), 'privacy_tier' => EmailPrivacyTier::METADATA_ONLY, 'privacy_tier_customized' => false]);

    saveMailbox($this->account, ['sharing_tier' => 'private', 'is_confirmed' => true])->assertOk();

    expect($this->account->fresh()->sharing_tier)->toBe(EmailPrivacyTier::PRIVATE)
        ->and($elsewhereEmail->fresh()->privacy_tier)->toBe(EmailPrivacyTier::METADATA_ONLY);
});

it('words the question before a level change for this mailbox', function (): void {
    mailboxPage($this->account)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('confirmation.levels.subject.description', __('email/privacy-settings.sharing_confirmation.mailbox_description', ['tier' => EmailPrivacyTier::SUBJECT->getLabel()]))
        ->where('confirmation.levels.full.asksForPhrase', true)
        ->where('confirmation.levels.subject.asksForPhrase', false));
});

it('stamps a new signature with the workspace and the owner of the mailbox', function (): void {
    $this->postJson("{$this->frame}/signatures", ['mailbox' => $this->account->getKey(), 'name' => 'Brand new', 'content_html' => '<p>Cheers</p>', 'is_default' => true])->assertOk();

    expect(EmailSignature::query()->sole()->only(['connected_account_id', 'workspace_id', 'user_id', 'name', 'is_default']))->toBe([
        'connected_account_id' => $this->account->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'user_id' => $this->user->getKey(),
        'name' => 'Brand new',
        'is_default' => true,
    ]);
});

it('counts the emails that came in while the size of the mailbox is unknown', function (): void {
    $this->account->update(['sync_cursor' => null, 'initial_sync_imported' => 57, 'initial_sync_estimated' => 100]);

    mailboxPage($this->account)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('mailbox.isSyncing', true)
        ->where('mailbox.progress.text', trans_choice('filament/pages/email-accounts.importing_count', 57, ['count' => 57])));
});
