<?php

declare(strict_types=1);

use App\Enums\CreationSource;
use App\Jobs\FetchFaviconForCompany;
use App\Models\ActivityLog\Activity;
use App\Models\Company;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomFields\Services\TenantContextService;
use Relaticle\EmailIntegration\Actions\AutoCreateCompanyAction;
use Relaticle\EmailIntegration\Actions\AutoCreatePersonAction;
use Relaticle\EmailIntegration\Actions\LinkEmailAction;
use Relaticle\EmailIntegration\Actions\LinkEmailToRecord;
use Relaticle\EmailIntegration\Actions\UnlinkEmailFromRecord;
use Relaticle\EmailIntegration\Enums\ContactCreationMode;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailBlocklist;
use Relaticle\EmailIntegration\Models\EmailLinkSuppression;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Models\PublicEmailDomain;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;
use Relaticle\EmailIntegration\Support\PersonEmailMatcher;

mutates(LinkEmailAction::class);
mutates(AutoCreatePersonAction::class);
mutates(AutoCreateCompanyAction::class);
mutates(PersonEmailMatcher::class);
mutates(UnlinkEmailFromRecord::class);
mutates(EmailLinkSuppression::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);

    $this->account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));
});

function makeLinkEmail(array $overrides = []): Email
{
    return Email::factory()->create(array_merge([
        'workspace_id' => test()->workspace->id,
        'user_id' => test()->user->id,
        'connected_account_id' => test()->account->getKey(),
    ], $overrides));
}

it('links email to an existing company matched by domain', function (): void {
    $domainsField = CustomField::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'company')
        ->where('code', 'domains')
        ->first();

    $company = Company::create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Acme',
        'creator_id' => $this->user->id,
    ]);

    if ($domainsField) {
        $company->saveCustomFieldValue($domainsField, 'https://acme.com', $this->workspace);
    }

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'contact@acme.com',
    ]);

    app(LinkEmailAction::class)->execute($email);

    if ($domainsField) {
        expect($email->companies()->where('companies.id', $company->getKey())->exists())->toBeTrue();
    } else {
        $this->markTestSkipped('No domains custom field seeded for this team.');
    }
});

it('does not match a company on a substring domain collision', function (): void {
    $domainsField = CustomField::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'company')
        ->where('code', 'domains')
        ->first();

    if (! $domainsField) {
        $this->markTestSkipped('No domains custom field seeded for this team.');
    }

    $company = Company::create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Acme AU',
        'creator_id' => $this->user->id,
    ]);

    $company->saveCustomFieldValue($domainsField, 'https://acme.com.au', $this->workspace);

    $email = makeLinkEmail();

    // Sender is acme.co — must NOT collide with the stored acme.com.au domain.
    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'contact@acme.co',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect($email->companies()->where('companies.id', $company->getKey())->exists())->toBeFalse();
});

it('does not treat LIKE wildcards in the sender domain as a match', function (): void {
    $domainsField = CustomField::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'company')
        ->where('code', 'domains')
        ->first();

    if (! $domainsField) {
        $this->markTestSkipped('No domains custom field seeded for this team.');
    }

    $company = Company::create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Wildcard Co',
        'creator_id' => $this->user->id,
    ]);

    $company->saveCustomFieldValue($domainsField, 'https://wildcard.com', $this->workspace);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'spoof@wild_ard.com',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect($email->companies()->where('companies.id', $company->getKey())->exists())->toBeFalse();
});

it('skips company matching for public email domains', function (): void {
    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'person@gmail.com',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect($email->companies()->count())->toBe(0);
});

it('skips company matching for team-specific public domains', function (): void {
    PublicEmailDomain::factory()->create([
        'workspace_id' => $this->workspace->id,
        'domain' => 'internal-mailer.com',
    ]);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'noreply@internal-mailer.com',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect($email->companies()->count())->toBe(0);
});

it('links email to an existing person matched by email custom field', function (): void {
    $emailField = CustomField::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'people')
        ->where('code', 'emails')
        ->first();

    if (! $emailField) {
        $this->markTestSkipped('No emails custom field seeded for this team.');
    }

    $person = People::create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Jane Doe',
        'creator_id' => $this->user->id,
    ]);

    $person->saveCustomFieldValue($emailField, ['jane@external.com'], $this->workspace);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'jane@external.com',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect($email->people()->where('people.id', $person->getKey())->exists())->toBeTrue();
});

it('links email to an existing person when the stored address differs only by case', function (): void {
    $this->workspace->update(['contact_creation_mode' => ContactCreationMode::None]);

    $emailField = CustomField::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'people')
        ->where('code', 'emails')
        ->first();

    if (! $emailField) {
        $this->markTestSkipped('No emails custom field seeded for this team.');
    }

    $person = People::create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Jane Doe',
        'creator_id' => $this->user->id,
    ]);

    $person->saveCustomFieldValue($emailField, ['Jane@External.COM'], $this->workspace);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'jane@external.com',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect($email->people()->where('people.id', $person->getKey())->exists())->toBeTrue();
});

it('updates participant contact_id when linked to a person', function (): void {
    $emailField = CustomField::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'people')
        ->where('code', 'emails')
        ->first();

    if (! $emailField) {
        $this->markTestSkipped('No emails custom field seeded for this team.');
    }

    $person = People::create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Bob Smith',
        'creator_id' => $this->user->id,
    ]);

    $person->saveCustomFieldValue($emailField, ['bob@partner.com'], $this->workspace);

    $email = makeLinkEmail();

    $participant = EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'bob@partner.com',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect($participant->fresh()->contact_id)->toBe($person->getKey());
});

