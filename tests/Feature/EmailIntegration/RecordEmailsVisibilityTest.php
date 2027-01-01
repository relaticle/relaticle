<?php

declare(strict_types=1);

use App\Enums\CustomAttributes\CompanyField;
use App\Enums\CustomAttributes\PeopleField;
use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Http\Controllers\RecordEmailController;
use Relaticle\EmailIntegration\Http\ViewModels\RecordEmailsViewModel;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Models\EmailShare;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;
use Relaticle\EmailIntegration\Queries\RecordEmailsQuery;
use Relaticle\EmailIntegration\Services\EmailSearchService;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;
use Relaticle\EmailIntegration\Services\MailboxLinks;
use Relaticle\EmailIntegration\Services\PreferredEmailCopyService;

mutates(
    RecordEmailController::class,
    RecordEmailsViewModel::class,
    RecordEmailsQuery::class,
    MailboxLinks::class,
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

    $this->mailbox = fn (User $user, array $values = []): ConnectedAccount => ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $user->id,
        ...$values,
    ]));

    $this->teammate = function (): User {
        $teammate = User::factory()->create();
        $this->workspace->users()->attach($teammate, ['role' => WorkspaceRole::Member->value]);
        $teammate->switchWorkspace($this->workspace);

        return $teammate;
    };

    $this->email = function (Company|People|Opportunity|null $record, array $values = [], array $participants = []): Email {
        $email = Email::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'is_internal' => false,
            ...$values,
        ]);

        foreach ($participants as $address => $role) {
            EmailParticipant::query()->create(['email_id' => $email->id, 'email_address' => $address, 'name' => null, 'role' => $role]);
        }

        $record?->emails()->attach($email->getKey());

        return $email;
    };

    $this->actingAs($this->user);
});

function recordEmailsOf(Company|People|Opportunity $record, string $search = ''): TestResponse
{
    $records = match (true) {
        $record instanceof Company => 'companies',
        $record instanceof People => 'people',
        $record instanceof Opportunity => 'opportunities',
    };

    return test()->getJson(route('app.records.emails.index', ['workspace' => $record->workspace, 'records' => $records, 'record' => $record->getKey(), 'search' => $search]))->assertOk();
}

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

it('offers compose on a record with no emails when the member has a mailbox', function (): void {
    ($this->mailbox)($this->user);

    recordEmailsOf($this->person)
        ->assertJsonPath('data', [])
        ->assertJsonPath('canCompose', true)
        ->assertJsonPath('connect', null)
        ->assertJsonPath('hidden', null);
});

it('offers to connect each mailbox provider this install has keys for, instead of compose', function (?string $azure, array $providers): void {
    config()->set('services.gmail.client_id', 'gmail-client');
    config()->set('services.azure.client_id', $azure);

    $connect = recordEmailsOf($this->person)->assertJsonPath('canCompose', false)->json('connect');

    expect(array_column($connect, 'provider'))->toBe($providers);
    foreach ($connect as $link) {
        assertMailboxOAuthRedirectUrl($link['url'], $link['provider'], $this->workspace);
    }
})->with([
    'with a microsoft client' => ['azure-client', ['gmail', 'azure']],
    'without a microsoft client' => [null, ['gmail']],
]);

it('keeps compose on a record that only has emails the workspace blocks', function (): void {
    ($this->mailbox)($this->user);
    WorkspaceEmailBlocklist::factory()->blocked()->email('blocked@contact.com')->create(['workspace_id' => $this->workspace->id, 'created_by' => $this->user->id]);
    ($this->email)($this->person, ['subject' => 'Blocked thread'], ['blocked@contact.com' => EmailParticipantRole::FROM]);

    recordEmailsOf($this->person)
        ->assertJsonPath('data', [])
        ->assertJsonPath('canCompose', true)
        ->assertJsonPath('hidden', null)
        ->assertDontSee('Blocked thread');
});

it('hides the emails of a person the workspace protects or blocks, from the owner and from a teammate', function (string $kind, string $as): void {
    ($this->mailbox)($this->user);
    $address = match ($kind) {
        'a member of the workspace' => $this->user->email,
        'a protected address' => 'legal@acme.com',
        'a blocked address' => 'blocked@contact.com',
    };
    match ($kind) {
        'a protected address' => WorkspaceEmailBlocklist::factory()->protected()->email($address)->create(['workspace_id' => $this->workspace->id, 'created_by' => $this->user->id]),
        'a blocked address' => WorkspaceEmailBlocklist::factory()->blocked()->email($address)->create(['workspace_id' => $this->workspace->id, 'created_by' => $this->user->id]),
        default => null,
    };
    writePersonEmail($this->person, $address);
    $email = ($this->email)($this->person, ['subject' => 'Thread with a customer'], [$address => EmailParticipantRole::FROM, 'customer@acme.com' => EmailParticipantRole::TO]);

    if ($as === 'teammate') {
        $teammate = ($this->teammate)();
        ($this->mailbox)($teammate);
        $this->actingAs($teammate);
    }

    $words = $kind === 'a blocked address' ? 'blocked' : 'protected';

    recordEmailsOf($this->person)
        ->assertJsonPath('hidden', ['heading' => __("filament/pages/record-emails.{$words}.heading"), 'description' => __("filament/pages/record-emails.{$words}.description")])
        ->assertJsonPath('data', [])
        ->assertJsonPath('canCompose', false)
        ->assertJsonPath('connect', null)
        ->assertDontSee('Thread with a customer');
    $this->getJson(route('app.records.emails.show', ['workspace' => $this->workspace, 'records' => 'people', 'record' => $this->person, 'email' => $email]))->assertNotFound();
})->with([
    'a member of the workspace',
    'a protected address',
    'a blocked address',
])->with(['owner', 'teammate']);

