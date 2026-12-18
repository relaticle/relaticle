<?php

declare(strict_types=1);

use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Models\Company;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Actions\RemoveEnrichedData;
use Relaticle\Enrichment\Actions\WriteEnrichedValues;
use Relaticle\Enrichment\EnrichmentServiceProvider;
use Relaticle\Enrichment\Enums\EmployeeRange;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Filament\EnrichAction;
use Relaticle\Enrichment\Filament\Pages\EnrichmentPage;
use Relaticle\Enrichment\Jobs\LookUpEnrichment;
use Relaticle\Enrichment\Jobs\StoreEnrichedPhoto;
use Relaticle\Enrichment\Kinds\CompanyProfile;
use Relaticle\Enrichment\Models\Enrichment;
use Relaticle\Enrichment\ProtectEnrichedEdits;
use Relaticle\Enrichment\TregClient;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

mutates(
    CompanyProfile::class,
    EmployeeRange::class,
    TregClient::class,
    WriteEnrichedValues::class,
    RemoveEnrichedData::class,
    StoreEnrichedPhoto::class,
    EnrichAction::class,
    EnrichmentPage::class,
    EnrichmentServiceProvider::class,
    ProtectEnrichedEdits::class,
);

beforeEach(function (): void {
    Http::fake();
    Storage::fake('public');
    Storage::fake('local');
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());
    config([
        'enrichment.allowance' => 500,
        'enrichment.live' => true,
        'enrichment.treg.token' => 'offline-only',
        'enrichment.treg.org' => 42,
        'enrichment.treg.daily_micro' => 100000,
    ]);
    $this->usage = DB::table('linkedin_usage')->where('workspace_id', $this->workspace->id);
    $this->blocks = DB::table('linkedin_suppressions')->where('workspace_id', $this->workspace->id);
    $this->http = linkedinGateway();
    $this->logo = fn (): PromiseInterface => Http::response(profilePhoto('birch.png'), 200, ['Content-Type' => 'image/png']);
    $this->http->fake(['https://media.licdn.com/*' => fn (): PromiseInterface => ($this->logo)()]);
    resolveHostsTo(['93.184.216.34']);
    $this->calls = $this->http->fakeSequence('https://treg.to/call/*');
});

afterEach(function (): void {
    Http::assertNothingSent();
});

it('asks the second finder only after the first misses', function (): void {
    companyFound($this->calls);
    companyFinderMiss($this->calls)->push(crawledCompanyAnswer('oak.test', ['linkedin_url' => 'https://www.linkedin.com/company/oak-works']), 200, ['X-Treg-Cost-Micro' => '740'])
        ->push(linkedInCompanyAnswer('oak-works'), 200, ['X-Treg-Cost-Micro' => '1000']);

    enrichCompanyOnPage(enrichableCompany($this->user, 'Birch'));
    enrichCompanyOnPage(enrichableCompany($this->user, 'Oak', ['oak.test']));

    expect(enrichmentCallLog($this->http))->toBe([
        ['getleadsio.companies.enrich', ['domain' => 'birch.test']],
        ['harvestapi.linkedin.company.profile', ['universalName' => 'birch-works']],
        ['getleadsio.companies.enrich', ['domain' => 'oak.test']],
        ['crawl4ai.companies.enrich', ['domain' => 'oak.test']],
        ['harvestapi.linkedin.company.profile', ['universalName' => 'oak-works']],
    ]);
});

it('treats an answer for another domain as a miss', function (): void {
    $this->calls->push(getLeadsCompanyAnswer('birch-group.test'), 200, ['X-Treg-Cost-Micro' => '900'])
        ->push(crawledCompanyAnswer('birch.example'), 200, ['X-Treg-Cost-Micro' => '740']);
    $company = enrichableCompany($this->user, 'Birch');

    enrichCompanyOnPage($company)->assertNotified(__('enrichment::enrichment.companies.no_match'));

    expect(array_column(enrichmentCallLog($this->http), 0))->toBe(['getleadsio.companies.enrich', 'crawl4ai.companies.enrich'])
        ->and(companyRow($company)->status)->toBe(EnrichmentStatus::NoMatch)
        ->and($company->fresh()->name)->toBe('Birch')
        ->and(companyLinkedIn($company))->toBeEmpty();
});

