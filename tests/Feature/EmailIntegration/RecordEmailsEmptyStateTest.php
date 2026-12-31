<?php

declare(strict_types=1);

use App\Enums\CustomAttributes\CompanyField;
use App\Enums\CustomAttributes\PeopleField;
use App\Enums\WorkspaceRole;
use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Filament\Resources\CompanyResource\RelationManagers\EmailsRelationManager as CompanyEmailsRelationManager;
use App\Filament\Resources\OpportunityResource\Pages\ViewOpportunity;
use App\Filament\Resources\OpportunityResource\RelationManagers\EmailsRelationManager as OpportunityEmailsRelationManager;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Filament\Resources\PeopleResource\RelationManagers\EmailsRelationManager;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\Notification;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Http\Controllers\RecordEmailController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Models\EmailShare;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;
use Relaticle\EmailIntegration\Services\EmailSearchService;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;
use Relaticle\EmailIntegration\Services\PreferredEmailCopyService;

mutates(
    RecordEmailController::class,
    EmailSearchService::class,
    EmailVisibilityService::class,
    PreferredEmailCopyService::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;

    $this->person = People::factory()->create([
        'workspace_id' => $this->workspace->id,
        'creator_id' => $this->user->id,
    ]);

    $this->actingAs($this->user);
});

it('shows a compose empty state when the record has no emails', function (): void {
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $this->person,
        'pageClass' => ViewPeople::class,
    ])
        ->assertSee(__('filament/pages/record-emails.empty.description'))
        ->assertSee(__('filament/pages/record-emails.empty.compose'))
        ->assertSeeHtml('composer:open')
        ->assertDontSee(__('filament/pages/email-accounts.not_connected.record.heading'));
});

it('hides compose from the empty state when a search has no matches', function (): void {
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $this->person,
        'pageClass' => ViewPeople::class,
    ])
        ->set('search', 'no-such-thread')
        ->assertSee(__('filament/pages/email-inbox.list_empty.no_results', ['search' => 'no-such-thread']))
        ->assertDontSee(__('filament/pages/record-emails.empty.description'))
        ->assertDontSee(__('filament/pages/record-emails.empty.heading'));
});

it('keeps the connect prompt instead of compose when no mailbox is linked', function (): void {
    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $this->person,
        'pageClass' => ViewPeople::class,
    ])
        ->assertSee(__('filament/pages/email-accounts.not_connected.record.heading'))
        ->assertSee(__('filament/pages/email-accounts.actions.connect_gmail'))
        ->tap(fn ($component) => assertActionHasMailboxOAuthUrl($component, 'connectMailbox', 'gmail', $this->workspace))
        ->assertDontSee(__('filament/pages/record-emails.empty.description'))
        ->assertDontSeeHtml('composer:open');
});

it('offers a microsoft mailbox on a record once its client is configured', function (): void {
    config()->set('services.azure.client_id', 'azure-client');

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $this->person,
        'pageClass' => ViewPeople::class,
    ])
        ->assertSee(__('filament/pages/email-accounts.actions.connect_azure'))
        ->assertActionVisible('connectAzure')
        ->tap(fn ($component) => assertActionHasMailboxOAuthUrl($component, 'connectAzure', 'azure', $this->workspace));
});

it('hides the microsoft mailbox on a record without a microsoft client', function (): void {
    config()->set('services.azure.client_id');

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $this->person,
        'pageClass' => ViewPeople::class,
    ])
        ->assertDontSee(__('filament/pages/email-accounts.actions.connect_azure'))
        ->assertActionHidden('connectAzure');
});