it('does not auto-create companies when auto_create_companies is false', function (): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => false,
    ]);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'unknown@unknowncorp.com',
    ]);

    $countBefore = Company::where('workspace_id', $this->workspace->id)->count();

    app(LinkEmailAction::class)->execute($email);

    expect(Company::where('workspace_id', $this->workspace->id)->count())->toBe($countBefore);
});

it('does not auto-create a company when record creation is None', function (): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::None,
        'auto_create_companies' => true,
    ]);

    $email = makeLinkEmail(['direction' => EmailDirection::OUTBOUND]);

    EmailParticipant::factory()->to()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'prospect@none-corp.com',
    ]);

    $countBefore = Company::where('workspace_id', $this->workspace->id)->count();

    app(LinkEmailAction::class)->execute($email);

    expect(Company::where('workspace_id', $this->workspace->id)->count())->toBe($countBefore);
});

it('does not auto-create a company in Selective mode for inbound-only addresses', function (): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::Selective,
        'auto_create_companies' => true,
    ]);

    $email = makeLinkEmail(['direction' => EmailDirection::INBOUND]);

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'inbound@selective-corp.com',
    ]);

    $countBefore = Company::where('workspace_id', $this->workspace->id)->count();

    app(LinkEmailAction::class)->execute($email);

    expect(Company::where('workspace_id', $this->workspace->id)->count())->toBe($countBefore);
});

it('auto-creates a company in Selective mode for outbound addresses', function (): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::Selective,
        'auto_create_companies' => true,
    ]);

    $email = makeLinkEmail(['direction' => EmailDirection::OUTBOUND]);

    EmailParticipant::factory()->to()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'prospect@selective-corp.com',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect(Company::where('workspace_id', $this->workspace->id)->where('name', 'Selective-corp')->exists())->toBeTrue();
});

it('does not auto-create a company when the person already exists', function (): void {
    $emailField = CustomField::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'people')
        ->where('code', 'emails')
        ->first();

    if (! $emailField) {
        $this->markTestSkipped('No emails custom field seeded for this team.');
    }

    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    $person = People::create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Known Contact',
        'creator_id' => $this->user->id,
    ]);
    $person->saveCustomFieldValue($emailField, ['known@orphan-corp.com'], $this->workspace);

    $countBefore = Company::where('workspace_id', $this->workspace->id)->count();

    $email = makeLinkEmail();
    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'known@orphan-corp.com',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect(Company::where('workspace_id', $this->workspace->id)->count())->toBe($countBefore);
});

it('does not auto-create a company for a regional consumer mail domain', function (string $address): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    $countBefore = Company::where('workspace_id', $this->workspace->id)->count();

    $email = makeLinkEmail();
    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => $address,
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect(Company::where('workspace_id', $this->workspace->id)->count())->toBe($countBefore);
})->with([
    'kunde@gmx.de',
    'kunde@web.de',
    'kunde@t-online.de',
    'kunde@email.de',
    'client@yahoo.fr',
    'client@hotmail.fr',
    'client@orange.fr',
    'klient@mail.ru',
    'cliente@bol.com.br',
]);

it('does not auto-create a company for a www-prefixed public domain', function (): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    $countBefore = Company::where('workspace_id', $this->workspace->id)->count();

    $email = makeLinkEmail();
    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'user@www.gmail.com',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect(Company::where('workspace_id', $this->workspace->id)->count())->toBe($countBefore);
});

it('does not auto-create a company for a www-prefixed configured public domain', function (): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    config()->set('email-integration.public_domains', [
        ...((array) config('email-integration.public_domains', [])),
        'www.example.com',
    ]);

    $countBefore = Company::where('workspace_id', $this->workspace->id)->count();

    $email = makeLinkEmail();
    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'user@www.example.com',
        'name' => 'Public Domain Contact',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect(Company::where('workspace_id', $this->workspace->id)->count())->toBe($countBefore)
        ->and(People::where('workspace_id', $this->workspace->id)->where('name', 'Public Domain Contact')->exists())->toBeTrue();
});

it('does not auto-create a company for a www-prefixed team public domain', function (): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    PublicEmailDomain::factory()->create([
        'workspace_id' => $this->workspace->id,
        'domain' => 'www.example.com',
    ]);

    $countBefore = Company::where('workspace_id', $this->workspace->id)->count();

    $email = makeLinkEmail();
    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'user@www.example.com',
        'name' => 'Team Public Domain Contact',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect(Company::where('workspace_id', $this->workspace->id)->count())->toBe($countBefore)
        ->and(People::where('workspace_id', $this->workspace->id)->where('name', 'Team Public Domain Contact')->exists())->toBeTrue();
});

it('auto-creates a company when auto_create_companies is true', function (): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'contact@brandnewcorp.com',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect(Company::where('workspace_id', $this->workspace->id)->where('name', 'Brandnewcorp')->exists())->toBeTrue();
});

it('derives the company name from the registrable domain, not a mail subdomain', function (): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'john@email.anthropic.com',
    ]);

    app(LinkEmailAction::class)->execute($email);

    $company = Company::where('workspace_id', $this->workspace->id)
        ->where('name', 'Anthropic')
        ->with('customFieldValues.customField')
        ->first();

    expect($company)->not->toBeNull()
        ->and(Company::where('workspace_id', $this->workspace->id)->where('name', 'Email')->exists())->toBeFalse();

    $domainsField = CustomField::query()
        ->where('tenant_id', $this->workspace->id)
        ->where('entity_type', 'company')
        ->where('code', 'domains')
        ->first();

    expect($domainsField)->not->toBeNull();
    expect($company->getCustomFieldValue($domainsField))
        ->toContain('email.anthropic.com')
        ->not->toContain('anthropic.com');
});

