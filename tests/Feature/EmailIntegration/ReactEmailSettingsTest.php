<?php

declare(strict_types=1);

use App\Contracts\Billing;
use App\Enums\Plan;
use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Models\User;
use App\Models\Workspace;
use Filament\Facades\Filament;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Actions\AddMailboxBlocklistEntries;
use Relaticle\EmailIntegration\Actions\AddWorkspaceEmailVisibilityEntries;
use Relaticle\EmailIntegration\Actions\DeleteMailboxBlocklistEntry;
use Relaticle\EmailIntegration\Actions\UpdateMailboxBlocklistEntry;
use Relaticle\EmailIntegration\Data\NewAddresses;
use Relaticle\EmailIntegration\Enums\ContactCreationMode;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailVisibilityEnforcement;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccessRequestsPage;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccountSettingsPage;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccountsPage;
use Relaticle\EmailIntegration\Filament\Pages\EmailPrivacySettingsPage;
use Relaticle\EmailIntegration\Filament\Pages\EmailSignaturesPage;
use Relaticle\EmailIntegration\Http\Controllers\DefaultMailboxController;
use Relaticle\EmailIntegration\Http\Controllers\EmailPrivacyController;
use Relaticle\EmailIntegration\Http\Controllers\EmailVisibilityController;
use Relaticle\EmailIntegration\Http\Controllers\MailboxBlocklistController;
use Relaticle\EmailIntegration\Http\Controllers\MailboxController;
use Relaticle\EmailIntegration\Http\Controllers\SignatureController;
use Relaticle\EmailIntegration\Http\Presenters\EmailSettingsFrame;
use Relaticle\EmailIntegration\Http\Presenters\MailboxCard;
use Relaticle\EmailIntegration\Http\Presenters\SignatureCards;
use Relaticle\EmailIntegration\Http\Requests\HiddenAddressesRequest;
use Relaticle\EmailIntegration\Http\Requests\MailboxSettingsRequest;
use Relaticle\EmailIntegration\Http\Requests\SignatureRequest;
use Relaticle\EmailIntegration\Http\ViewModels\EmailPrivacyViewModel;
use Relaticle\EmailIntegration\Http\ViewModels\MailboxesViewModel;
use Relaticle\EmailIntegration\Http\ViewModels\MailboxViewModel;
use Relaticle\EmailIntegration\Http\ViewModels\SignaturesViewModel;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailBlocklist;
use Relaticle\EmailIntegration\Models\EmailSignature;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;

mutates(MailboxController::class, DefaultMailboxController::class, MailboxBlocklistController::class, SignatureController::class, EmailPrivacyController::class, EmailVisibilityController::class, MailboxesViewModel::class, MailboxViewModel::class, SignaturesViewModel::class, EmailPrivacyViewModel::class, EmailSettingsFrame::class, MailboxCard::class, SignatureCards::class, MailboxSettingsRequest::class, HiddenAddressesRequest::class, SignatureRequest::class, NewAddresses::class, AddMailboxBlocklistEntries::class, UpdateMailboxBlocklistEntry::class, DeleteMailboxBlocklistEntry::class, AddWorkspaceEmailVisibilityEntries::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    Http::preventStrayRequests();

    $this->user = User::factory()->withWorkspace()->create(['name' => 'Dana Reed', 'timezone' => 'UTC']);
    $this->workspace = $this->user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->actingAs($this->user);
    Filament::setCurrentPanel('app');
    $this->home = "/app/{$this->workspace->slug}";
    $this->url = "{$this->home}/workspace/email";
    $this->frame = "{$this->home}/frame";
    $this->mailbox = settingsMailbox($this->user, $this->workspace, ['email_address' => 'dana@example.com', 'is_default' => true]);
    $this->settings = ['sharing_tier' => 'metadata_only', 'sync_inbox' => true, 'sync_sent' => true, 'hourly_send_limit' => null, 'daily_send_limit' => null];

    $this->member = function (WorkspaceRole $role = WorkspaceRole::Member): User {
        $member = User::factory()->create(['name' => 'Ben Osei']);
        $this->workspace->users()->attach($member, ['role' => $role->value]);
        $member->switchWorkspace($this->workspace);

        return $member;
    };
});