it('refuses a free-mail or shared-host domain and a company with only a name', function (array $domains): void {
    $company = enrichableCompany($this->user, 'Birch', $domains);
    enrichmentOverApi($this->user);

    $this->postJson('/api/v1/enrichments', ['kind' => 'companies.profile', 'record_ids' => [$company->id]])
        ->assertOk()
        ->assertJsonPath('data.0.error', 'not_eligible')
        ->assertJsonMissingPath('data.0.disclosure');

    expect(enrichmentCalls($this->http))->toHaveCount(0);
})->with([
    'a free-mail domain' => [['gmail.com']],
    'a shared host' => [['birch.github.io']],
    'a shared host on a path' => [['sites.google.com']],
    'a free-mail subdomain' => [['mail.gmail.com']],
    'a shop platform subdomain' => [['acme.myshopify.com']],
    'a deploy platform subdomain' => [['acme.vercel.app']],
    'a blog platform subdomain under a country suffix' => [['acme.blogspot.co.uk']],
    'only a name' => [[]],
]);

it('shows the company card what it sends before a lookup', function (): void {
    livewire(ViewCompany::class, ['record' => enrichableCompany($this->user, 'Birch')->id])
        ->mountAction(companyAction('enrich'))
        ->assertMountedActionModalSee(__('enrichment::enrichment.companies.find'))
        ->assertMountedActionModalDontSee(__('enrichment::enrichment.find'))
        ->assertMountedActionModalSee('birch.test')
        ->assertMountedActionModalSee('Crawl4AI via Treg');

    expect(enrichmentCalls($this->http))->toHaveCount(0);
});

it('writes the link when empty and the name only while it is the domain label', function (string $name, string $saved, array $written): void {
    companyFound($this->calls);
    $company = enrichableCompany($this->user, $name);

    enrichCompanyOnPage($company)->assertNotified(__('enrichment::enrichment.companies.saved'));

    expect($company->fresh()->name)->toBe($saved)
        ->and(companyLinkedIn($company))->toBe(['https://www.linkedin.com/company/birch-works'])
        ->and(array_column(companyRow($company)->written, 'target'))->toBe($written)
        ->and(companyRow($company)->status)->toBe(EnrichmentStatus::Applied);
})->with([
    'the domain label' => ['Birch', 'Birch Works', ['linkedin', 'name', 'logo']],
    'the domain itself' => ['birch.test', 'Birch Works', ['linkedin', 'name', 'logo']],
    'a typed name' => ['Birch Group', 'Birch Group', ['linkedin', 'logo']],
]);

it('makes one profile call for a company that already has a link', function (): void {
    $this->calls->push(linkedInCompanyAnswer(), 200, ['X-Treg-Cost-Micro' => '1000']);
    $company = enrichableCompany($this->user, 'Birch', links: ['https://linkedin.com/company/Birch-Works/']);
    $typed = companyLinkedIn($company);

    enrichCompanyOnPage($company);

    expect(enrichmentCallLog($this->http))->toBe([['harvestapi.linkedin.company.profile', ['universalName' => 'birch-works']]])
        ->and($typed)->toHaveCount(1)
        ->and(companyLinkedIn($company))->toBe($typed)
        ->and(array_column(companyRow($company)->written, 'target'))->toBe(['name', 'logo']);
});

it('keeps a name that differs only by letter case', function (): void {
    companyFound($this->calls, ['co_name' => 'BIRCH'], ['name' => 'BIRCH']);
    $company = enrichableCompany($this->user, 'Birch');

    enrichCompanyOnPage($company);

    expect($company->fresh()->name)->toBe('Birch')
        ->and(array_column(companyRow($company)->written, 'target'))->toBe(['linkedin', 'logo']);
});

it('stores the logo only when the company has none', function (bool $stored): void {
    companyFound($this->calls);
    $company = enrichableCompany($this->user, 'Birch');
    $favicon = $stored ? faviconLogo($company) : null;

    enrichCompanyOnPage($company);

    $logos = $company->fresh()->getMedia('logo');
    $written = collect(companyRow($company)->written)->firstWhere('target', 'logo');
    expect(photoRequests($this->http))->toHaveCount($stored ? 0 : 1)
        ->and($logos)->toHaveCount(1)
        ->and($logos->sole()->uuid)->toBe($stored ? $favicon->uuid : $written['after']);
    expect($written === null)->toBe($stored);
})->with(['no logo' => false, 'a favicon logo' => true]);