it('derives the company name from the registrable label across TLD shapes', function (string $address, string $expected): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => $address,
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect(Company::where('workspace_id', $this->workspace->id)->where('name', $expected)->exists())->toBeTrue();
})->with([
    'plain TLD' => ['john@acme.com', 'Acme'],
    'mail subdomain' => ['john@mail.acme.io', 'Acme'],
    'two-label TLD (co.uk)' => ['john@acme.co.uk', 'Acme'],
    'subdomain + two-label TLD' => ['john@mail.acme.co.uk', 'Acme'],
    'two-label TLD (co.us)' => ['john@acme.co.us', 'Acme'],
    'three-label suffix (k12.ak.us)' => ['john@acme.k12.ak.us', 'Acme'],
    'unknown new TLD' => ['john@acme.xyz', 'Acme'],
]);

it('does not auto-create a company for a no-reply / automated sender', function (): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'notice@email.anthropic.com',
    ]);

    $countBefore = Company::where('workspace_id', $this->workspace->id)->count();

    app(LinkEmailAction::class)->execute($email);

    expect(Company::where('workspace_id', $this->workspace->id)->count())->toBe($countBefore);
});

it('does not auto-create a person for a no-reply / automated sender', function (): void {
    $this->workspace->update(['contact_creation_mode' => ContactCreationMode::All]);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'noreply@partner.com',
        'name' => 'Partner Notifications',
    ]);

    $countBefore = People::where('workspace_id', $this->workspace->id)->count();

    app(LinkEmailAction::class)->execute($email);

    expect(People::where('workspace_id', $this->workspace->id)->count())->toBe($countBefore);
});

it('seeds an auto-created company with a protocol-less domain and ICP set to false', function (): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'contact@brandnewcorp.com',
    ]);

    app(LinkEmailAction::class)->execute($email);

    $company = Company::where('workspace_id', $this->workspace->id)
        ->where('name', 'Brandnewcorp')
        ->with('customFieldValues.customField')
        ->firstOrFail();

    $domainsField = CustomField::query()
        ->where('tenant_id', $this->workspace->id)
        ->where('entity_type', 'company')
        ->where('code', 'domains')
        ->first();

    $icpField = CustomField::query()
        ->where('tenant_id', $this->workspace->id)
        ->where('entity_type', 'company')
        ->where('code', 'icp')
        ->first();

    if ($domainsField) {
        expect($company->getCustomFieldValue($domainsField))
            ->toContain('brandnewcorp.com')
            ->not->toContain('https://');
    }

    if ($icpField) {
        expect($company->getCustomFieldValue($icpField))->toBeFalse();
    }
});

it('creates distinct companies for different subdomains of the same apex', function (): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    foreach (['a@accounts.printtest.com', 'b@ideas.printtest.com'] as $address) {
        $email = makeLinkEmail();
        EmailParticipant::factory()->from()->create([
            'email_id' => $email->getKey(),
            'email_address' => $address,
        ]);
        app(LinkEmailAction::class)->execute($email);
    }

    $domainsField = CustomField::query()
        ->where('tenant_id', $this->workspace->id)
        ->where('entity_type', 'company')
        ->where('code', 'domains')
        ->first();

    $companies = Company::where('workspace_id', $this->workspace->id)
        ->where('creation_source', CreationSource::MAILBOX)
        ->where('name', 'Printtest')
        ->with('customFieldValues.customField')
        ->get();

    expect($companies)->toHaveCount(2);
    expect($domainsField)->not->toBeNull();

    $stored = $companies
        ->map(fn (Company $company): string => json_encode($company->getCustomFieldValue($domainsField)) ?: '')
        ->implode(' ');

    expect($stored)->toContain('accounts.printtest.com');
    expect($stored)->toContain('ideas.printtest.com');
});

it('reuses one company when the host only differs by a www prefix', function (): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    $first = makeLinkEmail();
    EmailParticipant::factory()->from()->create([
        'email_id' => $first->getKey(),
        'email_address' => 'hello@cap.so',
    ]);
    app(LinkEmailAction::class)->execute($first);

    $second = makeLinkEmail();
    EmailParticipant::factory()->from()->create([
        'email_id' => $second->getKey(),
        'email_address' => 'alerts@www.cap.so',
    ]);
    app(LinkEmailAction::class)->execute($second);

    expect(Company::where('workspace_id', $this->workspace->id)
        ->where('creation_source', CreationSource::MAILBOX)
        ->where('name', 'Cap')
        ->count())->toBe(1);
});

it('does not create a duplicate company when the domain is already owned', function (): void {
    $action = app(AutoCreateCompanyAction::class);

    $first = $action->execute('brandnewcorp.com', $this->workspace->id);
    $second = $action->execute('brandnewcorp.com', $this->workspace->id);

    expect($second->getKey())->toBe($first->getKey());
    expect(Company::where('workspace_id', $this->workspace->id)->where('name', 'Brandnewcorp')->count())->toBe(1);
});

it('creates distinct companies for a mail subdomain and the apex domain', function (): void {
    $action = app(AutoCreateCompanyAction::class);

    $first = $action->execute('cap.so', $this->workspace->id);
    $second = $action->execute('send.cap.so', $this->workspace->id);

    expect($second->getKey())->not->toBe($first->getKey());
    expect(Company::where('workspace_id', $this->workspace->id)->where('name', 'Cap')->count())->toBe(2);
});

it('creates distinct companies when a subdomain is stored before the apex', function (): void {
    $action = app(AutoCreateCompanyAction::class);

    $subdomain = $action->execute('send.cap.so', $this->workspace->id);
    $apex = $action->execute('cap.so', $this->workspace->id);

    expect($apex->getKey())->not->toBe($subdomain->getKey());
    expect(Company::where('workspace_id', $this->workspace->id)->where('name', 'Cap')->count())->toBe(2);
});