function settingsMailbox(User $user, Workspace $workspace, array $values = []): ConnectedAccount
{
    return ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['user_id' => $user->getKey(), 'workspace_id' => $workspace->getKey(), ...$values]));
}

function blockedIn(ConnectedAccount $mailbox, string $address): EmailBlocklist
{
    return EmailBlocklist::factory()->email($address)->create(['connected_account_id' => $mailbox->getKey(), 'workspace_id' => $mailbox->workspace_id, 'user_id' => $mailbox->user_id]);
}

it('lists the mailboxes of the member, the default one first', function (): void {
    $elsewhere = User::factory()->withWorkspace()->create();
    settingsMailbox($elsewhere, $elsewhere->currentWorkspace, ['email_address' => 'hidden-stranger@example.com']);
    settingsMailbox($this->user, $elsewhere->currentWorkspace, ['email_address' => 'hidden-elsewhere@example.com']);
    settingsMailbox(($this->member)(), $this->workspace, ['email_address' => 'hidden-teammate@example.com']);
    $this->mailbox->update(['is_default' => false]);
    $second = settingsMailbox($this->user, $this->workspace, ['email_address' => 'sales@example.com', 'is_default' => true]);

    $response = $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('EmailSettings/Mailboxes')
        ->where('mailboxes', fn (Collection $mailboxes): bool => $mailboxes->pluck('isDefault', 'email')->all() === ['sales@example.com' => true, 'dana@example.com' => false])
        ->where('mailboxes.0.urls.settings', EmailAccountSettingsPage::getUrl(['account' => $second->getKey()], tenant: $this->workspace))
        ->where('sections', fn (Collection $sections): bool => $sections->pluck('isActive', 'label')->all() === ['Accounts' => true, 'Email visibility' => false, 'Record creation' => false])
        ->where('limit', null));

    expect($response->getContent())->not->toContain('hidden-');
});

it('says how each mailbox is doing', function (array $values, array $status, bool $isSyncing = false, ?string $progress = null): void {
    $this->mailbox->forceFill(['sync_cursor' => 'cursor', 'last_synced_at' => now()->subHour(), 'history_import_notified_batch_id' => 'told', ...$values])->saveQuietly();

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('mailboxes.0.status', $status)
        ->where('mailboxes.0.isSyncing', $isSyncing)
        ->where('mailboxes.0.progress', fn (?Collection $found): bool => $found?->get('text') === $progress));
})->with([
    'in sync' => [[], ['label' => 'In sync', 'tone' => 'success', 'isFine' => true, 'hint' => 'Synced 1 hour ago']],
    'lost its access' => [['status' => EmailAccountStatus::REAUTH_REQUIRED], ['label' => 'Reconnect needed', 'tone' => 'warning', 'isFine' => false, 'hint' => 'Synced 1 hour ago']],
    'with an error' => [['status' => EmailAccountStatus::ERROR, 'last_error' => 'secret trace'], ['label' => 'Sync issue', 'tone' => 'warning', 'isFine' => false, 'hint' => 'Synced 1 hour ago']],
    'on its first import' => [['sync_cursor' => null, 'last_synced_at' => null, 'initial_sync_estimated' => null, 'initial_sync_imported' => 1214, 'history_import_notified_batch_id' => null], ['label' => 'In sync', 'tone' => 'success', 'isFine' => true, 'hint' => null], true, '1,214 emails'],
]);

it('says that the workspace has no room for one more mailbox', function (): void {
    withHostedBilling();
    $this->workspace->forceFill(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(7)])->save();
    $member = ($this->member)();

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('connect', null)
        ->where('limit', ['message' => 'Free trial account limit reached. Upgrade now to sync more accounts.', 'upgradeUrl' => resolve(Billing::class)->url($this->workspace)]));

    $this->actingAs($member)->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('connect', null)->where('limit.upgradeUrl', null));
});

it('says why the provider connected no mailbox', function (): void {
    $this->withSession(['error' => 'Nothing was connected.'])->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->hasFlash('toast.title', 'Nothing was connected.')->hasFlash('toast.status', 'danger'));
});