it('normalizes employee counts', function (string|int|array|null $given, ?string $range): void {
    if (is_string($given)) {
        $this->calls->push(getLeadsCompanyAnswer(company: ['employee_count_range' => $given, 'current_company_linkedin_url' => null]), 200, ['X-Treg-Cost-Micro' => '900']);
    } else {
        companyFound($this->calls, ['employee_count_range' => null], [
            'employeeCount' => is_int($given) ? $given : null, 'employeeCountRange' => is_array($given) ? $given : null,
        ]);
    }

    $company = enrichableCompany($this->user, 'Birch');
    enrichCompanyOnPage($company);

    expect(companyRow($company)->profile['employee_range'])->toBe($range);
})->with([
    'a range in words' => ['1 to 10', '1-10'],
    'a range with a unit' => ['11-50 employees', '11-50'],
    'a small count' => [3, '1-10'],
    'a count at a boundary' => [5000, '1001-5000'],
    'a large count' => [10001, '10001+'],
    'a start and end' => [['start' => 5001, 'end' => 10000], '5001-10000'],
    'nothing' => [null, null],
]);

it('stores twelve profile fields and nothing else', function (): void {
    companyFinderMiss($this->calls)->push(crawledCompanyAnswer(), 200, ['X-Treg-Cost-Micro' => '740'])
        ->push(linkedInCompanyAnswer(), 200, ['X-Treg-Cost-Micro' => '1000']);
    $company = enrichableCompany($this->user, 'Birch');

    enrichCompanyOnPage($company);

    $row = companyRow($company);
    expect(array_keys($row->profile))->toBe([
        'description', 'industry', 'specialities', 'employee_range', 'employee_count', 'founded_year',
        'company_type', 'city', 'region', 'country', 'followers', 'revenue_range',
    ])->and($row->profile)->toBe([
        'description' => 'Birch Works builds payment software.', 'industry' => 'Software Development',
        'specialities' => ['Payments', 'APIs'], 'employee_range' => '11-50', 'employee_count' => 42, 'founded_year' => 2010,
        'company_type' => 'Privately Held', 'city' => 'Portland', 'region' => 'Oregon', 'country' => 'United States',
        'followers' => 900, 'revenue_range' => null,
    ]);

    $kept = json_encode([$row->profile, $row->written, $row->candidates], JSON_THROW_ON_ERROR);
    expect($kept)->not->toContain('jane.diaz@birch.test')
        ->not->toContain('+1 503 555 0100')
        ->not->toContain('facebook.com')
        ->not->toContain('nextjs')
        ->not->toContain('universalName');
});

it('removes enriched company data without a block', function (): void {
    companyFound($this->calls);
    $company = enrichableCompany($this->user, 'Birch');
    enrichCompanyOnPage($company);
    $enriched = $company->fresh()->getFirstMedia('logo');
    $favicon = faviconLogo($company->fresh());

    removeCompanyOnPage($company)->assertNotified(__('enrichment::enrichment.remove.removed'));

    $row = companyRow($company);
    expect($enriched)->not->toBeNull()
        ->and($company->fresh()->name)->toBe('Birch')
        ->and(companyLinkedIn($company))->toBeEmpty()
        ->and($company->fresh()->getMedia('logo')->pluck('uuid')->all())->toBe([$favicon->uuid])
        ->and($row->status)->toBe(EnrichmentStatus::Restricted)
        ->and($row->profile)->toBeNull()
        ->and($row->written)->toBeNull()
        ->and($this->blocks->count())->toBe(0);

    enrichmentOverApi($this->user);
    $this->postJson('/api/v1/enrichments', ['kind' => 'companies.profile', 'record_ids' => [$company->id]])
        ->assertJsonPath('data.0.error', 'restricted');
    expect(enrichmentCalls($this->http))->toHaveCount(2);
});

it('offers removal on a company while enrichment is not configured', function (): void {
    companyFound($this->calls);
    $company = enrichableCompany($this->user, 'Birch');
    enrichCompanyOnPage($company);
    config(['enrichment.live' => false]);

    livewire(ViewCompany::class, ['record' => $company->id])
        ->assertActionDoesNotExist(companyAction('enrich'))
        ->assertActionVisible(companyAction('removeEnrichedData'));
    removeCompanyOnPage($company)->assertNotified(__('enrichment::enrichment.remove.removed'));

    expect($company->fresh()->name)->toBe('Birch')
        ->and(companyRow($company)->status)->toBe(EnrichmentStatus::Restricted);
});