it('does not attach a parent company to a subdomain sender when creation is off', function (): void {
    $domainsField = CustomField::query()
        ->where('tenant_id', $this->workspace->id)
        ->where('entity_type', 'company')
        ->where('code', 'domains')
        ->first();

    expect($domainsField)->not->toBeNull();

    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => false,
    ]);

    $company = Company::create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Cap',
        'creator_id' => $this->user->id,
    ]);
    $company->saveCustomFieldValue($domainsField, 'www.cap.so', $this->workspace);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'alerts@send.cap.so',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect($email->companies()->where('companies.id', $company->getKey())->exists())->toBeFalse();
});

it('reuses an existing company that already owns the domain instead of creating one', function (): void {
    $domainsField = CustomField::query()
        ->where('tenant_id', $this->workspace->id)
        ->where('entity_type', 'company')
        ->where('code', 'domains')
        ->first();

    if (! $domainsField) {
        $this->markTestSkipped('No domains custom field seeded for this team.');
    }

    $existing = Company::factory()->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Acme Corp',
    ]);
    $existing->saveCustomFieldValue($domainsField, 'https://acme.com', $this->workspace);

    $resolved = app(AutoCreateCompanyAction::class)->execute('acme.com', $this->workspace->id);

    expect($resolved->getKey())->toBe($existing->getKey());
    expect(Company::where('workspace_id', $this->workspace->id)->where('name', 'Acme')->exists())->toBeFalse();
});

it('creates distinct companies for same-named domains with different TLDs and preserves the first domain', function (): void {
    $domainsField = CustomField::query()
        ->where('tenant_id', $this->workspace->id)
        ->where('entity_type', 'company')
        ->where('code', 'domains')
        ->first();

    if (! $domainsField) {
        $this->markTestSkipped('No domains custom field seeded for this team.');
    }

    $action = app(AutoCreateCompanyAction::class);

    $first = $action->execute('acme.com', $this->workspace->id);
    $second = $action->execute('acme.org', $this->workspace->id);

    // Two distinct companies — same first label, different TLD must not dedup.
    expect($second->getKey())->not->toBe($first->getKey());
    expect(Company::where('workspace_id', $this->workspace->id)
        ->where('creation_source', CreationSource::MAILBOX)
        ->count())->toBe(2);

    // acme.com's domain is intact, not clobbered by acme.org.
    $firstFresh = Company::with('customFieldValues.customField')->findOrFail($first->getKey());
    $secondFresh = Company::with('customFieldValues.customField')->findOrFail($second->getKey());
    expect($firstFresh->getCustomFieldValue($domainsField))->toContain('acme.com');
    expect($secondFresh->getCustomFieldValue($domainsField))->toContain('acme.org');
});

it('does not auto-create a person when contact_creation_mode is None', function (): void {
    $this->workspace->update(['contact_creation_mode' => ContactCreationMode::None]);

    $countBefore = People::where('workspace_id', $this->workspace->id)->count();

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'newperson@external.com',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect(People::where('workspace_id', $this->workspace->id)->count())->toBe($countBefore);
});

it('auto-creates a person when contact_creation_mode is All', function (): void {
    $this->workspace->update(['contact_creation_mode' => ContactCreationMode::All]);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'newcontact@partner.com',
        'name' => 'New Contact',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect(People::where('workspace_id', $this->workspace->id)->where('name', 'New Contact')->exists())->toBeTrue();
});

it('queues a logo fetch for an auto-created company', function (): void {
    Bus::fake([FetchFaviconForCompany::class]);
    config()->set('services.logo_finder.url', 'https://logos.example.test');
    config()->set('services.logo_finder.key', 'worker-secret');

    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'contact@brandnewcorp.com',
    ]);

    app(LinkEmailAction::class)->execute($email);

    $company = Company::query()->where('workspace_id', $this->workspace->id)->where('name', 'Brandnewcorp')->firstOrFail();

    Bus::assertDispatched(FetchFaviconForCompany::class, fn (FetchFaviconForCompany $job): bool => $job->company->is($company));
});

it('writes only its own workspace fields on an auto-created company when no tenant is set', function (): void {
    Bus::fake([FetchFaviconForCompany::class]);
    User::factory()->withWorkspace()->create();
    Filament::setTenant(null);

    $company = app(AutoCreateCompanyAction::class)->execute('brandnewcorp.com', $this->workspace->id);

    $fieldTenantIds = CustomFieldValue::query()
        ->withoutGlobalScopes()
        ->whereMorphedTo('entity', $company)
        ->with(['customField' => fn (BelongsTo $field): BelongsTo => $field->withoutGlobalScopes()])
        ->get()
        ->map(fn (CustomFieldValue $value): string => $value->customField->tenant_id)
        ->unique()
        ->values()
        ->all();

    expect($fieldTenantIds)->toBe([$this->workspace->id])
        ->and(TenantContextService::getCurrentTenantId())->toBeNull();
});

it('records auto-created people and companies and their activity as mailbox sync', function (): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'dana@northwind.io',
        'name' => 'Dana Reyes',
    ]);

    app(LinkEmailAction::class)->execute($email);

    $person = People::query()->where('workspace_id', $this->workspace->id)->where('name', 'Dana Reyes')->firstOrFail();
    $company = Company::query()->where('workspace_id', $this->workspace->id)->where('name', 'Northwind')->firstOrFail();

    $sources = Activity::withoutGlobalScopes()
        ->whereIn('subject_id', [$person->getKey(), $company->getKey()])
        ->get()
        ->map(fn (Activity $activity): ?CreationSource => $activity->source)
        ->unique()
        ->values()
        ->all();

    expect($person->creation_source)->toBe(CreationSource::MAILBOX)
        ->and($company->creation_source)->toBe(CreationSource::MAILBOX)
        ->and($sources)->toBe([CreationSource::MAILBOX]);
});