it('shows the compose empty state when the record only has hidden emails', function (): void {
    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));

    WorkspaceEmailBlocklist::factory()->blocked()->email('blocked@contact.com')->create([
        'workspace_id' => $this->workspace->id,
        'created_by' => $this->user->id,
    ]);

    $email = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $account->getKey(),
        'subject' => 'Blocked thread',
        'is_internal' => false,
    ]);

    EmailParticipant::query()->create([
        'email_id' => $email->id,
        'email_address' => 'blocked@contact.com',
        'name' => null,
        'role' => EmailParticipantRole::FROM,
    ]);

    $this->person->emails()->attach($email->getKey());

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $this->person,
        'pageClass' => ViewPeople::class,
    ])
        ->assertDontSee('Blocked thread')
        ->assertSee(__('filament/pages/record-emails.empty.description'))
        ->assertSee(__('filament/pages/record-emails.empty.compose'));
});

function writePersonEmail(People $person, string $emailAddress): void
{
    $emailsField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $person->workspace_id)
        ->where('entity_type', 'people')
        ->where('code', PeopleField::EMAILS->value)
        ->firstOrFail();

    $person->saveCustomAttributeValue($emailsField, [$emailAddress], $person->workspace);
}

function writeCompanyDomain(Company $company, string $domain): void
{
    $domainsField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $company->workspace_id)
        ->where('entity_type', 'company')
        ->where('code', CompanyField::DOMAINS->value)
        ->firstOrFail();

    $company->saveCustomAttributeValue($domainsField, [$domain], $company->workspace);
}

it('hides the emails tab on a protected workspace-member person', function (): void {
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));

    writePersonEmail($this->person, $this->user->email);

    $email = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'subject' => 'Mixed thread with a customer',
        'is_internal' => false,
    ]);

    EmailParticipant::query()->create([
        'email_id' => $email->id,
        'email_address' => $this->user->email,
        'name' => null,
        'role' => EmailParticipantRole::FROM,
    ]);
    EmailParticipant::query()->create([
        'email_id' => $email->id,
        'email_address' => 'customer@acme.com',
        'name' => null,
        'role' => EmailParticipantRole::TO,
    ]);

    $this->person->emails()->attach($email->getKey());

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $this->person,
        'pageClass' => ViewPeople::class,
    ])
        ->assertSee(__('filament/pages/record-emails.protected.heading'))
        ->assertSee(__('filament/pages/record-emails.protected.description'))
        ->assertDontSee('Mixed thread with a customer')
        ->assertDontSee(__('filament/pages/record-emails.empty.compose'))
        ->assertActionHidden('composeEmail');
});

it('still shows a mixed thread on an unprotected company', function (): void {
    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));

    writePersonEmail($this->person, $this->user->email);

    $company = Company::factory()->create([
        'workspace_id' => $this->workspace->id,
        'creator_id' => $this->user->id,
    ]);
    writeCompanyDomain($company, 'https://acme.com');

    $email = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $account->getKey(),
        'subject' => 'Visible on the customer record',
        'is_internal' => false,
    ]);

    EmailParticipant::query()->create([
        'email_id' => $email->id,
        'email_address' => $this->user->email,
        'name' => null,
        'role' => EmailParticipantRole::FROM,
    ]);
    EmailParticipant::query()->create([
        'email_id' => $email->id,
        'email_address' => 'customer@acme.com',
        'name' => null,
        'role' => EmailParticipantRole::TO,
    ]);

    $this->person->emails()->attach($email->getKey());
    $company->emails()->attach($email->getKey());

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $this->person,
        'pageClass' => ViewPeople::class,
    ])
        ->assertDontSee('Visible on the customer record');

    livewire(CompanyEmailsRelationManager::class, [
        'ownerRecord' => $company,
        'pageClass' => ViewCompany::class,
    ])
        ->assertSee('Visible on the customer record')
        ->assertDontSee(__('filament/pages/record-emails.protected.heading'));
});

it('hides the emails tab on a company whose domain is protected', function (): void {
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));

    $company = Company::factory()->create([
        'workspace_id' => $this->workspace->id,
        'creator_id' => $this->user->id,
    ]);
    writeCompanyDomain($company, 'https://secret.example');

    WorkspaceEmailBlocklist::factory()->protected()->domain('secret.example')->create([
        'workspace_id' => $this->workspace->id,
        'created_by' => $this->user->id,
    ]);

    $email = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'subject' => 'Should not appear on the protected company',
        'is_internal' => false,
    ]);
    $company->emails()->attach($email->getKey());

    livewire(CompanyEmailsRelationManager::class, [
        'ownerRecord' => $company,
        'pageClass' => ViewCompany::class,
    ])
        ->assertSee(__('filament/pages/record-emails.protected.heading'))
        ->assertDontSee('Should not appear on the protected company');
});