it('keeps removed company fields removed when a stale edit form is saved', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('app'));
    companyFound($this->calls);
    $company = enrichableCompany($this->user, 'Birch');
    enrichCompanyOnPage($company);
    $form = livewire(ViewCompany::class, ['record' => $company->id])
        ->mountAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'));

    removeCompanyOnPage($company);
    $form->callMountedAction()->assertHasNoFormErrors();

    expect($company->fresh()->name)->toBe('Birch')
        ->and(companyLinkedIn($company))->toBeEmpty();
});

it('returns a reserved match and deletes the rows when a company is deleted permanently', function (): void {
    Queue::fake([LookUpEnrichment::class]);
    $company = enrichableCompany($this->user, 'Birch');
    enrichCompanyOnPage($company);
    $reserved = $this->usage->value('attempts');
    $company->delete();

    livewire(ListCompanies::class)
        ->filterTable('trashed', false)
        ->selectTableRecords([$company])
        ->callAction([['name' => 'forceDelete', 'context' => ['table' => true, 'bulk' => true]]]);

    expect(Queue::pushed(LookUpEnrichment::class))->toHaveCount(1)
        ->and($reserved)->toBe(1)
        ->and($this->usage->value('attempts'))->toBe(0)
        ->and(Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)->where('record_id', $company->id)->exists())->toBeFalse()
        ->and($this->blocks->count())->toBe(0);
});

it('takes companies over REST and MCP', function (): void {
    companyFound($this->calls);
    $birch = enrichableCompany($this->user, 'Birch');
    $oak = enrichableCompany($this->user, 'Oak', ['oak.test'], ['https://www.linkedin.com/company/oak-works']);
    enrichmentOverApi($this->user);

    $this->postJson('/api/v1/enrichments', ['kind' => 'companies.profile', 'record_ids' => [$birch->id, $oak->id]])
        ->assertOk()
        ->assertJsonPath('data.0.disclosure.domain', 'birch.test')
        ->assertJsonPath('data.0.disclosure.recipients', ['GetLeads via Treg', 'Crawl4AI via Treg', 'HarvestAPI via Treg'])
        ->assertJsonPath('data.0.disclosure.ceiling_micro', 5640)
        ->assertJsonPath('data.1.disclosure.linkedin', 'https://www.linkedin.com/company/oak-works')
        ->assertJsonPath('data.1.disclosure.recipients', ['HarvestAPI via Treg'])
        ->assertJsonPath('data.1.disclosure.ceiling_micro', 4000)
        ->assertJsonMissingPath('data.1.disclosure.domain');

    $id = enrichmentCall('request-enrichment', ['kind' => 'companies.profile', 'record_ids' => [$birch->id]])
        ->assertJsonPath('result.structuredContent.items.0.disclosure.domain', 'birch.test')
        ->json('result.structuredContent.items.0.id');
    enrichmentCall('run-enrichment', ['ids' => [$id]])
        ->assertJsonPath('result.structuredContent.items.0.status', 'applied')
        ->assertJsonPath('result.structuredContent.items.0.written', ['linkedin', 'name', 'logo']);

    expect(enrichmentCalls($this->http))->toHaveCount(2)
        ->and($birch->fresh()->name)->toBe('Birch Works');
});

it('shows the companies tab and queues the eligible companies', function (): void {
    Queue::fake([LookUpEnrichment::class]);
    enrichableCompany($this->user, 'Birch');
    enrichableCompany($this->user, 'Oak', ['oak.test']);
    enrichableCompany($this->user, 'Mailbox', ['gmail.com']);

    livewire(EnrichmentPage::class)
        ->assertSee(__('enrichment::enrichment.page.companies'))
        ->set('kind', 'companies.profile')
        ->mountAction('enrich')
        ->assertMountedActionModalSee(trans_choice('enrichment::enrichment.page.qualify_companies', 2, ['count' => 2]))
        ->assertMountedActionModalSee('$0.01')
        ->callMountedAction()
        ->assertNotified(trans_choice('enrichment::enrichment.page.queued_companies', 2, ['count' => 2]));

    expect(Queue::pushed(LookUpEnrichment::class))->toHaveCount(2)
        ->and(enrichmentCalls($this->http))->toHaveCount(0);
});