it('does not auto-create a person for a workspace-blocked address', function (): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    WorkspaceEmailBlocklist::factory()->blocked()->email('blocked@partner.com')->create([
        'workspace_id' => $this->workspace->id,
        'created_by' => $this->user->id,
    ]);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'blocked@partner.com',
        'name' => 'Blocked Contact',
    ]);

    $companyCountBefore = Company::where('workspace_id', $this->workspace->id)->count();

    app(LinkEmailAction::class)->execute($email);

    expect(People::where('workspace_id', $this->workspace->id)->where('name', 'Blocked Contact')->exists())->toBeFalse();
    expect(Company::where('workspace_id', $this->workspace->id)->count())->toBe($companyCountBefore);
});

it('still auto-creates a person for a protected address', function (): void {
    $this->workspace->update(['contact_creation_mode' => ContactCreationMode::All]);

    WorkspaceEmailBlocklist::factory()->protected()->email('vip@partner.com')->create([
        'workspace_id' => $this->workspace->id,
        'created_by' => $this->user->id,
    ]);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'vip@partner.com',
        'name' => 'Protected Contact',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect(People::where('workspace_id', $this->workspace->id)->where('name', 'Protected Contact')->exists())->toBeTrue();
});

it('does not auto-create a person or company for a colleague on the workspace domain', function (): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);
    $this->user->update(['email' => 'owner@ownco.com']);
    $companyCountBefore = Company::where('workspace_id', $this->workspace->id)->count();

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'colleague@ownco.com',
        'name' => 'Colleague',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect(People::where('workspace_id', $this->workspace->id)->where('name', 'Colleague')->exists())->toBeFalse()
        ->and(Company::where('workspace_id', $this->workspace->id)->count())->toBe($companyCountBefore);
});

it('still links a colleague on the workspace domain to an existing person', function (): void {
    $this->user->update(['email' => 'owner@ownco.com']);

    $emailField = CustomField::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'people')
        ->where('code', 'emails')
        ->firstOrFail();

    $person = People::create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Colleague',
        'creator_id' => $this->user->id,
    ]);
    $person->saveCustomFieldValue($emailField, ['colleague@ownco.com'], $this->workspace);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'colleague@ownco.com',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect($email->people()->whereKey($person->getKey())->exists())->toBeTrue();
});

it('does not auto-create a person for a mailbox-blocklisted address', function (): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    EmailBlocklist::factory()->email('spam@badactor.com')->create([
        'user_id' => $this->user->id,
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->getKey(),
    ]);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'spam@badactor.com',
        'name' => 'Spam Sender',
    ]);

    $companyCountBefore = Company::where('workspace_id', $this->workspace->id)->count();

    app(LinkEmailAction::class)->execute($email);

    expect(People::where('workspace_id', $this->workspace->id)->where('name', 'Spam Sender')->exists())->toBeFalse();
    expect(Company::where('workspace_id', $this->workspace->id)->count())->toBe($companyCountBefore);
});

it('auto-creates other participants when one address is blocked', function (): void {
    $this->workspace->update(['contact_creation_mode' => ContactCreationMode::All]);

    WorkspaceEmailBlocklist::factory()->blocked()->email('blocked@partner.com')->create([
        'workspace_id' => $this->workspace->id,
        'created_by' => $this->user->id,
    ]);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'blocked@partner.com',
        'name' => 'Blocked Contact',
    ]);
    EmailParticipant::factory()->to()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'customer@acme.com',
        'name' => 'Real Customer',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect(People::where('workspace_id', $this->workspace->id)->where('name', 'Blocked Contact')->exists())->toBeFalse()
        ->and(People::where('workspace_id', $this->workspace->id)->where('name', 'Real Customer')->exists())->toBeTrue();
});

it('does not auto-create a company for a workspace-blocked domain', function (): void {
    $this->workspace->update(['auto_create_companies' => true]);

    WorkspaceEmailBlocklist::factory()->blocked()->domain('blockedcorp.com')->create([
        'workspace_id' => $this->workspace->id,
        'created_by' => $this->user->id,
    ]);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'anyone@blockedcorp.com',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect(Company::where('workspace_id', $this->workspace->id)->where('name', 'Blockedcorp')->exists())->toBeFalse();
});

it('creates distinct people for participants sharing a display name but different emails', function (): void {
    $this->workspace->update(['contact_creation_mode' => ContactCreationMode::All]);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'john@a-corp.com',
        'name' => 'John Smith',
    ]);
    EmailParticipant::factory()->to()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'john@b-corp.com',
        'name' => 'John Smith',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect(People::where('workspace_id', $this->workspace->id)->where('name', 'John Smith')->count())->toBe(2);
});

it('does not duplicate a person when the same address appears on multiple participants', function (): void {
    $this->workspace->update(['contact_creation_mode' => ContactCreationMode::All]);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'dup@partner.com',
        'name' => 'Dup Person',
    ]);
    EmailParticipant::factory()->cc()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'dup@partner.com',
        'name' => 'Dup Person',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect(People::where('workspace_id', $this->workspace->id)->where('name', 'Dup Person')->count())->toBe(1);
});

it('does not auto-create a person when Selective and the address has only inbound mail', function (): void {
    $this->workspace->update(['contact_creation_mode' => ContactCreationMode::Selective]);

    $inboundEmail = makeLinkEmail(['direction' => EmailDirection::INBOUND]);

    EmailParticipant::factory()->from()->create([
        'email_id' => $inboundEmail->getKey(),
        'email_address' => 'inbound-only@partner.com',
    ]);

    $countBefore = People::where('workspace_id', $this->workspace->id)->count();

    $newEmail = makeLinkEmail(['direction' => EmailDirection::INBOUND]);

    EmailParticipant::factory()->from()->create([
        'email_id' => $newEmail->getKey(),
        'email_address' => 'inbound-only@partner.com',
    ]);

    app(LinkEmailAction::class)->execute($newEmail);

    expect(People::where('workspace_id', $this->workspace->id)->count())->toBe($countBefore);
});