it('omits the emails tab badge on a company whose domain is protected', function (): void {
    $company = Company::factory()->create([
        'workspace_id' => $this->workspace->id,
        'creator_id' => $this->user->id,
        'email_count' => 4,
    ]);
    writeCompanyDomain($company, 'https://secret.example');

    WorkspaceEmailBlocklist::factory()->protected()->domain('secret.example')->create([
        'workspace_id' => $this->workspace->id,
        'created_by' => $this->user->id,
    ]);

    $email = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'is_internal' => false,
    ]);
    $company->emails()->attach($email->getKey());

    expect(CompanyEmailsRelationManager::getBadge($company, ViewCompany::class))->toBeNull();
});

it('hides the emails tab from a teammate when the company domain is protected', function (): void {
    $teammate = User::factory()->create();
    $teammate->workspaces()->attach($this->workspace, ['role' => WorkspaceRole::Member->value]);
    $teammate->forceFill(['current_workspace_id' => $this->workspace->id])->save();

    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
    ]));

    $company = Company::factory()->create([
        'workspace_id' => $this->workspace->id,
        'creator_id' => $this->user->id,
    ]);
    writeCompanyDomain($company, 'https://secret.example');

    WorkspaceEmailBlocklist::factory()->protected()->domain('secret.example')->create([
        'workspace_id' => $this->workspace->id,
        'created_by' => $this->user->id,
    ]);

    $email = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'subject' => 'Hidden from the team on this record',
        'is_internal' => false,
    ]);
    EmailParticipant::query()->create([
        'email_id' => $email->id,
        'email_address' => 'owner@secret.example',
        'name' => null,
        'role' => EmailParticipantRole::FROM,
    ]);
    $company->emails()->attach($email->getKey());

    $this->actingAs($teammate);
    resolve(CurrentWorkspace::class)->set($this->workspace);

    livewire(CompanyEmailsRelationManager::class, [
        'ownerRecord' => $company,
        'pageClass' => ViewCompany::class,
    ])
        ->assertSee(__('filament/pages/record-emails.protected.heading'))
        ->assertDontSee(__('filament/pages/record-emails.empty.compose'))
        ->assertDontSee('Hidden from the team on this record')
        ->assertActionHidden('composeEmail');
});

it('hides the emails list on a protected person', function (): void {
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));

    writePersonEmail($this->person, $this->user->email);

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $this->person,
        'pageClass' => ViewPeople::class,
    ])
        ->assertSee(__('filament/pages/record-emails.protected.heading'))
        ->assertSee(__('filament/pages/record-emails.protected.description'))
        ->assertDontSee(__('filament/pages/record-emails.empty.compose'));
});

it('hides the emails list from a teammate on a protected person', function (): void {
    $teammate = User::factory()->create();
    $teammate->workspaces()->attach($this->workspace, ['role' => WorkspaceRole::Member->value]);
    $teammate->forceFill(['current_workspace_id' => $this->workspace->id])->save();

    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
    ]));

    writePersonEmail($this->person, $this->user->email);

    $this->actingAs($teammate);
    resolve(CurrentWorkspace::class)->set($this->workspace);

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $this->person,
        'pageClass' => ViewPeople::class,
    ])
        ->assertSee(__('filament/pages/record-emails.protected.heading'))
        ->assertDontSee(__('filament/pages/record-emails.empty.compose'));
});