it('sends the registrable domain of a host that mailbox sync stored', function (): void {
    companyFound($this->calls);
    $company = enrichableCompany($this->user, 'Birch', ['email.birch.test']);

    enrichCompanyOnPage($company)->assertNotified(__('enrichment::enrichment.companies.saved'));

    expect(enrichmentCallLog($this->http)[0])->toBe(['getleadsio.companies.enrich', ['domain' => 'birch.test']])
        ->and($company->fresh()->name)->toBe('Birch Works')
        ->and(companyRow($company)->status)->toBe(EnrichmentStatus::Applied);
});

it('counts an answer that differs only by www, letter case or a trailing dot', function (string $answered): void {
    companyFound($this->calls, ['org_domain' => $answered]);
    $company = enrichableCompany($this->user, 'Birch');

    enrichCompanyOnPage($company);

    expect(companyRow($company)->status)->toBe(EnrichmentStatus::Applied)
        ->and($company->fresh()->name)->toBe('Birch Works');
})->with(['www' => 'WWW.birch.test', 'letter case' => 'Birch.TEST', 'a trailing dot' => 'birch.test.']);

it('places a company by the range LinkedIn shows, not its member count', function (): void {
    companyFound($this->calls, ['employee_count_range' => null], [
        'employeeCount' => 17109, 'employeeCountRange' => ['start' => 5001, 'end' => 10000],
    ]);
    $company = enrichableCompany($this->user, 'Birch');

    enrichCompanyOnPage($company);

    expect(companyRow($company)->profile['employee_range'])->toBe('5001-10000')
        ->and(companyRow($company)->profile['employee_count'])->toBe(17109);
});

it('asks the second finder when the first answers empty, whatever its body', function (): void {
    $this->calls->push(['message' => 'No company found'], 200, ['X-Treg-Cost-Micro' => '0', 'X-Treg-Result-State' => 'empty'])
        ->push(crawledCompanyAnswer(), 200, ['X-Treg-Cost-Micro' => '740'])
        ->push(linkedInCompanyAnswer(), 200, ['X-Treg-Cost-Micro' => '1000']);
    $company = enrichableCompany($this->user, 'Birch');

    enrichCompanyOnPage($company);

    expect(array_column(enrichmentCallLog($this->http), 0))->toBe([
        'getleadsio.companies.enrich', 'crawl4ai.companies.enrich', 'harvestapi.linkedin.company.profile',
    ])->and(companyRow($company)->status)->toBe(EnrichmentStatus::Applied);
});

it('records the logo it stored when another logo lands at the same time', function (): void {
    companyFound($this->calls);
    $company = enrichableCompany($this->user, 'Birch');
    $favicon = null;
    $busy = false;
    Media::created(function () use ($company, &$favicon, &$busy): void {
        if (! $busy) {
            $busy = true;
            $favicon = faviconLogo($company->fresh());
        }
    });

    enrichCompanyOnPage($company);
    $written = collect(companyRow($company)->written)->firstWhere('target', 'logo');
    removeCompanyOnPage($company);

    expect($written['after'])->not->toBe($favicon->uuid)
        ->and($company->fresh()->getMedia('logo')->pluck('uuid')->all())->toBe([$favicon->uuid]);
});

it('keeps a logo stored elsewhere while its own download fails', function (): void {
    companyFound($this->calls);
    $company = enrichableCompany($this->user, 'Birch');
    $favicon = null;
    $this->logo = function () use ($company, &$favicon): never {
        $favicon = faviconLogo($company->fresh());

        throw new RuntimeException('download failed');
    };

    enrichCompanyOnPage($company);

    expect($company->fresh()->getMedia('logo')->pluck('uuid')->all())->toBe([$favicon->uuid])
        ->and(array_column(companyRow($company)->written, 'target'))->toBe(['linkedin', 'name']);
});

it('compares the name only with the domain it sent', function (string $name, array $domains): void {
    companyFound($this->calls);
    $company = enrichableCompany($this->user, $name, $domains);

    enrichCompanyOnPage($company);

    expect(enrichmentCallLog($this->http)[0])->toBe(['getleadsio.companies.enrich', ['domain' => 'birch.test']])
        ->and($company->fresh()->name)->toBe($name)
        ->and(array_column(companyRow($company)->written, 'target'))->toBe(['linkedin', 'logo']);
})->with([
    'a second domain' => ['Oak', ['birch.test', 'oak.test']],
    'a refused domain first' => ['Gmail', ['gmail.com', 'birch.test']],
]);