it('hides the emails of a company whose domain is protected, with no badge, from the owner and from a teammate', function (string $as): void {
    ($this->mailbox)($this->user);
    $company = Company::factory()->create(['workspace_id' => $this->workspace->id, 'creator_id' => $this->user->id, 'email_count' => 4]);
    writeCompanyDomain($company, 'https://secret.example');
    WorkspaceEmailBlocklist::factory()->protected()->domain('secret.example')->create(['workspace_id' => $this->workspace->id, 'created_by' => $this->user->id]);
    ($this->email)($company, ['subject' => 'Hidden from the team on this record'], ['owner@secret.example' => EmailParticipantRole::FROM]);

    if ($as === 'teammate') {
        $teammate = ($this->teammate)();
        ($this->mailbox)($teammate);
        $this->actingAs($teammate);
    }

    recordEmailsOf($company)
        ->assertJsonPath('hidden.heading', __('filament/pages/record-emails.protected.heading'))
        ->assertJsonPath('data', [])
        ->assertJsonPath('canCompose', false)
        ->assertDontSee('Hidden from the team on this record');

    $this->get(route('app.companies.view', ['workspace' => $this->workspace, 'record' => $company]))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->loadDeferredProps('badges', fn (AssertableInertia $loaded): AssertableInertia => $loaded->where('lateBadges', fn (Collection $badges): bool => $badges->count() === 1 && $badges->first() === null)));
})->with(['owner', 'teammate']);

it('still shows a thread of a protected member on the company or opportunity it belongs to', function (string $kind): void {
    $account = ($this->mailbox)($this->user);
    writePersonEmail($this->person, $this->user->email);
    $record = $kind === 'company'
        ? tap(Company::factory()->create(['workspace_id' => $this->workspace->id, 'creator_id' => $this->user->id]), fn (Company $company) => writeCompanyDomain($company, 'https://acme.com'))
        : Opportunity::factory()->create(['workspace_id' => $this->workspace->id, 'creator_id' => $this->user->id]);
    $email = ($this->email)($this->person, ['connected_account_id' => $account->getKey(), 'subject' => 'Visible on the customer record'], [$this->user->email => EmailParticipantRole::FROM, 'customer@acme.com' => EmailParticipantRole::TO]);
    $record->emails()->attach($email->getKey());

    recordEmailsOf($this->person)->assertDontSee('Visible on the customer record');
    expect(recordEmailsOf($record)->assertJsonPath('hidden', null)->json('data.*.subject'))->toBe(['Visible on the customer record']);
})->with(['company', 'opportunity']);

it('names the connected mailboxes that hold a message, not the sign-in addresses of their members', function (): void {
    $this->user->update(['email' => 'owner@relaticle.test']);
    $coworker = ($this->teammate)();
    $coworker->update(['email' => 'editor@relaticle.test']);
    $ownerAccount = ($this->mailbox)($this->user, ['email_address' => 'whitesharkdevs@gmail.com', 'display_name' => 'White Shark']);
    $coworkerAccount = ($this->mailbox)($coworker, ['email_address' => 'mail2asmitnepali99@gmail.com', 'display_name' => 'Editor Mailbox']);
    $copy = ['rfc_message_id' => '<via-two-mailboxes@example.com>', 'subject' => 'Shared thread', 'privacy_tier' => EmailPrivacyTier::FULL];
    ($this->email)($this->person, ['connected_account_id' => $ownerAccount->getKey(), ...$copy], ['petter.qa@gmail.com' => EmailParticipantRole::FROM]);
    ($this->email)($this->person, ['user_id' => $coworker->id, 'connected_account_id' => $coworkerAccount->getKey(), ...$copy]);

    $response = recordEmailsOf($this->person);

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.via'))->toBe(trans_choice('filament/pages/email-inbox.list_row.via_mailboxes', 2, ['count' => 2]))
        ->and(array_column($response->json('data.0.mailboxes'), 'mailbox_email'))->toEqualCanonicalizing(['whitesharkdevs@gmail.com', 'mail2asmitnepali99@gmail.com']);
    $response->assertDontSee('owner@relaticle.test')->assertDontSee('editor@relaticle.test');
});