it('hides the emails tab on a custom protected person', function (): void {
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));

    WorkspaceEmailBlocklist::factory()->protected()->email('legal@acme.com')->create([
        'workspace_id' => $this->workspace->id,
        'created_by' => $this->user->id,
    ]);

    writePersonEmail($this->person, 'legal@acme.com');

    $email = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'subject' => 'Counsel thread with a customer',
        'is_internal' => false,
    ]);

    EmailParticipant::query()->create([
        'email_id' => $email->id,
        'email_address' => 'legal@acme.com',
        'name' => null,
        'role' => EmailParticipantRole::FROM,
    ]);
    EmailParticipant::query()->create([
        'email_id' => $email->id,
        'email_address' => 'customer@acme.com',
        'name' => null,
        'role' => EmailParticipantRole::TO,
    ]);

    $this->person->emails()->attach($email->getKey());

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $this->person,
        'pageClass' => ViewPeople::class,
    ])
        ->assertSee(__('filament/pages/record-emails.protected.heading'))
        ->assertDontSee('Counsel thread with a customer');
});

it('hides the emails tab on a blocked person', function (): void {
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));

    WorkspaceEmailBlocklist::factory()->blocked()->email('blocked@contact.com')->create([
        'workspace_id' => $this->workspace->id,
        'created_by' => $this->user->id,
    ]);

    writePersonEmail($this->person, 'blocked@contact.com');

    $email = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'subject' => 'Blocked thread with a customer',
        'is_internal' => false,
    ]);

    EmailParticipant::query()->create([
        'email_id' => $email->id,
        'email_address' => 'blocked@contact.com',
        'name' => null,
        'role' => EmailParticipantRole::FROM,
    ]);
    EmailParticipant::query()->create([
        'email_id' => $email->id,
        'email_address' => 'customer@acme.com',
        'name' => null,
        'role' => EmailParticipantRole::TO,
    ]);

    $this->person->emails()->attach($email->getKey());

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $this->person,
        'pageClass' => ViewPeople::class,
    ])
        ->assertSee(__('filament/pages/record-emails.blocked.heading'))
        ->assertSee(__('filament/pages/record-emails.blocked.description'))
        ->assertDontSee(__('filament/pages/record-emails.protected.description'))
        ->assertDontSee('Blocked thread with a customer');
});

it('keeps the emails tab visible on an opportunity', function (): void {
    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));

    writePersonEmail($this->person, $this->user->email);

    $opportunity = Opportunity::factory()->create([
        'workspace_id' => $this->workspace->id,
        'creator_id' => $this->user->id,
    ]);

    $email = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $account->getKey(),
        'subject' => 'Visible on the deal',
        'is_internal' => false,
    ]);

    EmailParticipant::query()->create([
        'email_id' => $email->id,
        'email_address' => $this->user->email,
        'name' => null,
        'role' => EmailParticipantRole::FROM,
    ]);
    EmailParticipant::query()->create([
        'email_id' => $email->id,
        'email_address' => 'customer@acme.com',
        'name' => null,
        'role' => EmailParticipantRole::TO,
    ]);

    $this->person->emails()->attach($email->getKey());
    $opportunity->emails()->attach($email->getKey());

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $this->person,
        'pageClass' => ViewPeople::class,
    ])
        ->assertDontSee('Visible on the deal');

    livewire(OpportunityEmailsRelationManager::class, [
        'ownerRecord' => $opportunity,
        'pageClass' => ViewOpportunity::class,
    ])
        ->assertSee('Visible on the deal')
        ->assertDontSee(__('filament/pages/record-emails.protected.heading'));
});