it('keeps the profile of a matched answer that carries no name or link', function (): void {
    $this->calls->push(getLeadsCompanyAnswer(company: ['co_name' => null, 'current_company_linkedin_url' => null]), 200, ['X-Treg-Cost-Micro' => '900']);
    $company = enrichableCompany($this->user, 'Birch');

    enrichCompanyOnPage($company);

    $row = companyRow($company);
    expect($row->status)->toBe(EnrichmentStatus::Applied)
        ->and($row->writtenTargets())->toBe([])
        ->and($row->profile['industry'] ?? null)->toBe('Software')
        ->and($row->profile['revenue_range'] ?? null)->toBe('$10M-$50M');
});

it('writes no link whose page answers for another company', function (): void {
    $other = ['linkedinUrl' => 'https://www.linkedin.com/company/birch-group/'];
    companyFound($this->calls, [], $other)->push(linkedInCompanyAnswer(element: $other), 200, ['X-Treg-Cost-Micro' => '1000']);
    $found = enrichableCompany($this->user, 'Birch');
    $linked = enrichableCompany($this->user, 'Oak', ['oak.test'], ['https://www.linkedin.com/company/birch-works']);

    enrichCompanyOnPage($found);
    enrichCompanyOnPage($linked);

    expect(companyLinkedIn($found))->toBeEmpty()
        ->and(array_column(companyRow($found)->written, 'target'))->toBe(['name'])
        ->and($found->fresh()->getMedia('logo'))->toHaveCount(0)
        ->and(companyRow($linked)->status)->toBe(EnrichmentStatus::NoMatch)
        ->and($linked->fresh()->name)->toBe('Oak');
});

it('stores a country code as the country name', function (): void {
    companyFinderMiss($this->calls)->push(crawledCompanyAnswer(), 200, ['X-Treg-Cost-Micro' => '740'])
        ->push(linkedInCompanyAnswer(element: ['locations' => []]), 200, ['X-Treg-Cost-Micro' => '1000']);
    $company = enrichableCompany($this->user, 'Birch');

    enrichCompanyOnPage($company);

    expect(companyRow($company)->profile['country'])->toBe('United States');
});

it('tells a member that a removed company is not looked up again', function (): void {
    companyFound($this->calls);
    $company = enrichableCompany($this->user, 'Birch');
    enrichCompanyOnPage($company);
    removeCompanyOnPage($company);

    livewire(ViewCompany::class, ['record' => $company->id])->mountAction(companyAction('enrich'))
        ->assertMountedActionModalSee(__('enrichment::enrichment.companies.removed'))
        ->assertMountedActionModalDontSee(__('enrichment::enrichment.companies.restricted'));
});

function enrichableCompany(User $user, string $name, array $domains = ['birch.test'], array $links = []): Company
{
    return resolve(CurrentWorkspace::class)->within(
        $user->currentWorkspace,
        fn (): Company => Company::factory()->recycle([$user, $user->currentWorkspace])->create([
            'name' => $name, 'custom_attributes' => array_filter(['domains' => $domains, 'linkedin' => $links]),
        ]),
    );
}

function companyAction(string $name): TestAction
{
    return TestAction::make($name)->schemaComponent('quickActions', schema: 'infolist');
}

function enrichCompanyOnPage(Company $company): Testable
{
    return livewire(ViewCompany::class, ['record' => $company->id])->mountAction(companyAction('enrich'))->callMountedAction();
}

function removeCompanyOnPage(Company $company): Testable
{
    return livewire(ViewCompany::class, ['record' => $company->id])->callAction(companyAction('removeEnrichedData'));
}

function companyRow(Company $company): Enrichment
{
    return Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)->where('record_id', $company->getKey())->sole();
}

/** @return list<string> */
function companyLinkedIn(Company $company): array
{
    $link = $company->customAttributes()->where('code', 'linkedin')->firstOrFail();

    return $company->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($link) ?? [];
}

function faviconLogo(Company $company): Media
{
    return $company->addMediaFromString(profilePhoto('favicon.png'))
        ->usingFileName('logo.png')
        ->withCustomProperties(['domain' => 'birch.test'])
        ->toMediaCollection('logo');
}