it('shows the imported mailbox name on record email list rows', function (): void {
    $account = ($this->mailbox)($this->user, ['display_name' => 'Sales Inbox']);
    ($this->email)($this->person, ['connected_account_id' => $account->getKey(), 'subject' => 'Quarterly forecast'], ['customer@acme.com' => EmailParticipantRole::FROM]);

    recordEmailsOf($this->person)->assertJsonPath('data.0.via', __('filament/pages/email-inbox.list_row.via', ['name' => 'Sales Inbox']));
});

it('matches a search only on what the teammate may read', function (EmailPrivacyTier $tier, ?EmailPrivacyTier $share, array $found): void {
    $account = ($this->mailbox)($this->user);
    $teammate = ($this->teammate)();
    $email = ($this->email)($this->person, ['connected_account_id' => $account->getKey(), 'privacy_tier' => $tier, 'subject' => 'Quarterly forecast', 'snippet' => 'Secret preview text'], ['customer@acme.com' => EmailParticipantRole::FROM, 'secret-bcc@example.com' => EmailParticipantRole::BCC]);
    EmailParticipant::query()->where('email_id', $email->id)->where('role', EmailParticipantRole::FROM)->update(['name' => 'Customer']);

    if ($share instanceof EmailPrivacyTier) {
        EmailShare::factory()->tier($share)->create(['email_id' => $email->getKey(), 'workspace_id' => $this->workspace->id, 'shared_by' => $this->user->id, 'shared_with' => $teammate->id]);
    }

    $this->actingAs($teammate);

    foreach (['Quarterly forecast', 'Secret preview text', 'Customer', 'secret-bcc@example.com'] as $search) {
        expect(recordEmailsOf($this->person, $search)->json('data'))->toHaveCount(in_array($search, $found, true) ? 1 : 0);
    }
})->with([
    'participants only' => [EmailPrivacyTier::METADATA_ONLY, null, ['Customer']],
    'a participants-only share over a full default' => [EmailPrivacyTier::FULL, EmailPrivacyTier::METADATA_ONLY, ['Customer']],
    'a subject share over a full default' => [EmailPrivacyTier::FULL, EmailPrivacyTier::SUBJECT, ['Quarterly forecast', 'Customer']],
    'full, but never a blind copy of the owner' => [EmailPrivacyTier::FULL, null, ['Quarterly forecast', 'Secret preview text', 'Customer']],
]);

it('still matches BCC participants on record emails the viewer owns', function (): void {
    $account = ($this->mailbox)($this->user, ['is_default' => true]);
    ($this->email)($this->person, ['connected_account_id' => $account->getKey(), 'status' => EmailStatus::SYNCED, 'privacy_tier' => EmailPrivacyTier::FULL, 'subject' => 'Internal update'], ['own-bcc@example.com' => EmailParticipantRole::BCC]);

    expect(recordEmailsOf($this->person, 'own-bcc@example.com')->json('data'))->toHaveCount(1);
});

it('does not match hidden subject text through a copy the teammate holds of the same message', function (bool $isDisconnected): void {
    $ownerAccount = ($this->mailbox)($this->user);
    $teammate = ($this->teammate)();
    $teammateAccount = ($this->mailbox)($teammate);
    $rfcMessageId = '<planted-copy@example.com>';
    $email = ($this->email)($this->person, ['direction' => 'inbound', 'connected_account_id' => $ownerAccount->getKey(), 'privacy_tier' => EmailPrivacyTier::METADATA_ONLY, 'rfc_message_id' => $rfcMessageId, 'subject' => 'Acquisition final offer', 'snippet' => 'Walk-away price']);
    ($this->email)($isDisconnected ? $this->person : null, ['direction' => 'inbound', 'user_id' => $teammate->id, 'connected_account_id' => $teammateAccount->getKey(), 'privacy_tier' => EmailPrivacyTier::METADATA_ONLY, 'rfc_message_id' => $rfcMessageId, 'subject' => $isDisconnected ? 'Acquisition final offer' : 'Unrelated note']);

    if ($isDisconnected) {
        $teammateAccount->delete();
    }

    $this->actingAs($teammate);

    expect(array_column(recordEmailsOf($this->person)->json('data'), 'id'))->toBe([$email->getKey()])
        ->and(recordEmailsOf($this->person, 'acquisition')->json('data'))->toBe([]);
})->with([
    'a disconnected synced copy' => true,
    'a copy on no record' => false,
]);

it('says which level a pending request of the teammate asks for', function (): void {
    $account = ($this->mailbox)($this->user);
    $teammate = ($this->teammate)();
    $email = ($this->email)($this->person, ['connected_account_id' => $account->getKey(), 'privacy_tier' => EmailPrivacyTier::METADATA_ONLY]);
    EmailAccessRequest::factory()->pending()->forTier(EmailPrivacyTier::FULL)->create(['email_id' => $email->getKey(), 'requester_id' => $teammate->id, 'owner_id' => $this->user->id]);

    $this->actingAs($teammate);

    recordEmailsOf($this->person)->assertJsonPath('data.0.ask.request.level', __('filament/notifications/email-access-requested.level.full'));
});