it('shows via two mailboxes using connected mailbox addresses not workspace logins', function (): void {
    $this->user->update(['email' => 'owner@relaticle.test']);

    $coworker = User::factory()->create([
        'current_workspace_id' => $this->workspace->id,
        'email' => 'editor@relaticle.test',
    ]);
    $this->workspace->users()->attach($coworker, ['role' => 'member']);

    $ownerAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'email_address' => 'whitesharkdevs@gmail.com',
        'display_name' => 'White Shark',
    ]));

    $coworkerAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $coworker->id,
        'email_address' => 'mail2asmitnepali99@gmail.com',
        'display_name' => 'Editor Mailbox',
    ]));

    $messageId = '<via-two-mailboxes@example.com>';

    $ownerCopy = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $ownerAccount->getKey(),
        'rfc_message_id' => $messageId,
        'subject' => 'Shared thread',
        'is_internal' => false,
        'privacy_tier' => EmailPrivacyTier::FULL,
    ]);

    $coworkerCopy = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $coworker->id,
        'connected_account_id' => $coworkerAccount->getKey(),
        'rfc_message_id' => $messageId,
        'subject' => 'Shared thread',
        'is_internal' => false,
        'privacy_tier' => EmailPrivacyTier::FULL,
    ]);

    EmailParticipant::query()->create([
        'email_id' => $ownerCopy->getKey(),
        'email_address' => 'petter.qa@gmail.com',
        'name' => 'Petter',
        'role' => EmailParticipantRole::FROM,
    ]);

    $this->person->emails()->attach([$ownerCopy->getKey(), $coworkerCopy->getKey()]);

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $this->person,
        'pageClass' => ViewPeople::class,
    ])
        ->assertSee(trans_choice('filament/pages/email-inbox.list_row.via_mailboxes', 2, ['count' => 2]))
        ->assertSee('whitesharkdevs@gmail.com')
        ->assertSee('mail2asmitnepali99@gmail.com')
        ->assertDontSee('owner@relaticle.test')
        ->assertDontSee('editor@relaticle.test');
});

it('shows the imported mailbox name on record email list rows', function (): void {
    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'display_name' => 'Sales Inbox',
    ]));

    $email = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $account->getKey(),
        'subject' => 'Quarterly forecast',
        'is_internal' => false,
    ]);

    EmailParticipant::query()->create([
        'email_id' => $email->id,
        'email_address' => 'customer@acme.com',
        'name' => 'Customer',
        'role' => EmailParticipantRole::FROM,
    ]);

    $this->person->emails()->attach($email->getKey());

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $this->person,
        'pageClass' => ViewPeople::class,
    ])
        ->assertSee(__('filament/pages/email-inbox.list_row.via', ['name' => 'Sales Inbox']))
        ->assertSee(__('filament/pages/email-inbox.list_row.opening'));
});

it('does not match hidden subject or snippet text when searching metadata-only emails', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    $team = $owner->currentWorkspace;
    $viewer = User::factory()->create(['current_workspace_id' => $team->id]);
    $team->users()->attach($viewer, ['role' => 'member']);

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $owner->id,
    ]));

    $person = People::factory()->create([
        'workspace_id' => $team->id,
        'creator_id' => $owner->id,
    ]);

    $email = Email::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $owner->id,
        'connected_account_id' => $account->getKey(),
        'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
        'subject' => 'Quarterly forecast',
        'snippet' => 'Secret preview text',
    ]);

    EmailParticipant::query()->create([
        'email_id' => $email->id,
        'email_address' => 'customer@acme.com',
        'name' => 'Customer',
        'role' => EmailParticipantRole::FROM,
    ]);

    $person->emails()->attach($email->getKey());

    $this->actingAs($viewer);
    resolve(CurrentWorkspace::class)->set($team);

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $person,
        'pageClass' => ViewPeople::class,
    ])
        ->set('search', 'Quarterly forecast')
        ->assertSee(__('filament/pages/email-inbox.list_empty.no_results', ['search' => 'Quarterly forecast']))
        ->set('search', 'Secret preview text')
        ->assertSee(__('filament/pages/email-inbox.list_empty.no_results', ['search' => 'Secret preview text']))
        ->set('search', 'Customer')
        ->assertSee('Customer');
});