function companyFound(ResponseSequence $calls, array $company = [], array $element = []): ResponseSequence
{
    return $calls->push(getLeadsCompanyAnswer(company: $company), 200, ['X-Treg-Cost-Micro' => '900'])
        ->push(linkedInCompanyAnswer(element: $element), 200, ['X-Treg-Cost-Micro' => '1000']);
}

function companyFinderMiss(ResponseSequence $calls): ResponseSequence
{
    return $calls->push(['ok' => true, 'found' => false, 'query_credits_used' => 0, 'creditsRemaining' => null], 200, [
        'X-Treg-Cost-Micro' => '0', 'X-Treg-Result-State' => 'empty',
    ]);
}

function getLeadsCompanyAnswer(string $domain = 'birch.test', array $company = []): array
{
    return ['ok' => true, 'found' => true, 'company' => [
        'org_domain' => $domain, 'co_name' => 'Birch Works', 'current_company_industry' => 'Software',
        'employee_count_range' => '11-50', 'company_hq_country' => 'United States', 'company_hq_city' => 'Springfield',
        'co_website' => "https://{$domain}", 'current_company_linkedin_url' => 'https://www.linkedin.com/company/birch-works',
        'co_description' => 'Birch Works makes software.', 'org_revenue_range' => '$10M-$50M', 'contact_count' => 120,
        'main_industry' => 'Technology', ...$company,
    ], 'query_credits_used' => 1, 'creditsRemaining' => null];
}

function crawledCompanyAnswer(string $domain = 'birch.test', array $data = []): array
{
    return ['data' => [
        'country' => 'US', 'description' => 'Birch Works builds software.', 'domain' => $domain,
        'emails' => ['jane.diaz@birch.test'], 'founded' => 2011, 'industry' => 'Technology, Information and Internet',
        'lang' => 'en-gb', 'linkedin' => 'birch-works', 'linkedin_url' => 'https://www.linkedin.com/company/birch-works',
        'logo_url' => "https://images.{$domain}/favicon.svg", 'mail_provider' => 'google', 'name' => 'Birch Works',
        'people_count' => 37, 'phones' => ['+1 503 555 0100'],
        'socials' => ['facebook' => 'https://www.facebook.com/BirchWorks', 'linkedin' => 'https://www.linkedin.com/company/birch-works/'],
        'tech' => ['nextjs'], ...$data,
    ], 'meta' => ['took_ms' => 22]];
}

function linkedInCompanyAnswer(string $slug = 'birch-works', array $element = []): array
{
    return ['element' => [
        'id' => '1234567890', 'universalName' => $slug, 'linkedinUrl' => "https://www.linkedin.com/company/{$slug}/",
        'name' => 'Birch Works', 'website' => 'https://birch.test', 'logo' => "https://media.licdn.com/dms/image/{$slug}.png",
        'employeeCount' => 42, 'employeeCountRange' => ['start' => 11, 'end' => 50], 'followerCount' => 900,
        'description' => 'Birch Works builds payment software.', 'tagline' => 'Payments for builders', 'companyType' => 'Privately Held',
        'foundedOn' => ['year' => 2010, 'month' => null, 'day' => null],
        'locations' => [[
            'country' => 'US', 'city' => 'Portland', 'geographicArea' => 'OR', 'line1' => '1 Main St', 'line2' => null,
            'postalCode' => '97201', 'headquarter' => true, 'description' => null,
            'parsed' => [
                'text' => 'Portland, Oregon, United States', 'countryCode' => 'US', 'regionCode' => null, 'country' => 'United States',
                'countryFull' => 'United States of America', 'state' => 'Oregon', 'city' => 'Portland',
            ],
        ]],
        'specialities' => ['Payments', 'APIs'],
        'industries' => [['id' => '4', 'name' => 'Software Development', 'urn' => 'urn:li:industry:4', 'title' => 'Software Development', 'hierarchy' => 'Technology']],
        'logos' => [['url' => "https://media.licdn.com/dms/image/{$slug}.png", 'width' => 400, 'height' => 400]],
        'pageVerified' => true, 'showcase' => false, 'similarOrganizations' => [], 'affiliatedPages' => [], 'peopleStats' => [],
        ...$element,
    ], 'status' => 200, 'retries' => 0, 'payments' => ['linkedinCompany'], 'cost' => 0.001];
}