it('makes another mailbox the default one and disconnects one', function (): void {
    $second = settingsMailbox($this->user, $this->workspace, ['email_address' => 'sales@example.com', 'provider' => 'azure']);

    $this->putJson("{$this->frame}/mailboxes/{$second->getKey()}/default")->assertOk()->assertJson(['status' => 'success', 'body' => 'sales@example.com is now your default sending account.']);
    expect($second->fresh()->is_default)->toBeTrue()->and($this->mailbox->fresh()->is_default)->toBeFalse();

    $this->deleteJson("{$this->frame}/mailboxes/{$second->getKey()}")->assertOk()->assertJson(['status' => 'success']);
    $this->assertSoftDeleted($second);
    expect($this->mailbox->fresh()->is_default)->toBeTrue();
});

it('shows one mailbox with its own blocklist and signatures', function (): void {
    $second = settingsMailbox($this->user, $this->workspace);
    blockedIn($this->mailbox, 'noise@example.com');
    blockedIn($second, 'hidden-block@example.com');
    EmailSignature::factory()->default()->create(['connected_account_id' => $this->mailbox->getKey(), 'name' => 'Work', 'content_html' => '<p>Dana</p><script>alert(1)</script><img src=x onerror=alert(1)>']);
    EmailSignature::factory()->create(['connected_account_id' => $second->getKey(), 'name' => 'hidden-signature']);

    $response = $this->get("{$this->url}/accounts/{$this->mailbox->getKey()}")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('EmailSettings/Mailbox')
        ->where('settings', [...$this->settings, 'hourly_send_limit' => '', 'daily_send_limit' => ''])
        ->where('blocklist', fn (Collection $rows): bool => $rows->map(fn (array $row): array => Arr::except($row, 'id'))->all() === [['address' => 'noise@example.com', 'type' => 'Email address', 'includesSubdomains' => null, 'addedBy' => 'Dana Reed']])
        ->has('signatures', 1)
        ->where('signatures.0.name', 'Work')
        ->where('signatures.0.html', fn (string $html): bool => str_contains($html, '<p>Dana</p>') && ! str_contains($html, 'alert')));

    expect($response->getContent())->not->toContain('hidden-');
});

it('saves the limits without a question while the level stays', function (): void {
    $this->putJson("{$this->frame}/mailboxes/{$this->mailbox->getKey()}", [...$this->settings, 'sync_sent' => false, 'hourly_send_limit' => '30'])->assertOk()->assertJson(['title' => 'Account settings saved.']);

    expect($this->mailbox->fresh()->only(['sync_inbox', 'sync_sent', 'hourly_send_limit', 'daily_send_limit', 'sharing_tier']))
        ->toBe(['sync_inbox' => true, 'sync_sent' => false, 'hourly_send_limit' => 30, 'daily_send_limit' => null, 'sharing_tier' => null]);

    $this->putJson("{$this->frame}/mailboxes/{$this->mailbox->getKey()}", $this->settings)->assertOk();
    expect($this->mailbox->fresh()->hourly_send_limit)->toBeNull();
});

it('refuses settings no mailbox can have', function (array $wrong, string $field): void {
    $this->putJson("{$this->frame}/mailboxes/{$this->mailbox->getKey()}", [...$this->settings, ...$wrong])->assertJsonValidationErrorFor($field);
})->with([
    [['hourly_send_limit' => 0], 'hourly_send_limit'],
    [['daily_send_limit' => 2_147_483_648], 'daily_send_limit'],
    [['sharing_tier' => 'everyone'], 'sharing_tier'],
    [['sync_inbox' => null], 'sync_inbox'],
]);