it('does not match hidden subject or snippet text when a metadata-only share overrides a full default', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    $team = $owner->currentWorkspace;
    $viewer = User::factory()->create(['current_workspace_id' => $team->id]);
    $team->users()->attach($viewer, ['role' => 'member']);

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $owner->id,
    ]));

    $person = People::factory()->create([
        'workspace_id' => $team->id,
        'creator_id' => $owner->id,
    ]);

    $email = Email::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $owner->id,
        'connected_account_id' => $account->getKey(),
        'privacy_tier' => EmailPrivacyTier::FULL,
        'subject' => 'Quarterly forecast',
        'snippet' => 'Secret preview text',
    ]);

    EmailShare::factory()->tier(EmailPrivacyTier::METADATA_ONLY)->create([
        'email_id' => $email->getKey(),
        'workspace_id' => $team->id,
        'shared_by' => $owner->id,
        'shared_with' => $viewer->id,
    ]);

    EmailParticipant::query()->create([
        'email_id' => $email->id,
        'email_address' => 'customer@acme.com',
        'name' => 'Customer',
        'role' => EmailParticipantRole::FROM,
    ]);

    $person->emails()->attach($email->getKey());

    $this->actingAs($viewer);
    resolve(CurrentWorkspace::class)->set($team);

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $person,
        'pageClass' => ViewPeople::class,
    ])
        ->set('search', 'Quarterly forecast')
        ->assertSee(__('filament/pages/email-inbox.list_empty.no_results', ['search' => 'Quarterly forecast']))
        ->set('search', 'Secret preview text')
        ->assertSee(__('filament/pages/email-inbox.list_empty.no_results', ['search' => 'Secret preview text']))
        ->set('search', 'Customer')
        ->assertSee('Customer');
});

it('does not match snippet text when a subject share overrides a full default', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    $team = $owner->currentWorkspace;
    $viewer = User::factory()->create(['current_workspace_id' => $team->id]);
    $team->users()->attach($viewer, ['role' => 'member']);

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $owner->id,
    ]));

    $person = People::factory()->create([
        'workspace_id' => $team->id,
        'creator_id' => $owner->id,
    ]);

    $email = Email::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $owner->id,
        'connected_account_id' => $account->getKey(),
        'privacy_tier' => EmailPrivacyTier::FULL,
        'subject' => 'Quarterly forecast',
        'snippet' => 'Secret preview text',
    ]);

    EmailShare::factory()->tier(EmailPrivacyTier::SUBJECT)->create([
        'email_id' => $email->getKey(),
        'workspace_id' => $team->id,
        'shared_by' => $owner->id,
        'shared_with' => $viewer->id,
    ]);

    $person->emails()->attach($email->getKey());

    $this->actingAs($viewer);
    resolve(CurrentWorkspace::class)->set($team);

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $person,
        'pageClass' => ViewPeople::class,
    ])
        ->set('search', 'Quarterly forecast')
        ->assertSee('Quarterly forecast')
        ->set('search', 'Secret preview text')
        ->assertSee(__('filament/pages/email-inbox.list_empty.no_results', ['search' => 'Secret preview text']));
});

it('does not match a teammate\'s BCC participant when searching record emails', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    $team = $owner->currentWorkspace;
    $viewer = User::factory()->create(['current_workspace_id' => $team->id]);
    $team->users()->attach($viewer, ['role' => 'member']);

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $owner->id,
    ]));

    $person = People::factory()->create([
        'workspace_id' => $team->id,
        'creator_id' => $owner->id,
    ]);

    $bcc = 'secret-bcc@example.com';

    $email = Email::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $owner->id,
        'connected_account_id' => $account->getKey(),
        'status' => EmailStatus::SYNCED,
        'privacy_tier' => EmailPrivacyTier::FULL,
        'subject' => 'Internal update',
        'snippet' => 'Nothing searchable here',
        'is_internal' => false,
    ]);

    EmailParticipant::query()->create([
        'email_id' => $email->id,
        'email_address' => 'customer@acme.com',
        'name' => 'Customer',
        'role' => EmailParticipantRole::TO,
    ]);

    EmailParticipant::query()->create([
        'email_id' => $email->id,
        'email_address' => $bcc,
        'name' => 'Hidden recipient',
        'role' => EmailParticipantRole::BCC,
    ]);

    $person->emails()->attach($email->getKey());

    $this->actingAs($viewer);
    resolve(CurrentWorkspace::class)->set($team);

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $person,
        'pageClass' => ViewPeople::class,
    ])
        ->assertSeeHtml("email-list-row-{$email->getKey()}")
        ->set('search', $bcc)
        ->assertDontSeeHtml("email-list-row-{$email->getKey()}")
        ->set('search', 'Customer')
        ->assertSeeHtml("email-list-row-{$email->getKey()}");
});