it('does not auto-create people or companies for internal email', function (): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    $teammate = User::factory()->create();
    $this->workspace->users()->attach($teammate, ['role' => 'member']);

    $peopleBefore = People::where('workspace_id', $this->workspace->id)->count();
    $companiesBefore = Company::where('workspace_id', $this->workspace->id)->count();

    $email = makeLinkEmail(['is_internal' => true]);

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => $this->user->email,
    ]);
    EmailParticipant::factory()->to()->create([
        'email_id' => $email->getKey(),
        'email_address' => $teammate->email,
        'name' => 'Teammate',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect(People::where('workspace_id', $this->workspace->id)->count())->toBe($peopleBefore)
        ->and(Company::where('workspace_id', $this->workspace->id)->count())->toBe($companiesBefore);
});

it('does not auto-create a person when Selective outbound only reaches a teammate', function (): void {
    $this->workspace->update(['contact_creation_mode' => ContactCreationMode::Selective]);

    $teammate = User::factory()->create();
    $this->workspace->users()->attach($teammate, ['role' => 'member']);

    $countBefore = People::where('workspace_id', $this->workspace->id)->count();

    $email = makeLinkEmail(['direction' => EmailDirection::OUTBOUND]);

    EmailParticipant::factory()->to()->create([
        'email_id' => $email->getKey(),
        'email_address' => $teammate->email,
        'name' => 'Teammate',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect(People::where('workspace_id', $this->workspace->id)->count())->toBe($countBefore);
});

it('auto-creates a person and company on the first outbound email in Selective mode', function (): void {
    $this->workspace->update([
        'contact_creation_mode' => ContactCreationMode::Selective,
        'auto_create_companies' => true,
    ]);

    $email = makeLinkEmail(['direction' => EmailDirection::OUTBOUND]);

    EmailParticipant::factory()->to()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'jane@acme.com',
        'name' => 'Jane Prospect',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect(People::where('workspace_id', $this->workspace->id)->where('name', 'Jane Prospect')->exists())->toBeTrue()
        ->and(Company::where('workspace_id', $this->workspace->id)->where('name', 'Acme')->exists())->toBeTrue();
});

it('creates a person in Selective mode when a teammate already sent to the address', function (): void {
    $this->workspace->update(['contact_creation_mode' => ContactCreationMode::Selective]);

    $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($teammate, ['role' => 'member']);

    $teammateAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
    ]));

    $address = 'shared@partner.com';

    $teammateOutbound = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
        'connected_account_id' => $teammateAccount->getKey(),
        'direction' => EmailDirection::OUTBOUND,
    ]);
    EmailParticipant::factory()->to()->create([
        'email_id' => $teammateOutbound->getKey(),
        'email_address' => $address,
    ]);

    $inbound = makeLinkEmail(['direction' => EmailDirection::INBOUND]);
    EmailParticipant::factory()->from()->create([
        'email_id' => $inbound->getKey(),
        'email_address' => $address,
        'name' => 'Shared Contact',
    ]);

    app(LinkEmailAction::class)->execute($inbound);

    expect(People::where('workspace_id', $this->workspace->id)->where('name', 'Shared Contact')->exists())->toBeTrue();
});

it('creates a person in Selective mode when outbound history is on a disconnected account', function (): void {
    $this->workspace->update(['contact_creation_mode' => ContactCreationMode::Selective]);

    $disconnectedAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));

    $address = 'history@partner.com';

    $outbound = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $disconnectedAccount->getKey(),
        'direction' => EmailDirection::OUTBOUND,
    ]);
    EmailParticipant::factory()->to()->create([
        'email_id' => $outbound->getKey(),
        'email_address' => $address,
    ]);

    $disconnectedAccount->delete();

    $inbound = makeLinkEmail(['direction' => EmailDirection::INBOUND]);
    EmailParticipant::factory()->from()->create([
        'email_id' => $inbound->getKey(),
        'email_address' => $address,
        'name' => 'History Contact',
    ]);

    app(LinkEmailAction::class)->execute($inbound);

    expect(People::where('workspace_id', $this->workspace->id)->where('name', 'History Contact')->exists())->toBeTrue();
});

it('increments person email_count when linked', function (): void {
    $emailField = CustomField::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'people')
        ->where('code', 'emails')
        ->first();

    if (! $emailField) {
        $this->markTestSkipped('No emails custom field seeded for this team.');
    }

    $person = People::create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Metric Person',
        'creator_id' => $this->user->id,
        'email_count' => 0,
    ]);

    $person->saveCustomFieldValue($emailField, ['metric@company.com'], $this->workspace);

    $email = makeLinkEmail(['direction' => EmailDirection::INBOUND]);

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'metric@company.com',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect($person->fresh()->email_count)->toBe(1)
        ->and($person->fresh()->inbound_email_count)->toBe(1)
        ->and($person->fresh()->outbound_email_count)->toBe(0);
});

it('does not increment person email_count when the same email is linked again', function (): void {
    $emailField = CustomField::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'people')
        ->where('code', 'emails')
        ->first();

    if (! $emailField) {
        $this->markTestSkipped('No emails custom field seeded for this team.');
    }

    $person = People::create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Metric Person',
        'creator_id' => $this->user->id,
        'email_count' => 0,
    ]);

    $person->saveCustomFieldValue($emailField, ['metric@company.com'], $this->workspace);

    $email = makeLinkEmail(['direction' => EmailDirection::INBOUND]);

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'metric@company.com',
    ]);

    $action = app(LinkEmailAction::class);
    $action->execute($email);
    $action->execute($email);

    expect($person->fresh()->email_count)->toBe(1)
        ->and($person->fresh()->inbound_email_count)->toBe(1);
});