it('asks before others see more or less of the emails that are here', function (): void {
    $email = Email::factory()->create(['workspace_id' => $this->workspace->getKey(), 'user_id' => $this->user->getKey(), 'connected_account_id' => $this->mailbox->getKey()]);
    $save = fn (array $change): TestResponse => $this->putJson("{$this->frame}/mailboxes/{$this->mailbox->getKey()}", [...$this->settings, 'hourly_send_limit' => 7, ...$change]);
    $level = fn (): array => [$this->mailbox->fresh()->sharing_tier, $this->mailbox->fresh()->hourly_send_limit, $email->fresh()->privacy_tier];

    $save(['sharing_tier' => 'private'])->assertJsonValidationErrorFor('is_confirmed');
    $save(['sharing_tier' => 'full'])->assertJsonValidationErrorFor('is_confirmed');
    $save(['sharing_tier' => 'full', 'is_confirmed' => true])->assertJsonValidationErrorFor('phrase');
    $save(['sharing_tier' => 'full', 'is_confirmed' => true, 'phrase' => 'i do'])->assertJsonValidationErrorFor('phrase');
    expect($level())->toBe([null, null, EmailPrivacyTier::METADATA_ONLY]);

    $save(['sharing_tier' => 'private', 'is_confirmed' => true])->assertOk();
    expect($level())->toBe([EmailPrivacyTier::PRIVATE, 7, EmailPrivacyTier::PRIVATE]);

    $save([])->assertJsonValidationErrorFor('is_confirmed');
    $save(['sharing_tier' => 'full', 'is_confirmed' => true, 'phrase' => 'I understand'])->assertOk();
    expect($level())->toBe([EmailPrivacyTier::FULL, 7, EmailPrivacyTier::FULL]);
});

it('adds to the blocklist of a mailbox and leaves what is there', function (): void {
    $old = blockedIn($this->mailbox, 'noise@example.com');
    $this->travel(1)->day();
    $path = "{$this->frame}/mailboxes/{$this->mailbox->getKey()}/blocklist";

    $this->postJson($path, ['emails' => ['Noise@example.com', 'New@Example.com'], 'domains' => ['https://Ads.example/offers'], 'include_subdomains' => true])->assertOk()->assertJson(['title' => 'Blocklist updated.']);

    expect($this->mailbox->blocklist()->orderBy('value')->get()->map->only(['value', 'include_subdomains'])->all())->toBe([
        ['value' => 'ads.example', 'include_subdomains' => true],
        ['value' => 'new@example.com', 'include_subdomains' => false],
        ['value' => 'noise@example.com', 'include_subdomains' => false],
    ])->and($old->fresh()->created_at->equalTo($old->created_at))->toBeTrue();

    $domain = $this->mailbox->blocklist()->firstWhere('value', 'ads.example');
    $this->putJson("{$path}/{$domain->getKey()}", ['include_subdomains' => false])->assertOk();
    expect($domain->fresh()->include_subdomains)->toBeFalse();

    $this->deleteJson("{$path}/{$domain->getKey()}")->assertOk();
    expect($this->mailbox->blocklist()->pluck('value')->sort()->values()->all())->toBe(['new@example.com', 'noise@example.com']);
});

it('names the address or domain it cannot read and adds none of them', function (string $path): void {
    $this->postJson("{$this->frame}/".Str::replace('{mailbox}', $this->mailbox->getKey(), $path), ['emails' => ['good@example.com', 'nobody'], 'domains' => ['what']])
        ->assertJsonValidationErrors(['emails.1' => '"nobody"', 'domains.0' => '"what"'])
        ->assertJsonMissingValidationErrors('emails.0');
    $this->postJson("{$this->frame}/".Str::replace('{mailbox}', $this->mailbox->getKey(), $path), [])->assertJsonValidationErrorFor('emails');

    expect(EmailBlocklist::query()->count() + WorkspaceEmailBlocklist::query()->count())->toBe(0);
})->with(['mailboxes/{mailbox}/blocklist', 'email-visibility']);