it('still matches BCC participants on record emails the viewer owns', function (): void {
    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'is_default' => true,
    ]));

    $bcc = 'own-bcc@example.com';

    $email = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $account->getKey(),
        'status' => EmailStatus::SYNCED,
        'privacy_tier' => EmailPrivacyTier::FULL,
        'subject' => 'Internal update',
        'snippet' => 'Nothing searchable here',
    ]);

    EmailParticipant::query()->create([
        'email_id' => $email->id,
        'email_address' => $bcc,
        'name' => 'Hidden recipient',
        'role' => EmailParticipantRole::BCC,
    ]);

    $this->person->emails()->attach($email->getKey());

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $this->person,
        'pageClass' => ViewPeople::class,
    ])
        ->set('search', $bcc)
        ->assertSeeHtml("email-list-row-{$email->getKey()}");
});

it('does not match hidden subject text when the viewer only has a disconnected synced copy', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    $team = $owner->currentWorkspace;
    $viewer = User::factory()->create(['current_workspace_id' => $team->id]);
    $team->users()->attach($viewer, ['role' => 'member']);

    $ownerAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $owner->id,
    ]));

    $viewerAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $viewer->id,
    ]));

    $person = People::factory()->create([
        'workspace_id' => $team->id,
        'creator_id' => $owner->id,
    ]);

    $rfcMessageId = '<test-disconnected-copy@example.com>';

    $email = Email::factory()->inbound()->create([
        'workspace_id' => $team->id,
        'user_id' => $owner->id,
        'connected_account_id' => $ownerAccount->getKey(),
        'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
        'rfc_message_id' => $rfcMessageId,
        'subject' => 'This is mass email test',
        'snippet' => 'Secret preview text',
        'is_internal' => false,
    ]);

    $viewerCopy = Email::factory()->inbound()->create([
        'workspace_id' => $team->id,
        'user_id' => $viewer->id,
        'connected_account_id' => $viewerAccount->getKey(),
        'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
        'rfc_message_id' => $rfcMessageId,
        'subject' => 'This is mass email test',
        'snippet' => 'Secret preview text',
        'is_internal' => false,
    ]);

    $viewerAccount->delete();

    EmailParticipant::query()->create([
        'email_id' => $email->id,
        'email_address' => 'laravelproject4u@gmail.com',
        'name' => null,
        'role' => EmailParticipantRole::TO,
    ]);

    $person->emails()->attach([$email->getKey(), $viewerCopy->getKey()]);

    $this->actingAs($viewer);
    resolve(CurrentWorkspace::class)->set($team);

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $person,
        'pageClass' => ViewPeople::class,
    ])
        ->assertSeeHtml("email-list-row-{$email->getKey()}")
        ->assertDontSeeHtml("email-list-row-{$viewerCopy->getKey()}")
        ->set('search', 'this is mass')
        ->assertDontSeeHtml("email-list-row-{$email->getKey()}")
        ->assertDontSeeHtml("email-list-row-{$viewerCopy->getKey()}")
        ->assertSee(__('filament/pages/email-inbox.list_empty.no_results', ['search' => 'this is mass']));
});