it('does not increment person email_count when the same email is reapplied', function (): void {
    $emailField = CustomField::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'people')
        ->where('code', 'emails')
        ->first();

    if (! $emailField) {
        $this->markTestSkipped('No emails custom field seeded for this team.');
    }

    $person = People::create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Reapply Metric Person',
        'creator_id' => $this->user->id,
        'email_count' => 0,
    ]);

    $person->saveCustomFieldValue($emailField, ['reapply-metric@company.com'], $this->workspace);

    $email = makeLinkEmail(['direction' => EmailDirection::INBOUND]);

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'reapply-metric@company.com',
    ]);

    $action = app(LinkEmailAction::class);
    $action->execute($email);
    $action->reapply($email);

    expect($person->fresh()->email_count)->toBe(1)
        ->and($person->fresh()->inbound_email_count)->toBe(1);
});

it('also links email to opportunity via person relationship', function (): void {
    $emailField = CustomField::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'people')
        ->where('code', 'emails')
        ->first();

    if (! $emailField) {
        $this->markTestSkipped('No emails custom field seeded for this team.');
    }

    $person = People::create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Opportunity Contact',
        'creator_id' => $this->user->id,
    ]);

    $person->saveCustomFieldValue($emailField, ['opp@partner.com'], $this->workspace);

    $opportunity = Opportunity::create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Big Deal',
        'contact_id' => $person->getKey(),
        'creator_id' => $this->user->id,
    ]);

    $email = makeLinkEmail();

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'opp@partner.com',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect($email->opportunities()->where('opportunities.id', $opportunity->getKey())->exists())->toBeTrue();
});

it('does not link a company again after a user unlinked it, on sync or history import', function (): void {
    $company = makeAcmeCompanyWithDomain();
    $email = makeLinkEmail();
    EmailParticipant::factory()->from()->create(['email_id' => $email->getKey(), 'email_address' => 'ceo@acme.com']);
    resolve(LinkEmailAction::class)->execute($email);

    resolve(UnlinkEmailFromRecord::class)->execute($this->user, $email, $company);
    resolve(LinkEmailAction::class)->reapply($email->fresh());

    expect($email->companies()->whereKey($company->getKey())->exists())->toBeFalse()
        ->and(EmailLinkSuppression::query()->where('email_id', $email->getKey())->count())->toBe(1);
});

it('does not link a later reply in the same conversation to the record a user unlinked', function (): void {
    $company = makeAcmeCompanyWithDomain();
    $first = makeLinkEmail(['conversation_key' => 'acme-renewal']);
    EmailParticipant::factory()->from()->create(['email_id' => $first->getKey(), 'email_address' => 'ceo@acme.com']);
    resolve(LinkEmailAction::class)->execute($first);
    resolve(UnlinkEmailFromRecord::class)->execute($this->user, $first, $company);

    $reply = makeLinkEmail(['conversation_key' => 'acme-renewal']);
    $elsewhere = makeLinkEmail(['conversation_key' => 'acme-onboarding']);

    foreach ([$reply, $elsewhere] as $email) {
        EmailParticipant::factory()->from()->create(['email_id' => $email->getKey(), 'email_address' => 'ceo@acme.com']);
        resolve(LinkEmailAction::class)->execute($email);
    }

    expect($reply->companies()->whereKey($company->getKey())->exists())->toBeFalse()
        ->and($elsewhere->companies()->whereKey($company->getKey())->exists())->toBeTrue()
        ->and($company->fresh()->email_count)->toBe(1);
});

it('links a later reply when a teammate unlinked their copy and the user pinned theirs', function (): void {
    $company = makeAcmeCompanyWithDomain();
    $bob = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($bob, ['role' => 'member']);
    $bobsAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $bob->id]));
    $alices = makeLinkEmail(['conversation_key' => 'acme-renewal']);
    $bobs = makeLinkEmail(['conversation_key' => 'acme-renewal', 'user_id' => $bob->id, 'connected_account_id' => $bobsAccount->getKey()]);

    foreach ([$alices, $bobs] as $copy) {
        EmailParticipant::factory()->from()->create(['email_id' => $copy->getKey(), 'email_address' => 'ceo@acme.com']);
        resolve(LinkEmailAction::class)->execute($copy);
    }

    resolve(UnlinkEmailFromRecord::class)->execute($bob, $bobs, $company);
    resolve(LinkEmailToRecord::class)->execute($this->user, $alices, $company);

    $reply = makeLinkEmail(['conversation_key' => 'acme-renewal']);
    EmailParticipant::factory()->from()->create(['email_id' => $reply->getKey(), 'email_address' => 'ceo@acme.com']);
    resolve(LinkEmailAction::class)->execute($reply);

    expect($reply->companies()->whereKey($company->getKey())->exists())->toBeTrue()
        ->and($bobs->companies()->whereKey($company->getKey())->exists())->toBeFalse()
        ->and(Email::query()->onRecord($company)->pluck('id')->all())->toContain($alices->getKey(), $reply->getKey());
});

it('keeps an unlink to its conversation when another conversation holds the same message id', function (): void {
    $company = makeAcmeCompanyWithDomain();
    $unlinked = makeLinkEmail(['conversation_key' => 'acme-renewal', 'rfc_message_id' => '<deal@acme.com>']);
    $secondMailbox = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->user->id]));
    $elsewhere = makeLinkEmail(['conversation_key' => 'acme-forward', 'rfc_message_id' => '<deal@acme.com>', 'connected_account_id' => $secondMailbox->getKey()]);
    EmailParticipant::factory()->from()->create(['email_id' => $unlinked->getKey(), 'email_address' => 'ceo@acme.com']);
    EmailParticipant::factory()->from()->create(['email_id' => $elsewhere->getKey(), 'email_address' => 'ceo@acme.com']);
    resolve(LinkEmailAction::class)->execute($unlinked);
    resolve(UnlinkEmailFromRecord::class)->execute($this->user, $unlinked, $company);

    resolve(LinkEmailAction::class)->execute($elsewhere);

    expect($elsewhere->companies()->whereKey($company->getKey())->exists())->toBeTrue()
        ->and(Email::query()->onRecord($company)->pluck('id')->all())->toBe([$elsewhere->getKey()]);
});