it('hides contacts in the whole workspace and leaves what is there', function (): void {
    $creator = ($this->member)(WorkspaceRole::Admin);
    $old = WorkspaceEmailBlocklist::factory()->create(['workspace_id' => $this->workspace->getKey(), 'type' => 'domain', 'value' => 'bank.example', 'enforcement_level' => 'blocked', 'include_subdomains' => false, 'created_by' => $creator->getKey()]);
    $this->travel(1)->day();

    $this->postJson("{$this->frame}/email-visibility", ['emails' => ['ceo@example.com'], 'domains' => ['bank.example', 'law.example'], 'include_subdomains' => true])->assertOk();

    $this->get("{$this->url}/privacy")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('EmailSettings/Privacy')
        ->where('title', 'Email visibility')
        ->missing('creation')
        ->where('visibility.rows', fn (Collection $rows): bool => $rows->whereNotNull('id')->map(fn (array $row): array => Arr::except($row, ['id', 'key']))->sortBy('address')->values()->all() === [
            ['address' => 'bank.example', 'includesSubdomains' => false, 'enforcement' => 'blocked', 'updated' => 'Nov 13, 2026', 'addedBy' => 'Ben Osei'],
            ['address' => 'ceo@example.com', 'includesSubdomains' => null, 'enforcement' => 'protected', 'updated' => 'Nov 14, 2026', 'addedBy' => 'Dana Reed'],
            ['address' => 'law.example', 'includesSubdomains' => true, 'enforcement' => 'protected', 'updated' => 'Nov 14, 2026', 'addedBy' => 'Dana Reed'],
        ])
        ->where('visibility.rows.0', fn (Collection $row): bool => $row['id'] === null && $row['addedBy'] === 'System default'));

    $path = "{$this->frame}/email-visibility/{$old->getKey()}";
    $this->putJson($path, ['include_subdomains' => true])->assertOk();
    $this->putJson($path, ['enforcement' => 'protected'])->assertOk()->assertJson(['title' => 'Enforcement level updated.']);
    $this->putJson($path, ['enforcement' => 'open'])->assertJsonValidationErrorFor('enforcement');
    $this->putJson($path)->assertJsonValidationErrorFor('enforcement');
    expect($old->fresh()->only(['include_subdomains', 'enforcement_level']))->toBe(['include_subdomains' => true, 'enforcement_level' => EmailVisibilityEnforcement::Protected]);

    $this->deleteJson($path)->assertOk();
    expect($old->fresh())->toBeNull();
});

it('saves which records email creates', function (): void {
    $save = fn (array $values): TestResponse => $this->putJson("{$this->frame}/record-creation", $values);

    $save(['mode' => 'all', 'creates_companies' => true])->assertOk();
    $this->get("{$this->url}/privacy?tab=record_creation")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('title', 'Record creation')
        ->where('creation', ['mode' => 'all', 'createsCompanies' => true])
        ->missing('visibility'));

    $save(['mode' => 'none', 'creates_companies' => true])->assertOk();
    expect($this->workspace->fresh()->only(['contact_creation_mode', 'auto_create_companies']))->toBe(['contact_creation_mode' => ContactCreationMode::None, 'auto_create_companies' => false]);

    $save(['mode' => 'some', 'creates_companies' => true])->assertJsonValidationErrorFor('mode');
    $save(['mode' => 'all'])->assertJsonValidationErrorFor('creates_companies');
});

it('keeps the rules of the workspace from a member who may not manage its email', function (WorkspaceRole $role): void {
    $entry = WorkspaceEmailBlocklist::factory()->create(['workspace_id' => $this->workspace->getKey(), 'value' => 'hidden-ceo@example.com']);
    $this->actingAs(($this->member)($role));

    $this->get("{$this->url}/privacy")->assertForbidden()->assertDontSee('hidden-ceo');
    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('sections', []));
    $this->postJson("{$this->frame}/email-visibility", ['emails' => ['ceo@example.com']])->assertForbidden();
    $this->putJson("{$this->frame}/email-visibility/{$entry->getKey()}", ['enforcement' => 'blocked'])->assertForbidden();
    $this->putJson("{$this->frame}/email-visibility/{$entry->getKey()}", ['include_subdomains' => true])->assertForbidden();
    $this->deleteJson("{$this->frame}/email-visibility/{$entry->getKey()}")->assertForbidden();
    $this->putJson("{$this->frame}/record-creation", ['mode' => 'none', 'creates_companies' => false])->assertForbidden();

    expect(WorkspaceEmailBlocklist::query()->pluck('value')->all())->toBe(['hidden-ceo@example.com'])
        ->and($entry->fresh()->enforcement_level)->toBe($entry->enforcement_level)
        ->and($this->workspace->fresh()->contact_creation_mode)->toBe($this->workspace->contact_creation_mode);
})->with([WorkspaceRole::Member, WorkspaceRole::Viewer]);