it('does not match hidden subject text when the viewer holds a copy with the same message id', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    $team = $owner->currentWorkspace;
    $viewer = User::factory()->create(['current_workspace_id' => $team->id]);
    $team->users()->attach($viewer, ['role' => 'member']);

    $ownerAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $owner->id,
    ]));

    $viewerAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $viewer->id,
    ]));

    $person = People::factory()->create([
        'workspace_id' => $team->id,
        'creator_id' => $owner->id,
    ]);

    $rfcMessageId = '<planted-copy@example.com>';

    $email = Email::factory()->inbound()->create([
        'workspace_id' => $team->id,
        'user_id' => $owner->id,
        'connected_account_id' => $ownerAccount->getKey(),
        'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
        'rfc_message_id' => $rfcMessageId,
        'subject' => 'Acquisition final offer',
        'snippet' => 'Walk-away price',
        'is_internal' => false,
    ]);

    Email::factory()->inbound()->create([
        'workspace_id' => $team->id,
        'user_id' => $viewer->id,
        'connected_account_id' => $viewerAccount->getKey(),
        'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
        'rfc_message_id' => $rfcMessageId,
        'subject' => 'Unrelated note',
        'is_internal' => false,
    ]);

    $person->emails()->attach($email->getKey());

    $this->actingAs($viewer);
    resolve(CurrentWorkspace::class)->set($team);

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $person,
        'pageClass' => ViewPeople::class,
    ])
        ->assertSeeHtml("email-list-row-{$email->getKey()}")
        ->set('search', 'acquisition')
        ->assertDontSeeHtml("email-list-row-{$email->getKey()}");
});

it('shows a request access pill on record mailbox rows without body access', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    $team = $owner->currentWorkspace;
    $viewer = User::factory()->create(['current_workspace_id' => $team->id]);
    $team->users()->attach($viewer, ['role' => 'member']);

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $owner->id,
    ]));

    $person = People::factory()->create([
        'workspace_id' => $team->id,
        'creator_id' => $owner->id,
    ]);

    $email = Email::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $owner->id,
        'connected_account_id' => $account->getKey(),
        'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
        'subject' => 'Quarterly forecast',
        'snippet' => 'Secret preview text',
    ]);

    $person->emails()->attach($email->getKey());

    Notification::fake();

    $this->actingAs($viewer);
    resolve(CurrentWorkspace::class)->set($team);

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $person,
        'pageClass' => ViewPeople::class,
    ])
        ->assertSee(__('filament/pages/email-inbox.list_row.request_access', ['name' => $owner->name]))
        ->assertDontSee('Secret preview text')
        ->assertDontSeeHtml("selectEmail('{$email->getKey()}')")
        ->assertDontSee(__('filament/pages/email-inbox.list_row.opening'))
        ->call('selectEmail', $email->getKey())
        ->assertSet('selectedEmailId', null)
        ->assertDontSee('fi-email-reader-panel')
        ->mountAction('requestAccess', arguments: ['emailId' => $email->getKey()])
        ->setActionData(['tier_requested' => EmailPrivacyTier::FULL->value])
        ->callMountedAction()
        ->assertNotified('Access request sent.');
});

it('shows a requested label on the list pill when an access request is pending', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    $team = $owner->currentWorkspace;
    $viewer = User::factory()->create(['current_workspace_id' => $team->id]);
    $team->users()->attach($viewer, ['role' => 'member']);

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $owner->id,
    ]));

    $person = People::factory()->create([
        'workspace_id' => $team->id,
        'creator_id' => $owner->id,
    ]);

    $email = Email::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $owner->id,
        'connected_account_id' => $account->getKey(),
        'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
    ]);

    $person->emails()->attach($email->getKey());

    EmailAccessRequest::factory()->pending()->forTier(EmailPrivacyTier::FULL)->create([
        'email_id' => $email->getKey(),
        'requester_id' => $viewer->id,
        'owner_id' => $owner->id,
    ]);

    $this->actingAs($viewer);
    resolve(CurrentWorkspace::class)->set($team);

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $person,
        'pageClass' => ViewPeople::class,
    ])
        ->assertSee(__('filament/pages/email-inbox.list_row.requested_level', ['level' => __('filament/notifications/email-access-requested.level.full')]))
        ->assertDontSee(__('filament/pages/email-inbox.list_row.request_access', ['name' => $owner->name]))
        ->assertActionHidden('requestAccess', ['emailId' => $email->getKey()]);
});