it('keeps a teammate\'s unlink to their own mailbox when later replies sync', function (): void {
    $company = makeAcmeCompanyWithDomain();
    $bob = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($bob, ['role' => 'member']);
    $bobsAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $bob->id]));
    $reply = fn (array $attributes = []): Email => tap(makeLinkEmail(['conversation_key' => 'acme-renewal', ...$attributes]), function (Email $email): void {
        EmailParticipant::factory()->from()->create(['email_id' => $email->getKey(), 'email_address' => 'ceo@acme.com']);
        resolve(LinkEmailAction::class)->execute($email);
    });
    $bobs = $reply(['user_id' => $bob->id, 'connected_account_id' => $bobsAccount->getKey()]);

    resolve(UnlinkEmailFromRecord::class)->execute($bob, $bobs, $company);

    $alicesReply = $reply();
    $bobsReply = $reply(['user_id' => $bob->id, 'connected_account_id' => $bobsAccount->getKey()]);

    expect($alicesReply->companies()->whereKey($company->getKey())->exists())->toBeTrue()
        ->and($bobsReply->companies()->whereKey($company->getKey())->exists())->toBeFalse();
});

function makeAcmeCompanyWithDomain(): Company
{
    $domainsField = CustomField::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', test()->workspace->getKey())
        ->where('entity_type', 'company')
        ->where('code', 'domains')
        ->firstOrFail();

    $company = Company::create([
        'workspace_id' => test()->workspace->id,
        'name' => 'Acme',
        'creator_id' => test()->user->id,
    ]);

    $company->saveCustomFieldValue($domainsField, 'https://acme.com', test()->workspace);

    return $company;
}

it('counts company email metrics once per email despite multiple participants at the same domain', function (): void {
    $company = makeAcmeCompanyWithDomain();

    $email = makeLinkEmail(['direction' => EmailDirection::INBOUND, 'sent_at' => now()]);

    EmailParticipant::factory()->from()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'alice@acme.com',
    ]);
    EmailParticipant::factory()->to()->create([
        'email_id' => $email->getKey(),
        'email_address' => 'bob@acme.com',
    ]);

    app(LinkEmailAction::class)->execute($email);

    expect((int) $company->fresh()->email_count)->toBe(1)
        ->and((int) $company->fresh()->inbound_email_count)->toBe(1);
});

it('does not move last_email_at backwards when an older email is linked after a newer one', function (): void {
    $company = makeAcmeCompanyWithDomain();

    $newerSentAt = now();
    $newer = makeLinkEmail(['direction' => EmailDirection::INBOUND, 'sent_at' => $newerSentAt]);
    EmailParticipant::factory()->from()->create([
        'email_id' => $newer->getKey(),
        'email_address' => 'alice@acme.com',
    ]);
    app(LinkEmailAction::class)->execute($newer);

    // An older message arrives out of order (parallel backfill).
    $older = makeLinkEmail(['direction' => EmailDirection::INBOUND, 'sent_at' => now()->subDays(5)]);
    EmailParticipant::factory()->from()->create([
        'email_id' => $older->getKey(),
        'email_address' => 'bob@acme.com',
    ]);
    app(LinkEmailAction::class)->execute($older);

    expect($company->fresh()->last_email_at->toDateTimeString())->toBe($newerSentAt->toDateTimeString());
});

it('advances the email counters of linked companies in id order whatever the participant order', function (): void {
    $domainsField = CustomField::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'company')
        ->where('code', 'domains')
        ->firstOrFail();

    $domainByCompanyId = [];

    foreach (['acme.com', 'globex.com'] as $domain) {
        $company = Company::create([
            'workspace_id' => $this->workspace->id,
            'name' => $domain,
            'creator_id' => $this->user->id,
        ]);
        $company->saveCustomFieldValue($domainsField, "https://{$domain}", $this->workspace);

        $domainByCompanyId[$company->getKey()] = $domain;
    }

    krsort($domainByCompanyId);

    $email = makeLinkEmail();

    foreach ($domainByCompanyId as $domain) {
        EmailParticipant::factory()->to()->create([
            'email_id' => $email->getKey(),
            'email_address' => "contact@{$domain}",
        ]);
    }

    $advancedCompanyIds = [];

    DB::listen(function (QueryExecuted $query) use (&$advancedCompanyIds): void {
        if (str_starts_with($query->sql, 'update companies set email_count')) {
            $advancedCompanyIds[] = Arr::last($query->bindings);
        }
    });

    app(LinkEmailAction::class)->execute($email);

    ksort($domainByCompanyId);

    expect($advancedCompanyIds)->toBe(array_keys($domainByCompanyId));
});

it('counts an email toward a company and an opportunity linked before the first pass', function (): void {
    $company = Company::create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Linked By Hand',
        'creator_id' => $this->user->id,
    ]);
    $opportunity = Opportunity::factory()->create(['workspace_id' => $this->workspace->id]);

    $email = makeLinkEmail(['direction' => EmailDirection::INBOUND]);
    $email->companies()->attach($company->getKey(), ['link_source' => 'manual']);
    $email->opportunities()->attach($opportunity->getKey(), ['link_source' => 'manual']);

    app(LinkEmailAction::class)->execute($email);

    expect($company->fresh()->email_count)->toBe(1)
        ->and($opportunity->fresh()->email_count)->toBe(1);
});