it('writes, changes and deletes a signature', function (): void {
    $second = settingsMailbox($this->user, $this->workspace, ['email_address' => 'sales@example.com']);
    settingsMailbox($this->user, $this->workspace, ['email_address' => 'lost@example.com', 'status' => EmailAccountStatus::REAUTH_REQUIRED]);
    $old = EmailSignature::factory()->default()->create(['connected_account_id' => $second->getKey(), 'name' => 'Old']);

    $this->postJson("{$this->frame}/signatures", ['mailbox' => $second->getKey(), 'name' => 'New', 'content_html' => '<p>Sales</p><script>alert(1)</script>', 'is_default' => true])->assertOk()->assertJson(['title' => 'Signature created.']);
    $signature = EmailSignature::query()->firstWhere('name', 'New');
    expect($signature->content_html)->toContain('Sales')->not->toContain('alert')
        ->and($signature->is_default)->toBeTrue()
        ->and($old->fresh()->is_default)->toBeFalse();

    $this->get("{$this->url}/signatures")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('EmailSettings/Signatures')
        ->where('signatures', fn (Collection $signatures): bool => $signatures->pluck('mailbox', 'name')->all() === ['Old' => 'sales@example.com', 'New' => 'sales@example.com'])
        ->where('mailboxes', fn (Collection $mailboxes): bool => $mailboxes->pluck('value')->all() === [$this->mailbox->getKey(), $second->getKey()]));

    $this->putJson("{$this->frame}/signatures/{$signature->getKey()}", ['mailbox' => $this->mailbox->getKey(), 'name' => 'Newer', 'content_html' => '<p>Team</p>'])->assertOk();
    expect($signature->fresh()->only(['name', 'is_default', 'connected_account_id']))->toBe(['name' => 'Newer', 'is_default' => false, 'connected_account_id' => $second->getKey()]);

    $this->deleteJson("{$this->frame}/signatures/{$signature->getKey()}")->assertOk();
    expect(EmailSignature::query()->pluck('name')->all())->toBe(['Old']);
});

it('says what a signature still needs', function (array $values, string $field): void {
    $this->postJson("{$this->frame}/signatures", ['mailbox' => $this->mailbox->getKey(), 'name' => 'New', 'content_html' => '<p>Hi</p>', ...$values])->assertJsonValidationErrorFor($field);

    expect(EmailSignature::query()->count())->toBe(0);
})->with([
    [['mailbox' => ''], 'mailbox'],
    [['name' => ''], 'name'],
    [['name' => str_repeat('a', EmailSignature::NAME_MAX_LENGTH + 1)], 'name'],
    [['content_html' => ''], 'content_html'],
]);

it('opens and changes nothing of a mailbox that is not the member\'s own here', function (string $whose): void {
    $elsewhere = User::factory()->withWorkspace()->create();
    $mailbox = match ($whose) {
        'a teammate' => settingsMailbox(($this->member)(), $this->workspace, ['email_address' => 'hidden@example.com']),
        'a stranger' => settingsMailbox($elsewhere, $elsewhere->currentWorkspace, ['email_address' => 'hidden@example.com']),
        'the member in another workspace' => settingsMailbox($this->user, $elsewhere->currentWorkspace, ['email_address' => 'hidden@example.com']),
    };
    $blocked = blockedIn($mailbox, 'noise@example.com');
    $signature = EmailSignature::factory()->create(['connected_account_id' => $mailbox->getKey(), 'name' => 'Hidden']);
    $path = "{$this->frame}/mailboxes/{$mailbox->getKey()}";
    $text = ['name' => 'Taken', 'content_html' => '<p>Taken</p>'];

    $this->get("{$this->url}/accounts/{$mailbox->getKey()}")->assertNotFound()->assertDontSee('hidden@example.com');
    $this->get("{$this->url}/signatures")->assertOk()->assertDontSee('hidden@example.com')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->has('signatures', 0));
    $this->putJson($path, $this->settings)->assertNotFound();
    $this->deleteJson($path)->assertNotFound();
    $this->putJson("{$path}/default")->assertNotFound();
    $this->postJson("{$path}/blocklist", ['emails' => ['ceo@example.com']])->assertNotFound();
    $this->putJson("{$path}/blocklist/{$blocked->getKey()}", ['include_subdomains' => true])->assertNotFound();
    $this->deleteJson("{$path}/blocklist/{$blocked->getKey()}")->assertNotFound();
    $this->deleteJson("{$this->frame}/mailboxes/{$this->mailbox->getKey()}/blocklist/{$blocked->getKey()}")->assertNotFound();
    $this->postJson("{$this->frame}/signatures", ['mailbox' => $mailbox->getKey(), ...$text])->assertNotFound();
    $this->putJson("{$this->frame}/signatures/{$signature->getKey()}", $text)->assertNotFound();
    $this->deleteJson("{$this->frame}/signatures/{$signature->getKey()}")->assertNotFound();

    expect($mailbox->fresh()->is_default)->toBeFalse()
        ->and($mailbox->blocklist()->pluck('value')->all())->toBe(['noise@example.com'])
        ->and($signature->fresh()->name)->toBe('Hidden')
        ->and(EmailSignature::query()->count())->toBe(1);
})->with(['a teammate', 'a stranger', 'the member in another workspace']);

it('changes no rule of another workspace', function (): void {
    $elsewhere = User::factory()->withWorkspace()->create();
    $entry = WorkspaceEmailBlocklist::factory()->create(['workspace_id' => $elsewhere->current_workspace_id, 'value' => 'hidden-ceo@example.com']);

    $this->get("{$this->url}/privacy")->assertOk()->assertDontSee('hidden-ceo');
    $this->putJson("{$this->frame}/email-visibility/{$entry->getKey()}", ['enforcement' => 'blocked'])->assertNotFound();
    $this->deleteJson("{$this->frame}/email-visibility/{$entry->getKey()}")->assertNotFound();

    expect($entry->fresh())->not->toBeNull();
});

it('visits the email settings without a new document', function (): void {
    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where(
        'frame.reactPages',
        fn (Collection $patterns): bool => collect(['', "/accounts/{$this->mailbox->getKey()}", '/privacy', '/signatures', '/access-requests'])->every(fn (string $path): bool => $patterns->contains(fn (string $pattern): bool => preg_match("~{$pattern}~", $this->url.$path) === 1)),
    ));
});

it('keeps the old settings for a workspace that is not on React', function (string $path, string $page): void {
    config()->set('relaticle.features.react_pages', []);

    $this->get($this->url.Str::replace('{mailbox}', $this->mailbox->getKey(), $path))->assertOk()->assertSeeLivewire($page);
    $this->putJson("{$this->frame}/mailboxes/{$this->mailbox->getKey()}/default")->assertNotFound();
})->with([
    ['', EmailAccountsPage::class],
    ['/accounts/{mailbox}', EmailAccountSettingsPage::class],
    ['/privacy', EmailPrivacySettingsPage::class],
    ['/signatures', EmailSignaturesPage::class],
    ['/access-requests', EmailAccessRequestsPage::class],
]);

it('answers nobody while email is off, and no stranger or guest', function (): void {
    $paths = ['', "/accounts/{$this->mailbox->getKey()}", '/privacy', '/signatures', '/access-requests'];

    $this->actingAs(User::factory()->withWorkspace()->create());
    foreach ($paths as $path) {
        $this->get($this->url.$path)->assertNotFound();
    }

    auth()->logout();
    foreach ($paths as $path) {
        $this->get($this->url.$path)->assertRedirect(Filament::getLoginUrl());
    }

    Feature::define(EmailIntegration::class, false);
    $this->actingAs($this->user);
    foreach ($paths as $path) {
        expect($this->get($this->url.$path)->status())->toBeIn([403, 404]);
    }

    expect($this->putJson("{$this->frame}/mailboxes/{$this->mailbox->getKey()}/default")->status())->toBeIn([400, 403, 404]);
});
