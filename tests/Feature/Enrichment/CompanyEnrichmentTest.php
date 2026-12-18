<?php

declare(strict_types=1);

use App\Data\EnrichmentSettings;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Models\Company;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Filament\Facades\Filament;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Actions\WriteEnrichedValues;
use Relaticle\Enrichment\EnrichmentServiceProvider;
use Relaticle\Enrichment\Enums\EmployeeRange;
use Relaticle\Enrichment\Enums\EnrichmentField;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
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
    StoreEnrichedPhoto::class,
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
    $this->workspace->update(['enrichment_settings' => EnrichmentSettings::from(['added_fields' => array_map(
        fn (EnrichmentField $field): string => EnrichmentKind::CompaniesProfile->value.':'.$field->value,
        EnrichmentField::defaults(EnrichmentKind::CompaniesProfile),
    )])]);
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

    enrichNow(enrichableCompany($this->user, 'Birch'));
    enrichNow(enrichableCompany($this->user, 'Oak', ['oak.test']));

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

    enrichNow($company);

    expect(array_column(enrichmentCallLog($this->http), 0))->toBe(['getleadsio.companies.enrich', 'crawl4ai.companies.enrich'])
        ->and(companyRow($company)->status)->toBe(EnrichmentStatus::NoMatch)
        ->and($company->fresh()->name)->toBe('Birch')
        ->and(companyLinkedIn($company))->toBeEmpty();
});

it('refuses a free-mail or shared-host domain and a company with only a name', function (array $domains): void {
    $company = enrichableCompany($this->user, 'Birch', $domains);

    expect(enrichNow($company))->toMatchArray(['row' => null, 'error' => 'not_eligible'])
        ->and(enrichmentCalls($this->http))->toHaveCount(0);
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

it('writes the link when empty and the name only while it is the domain label', function (string $name, string $saved, array $written): void {
    companyFound($this->calls);
    $company = enrichableCompany($this->user, $name);

    enrichNow($company);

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

    enrichNow($company);

    expect(enrichmentCallLog($this->http))->toBe([['harvestapi.linkedin.company.profile', ['universalName' => 'birch-works']]])
        ->and($typed)->toHaveCount(1)
        ->and(companyLinkedIn($company))->toBe($typed)
        ->and(array_column(companyRow($company)->written, 'target'))->toBe(['name', 'logo']);
});

it('keeps a name that differs only by letter case', function (): void {
    companyFound($this->calls, ['co_name' => 'BIRCH'], ['name' => 'BIRCH']);
    $company = enrichableCompany($this->user, 'Birch');

    enrichNow($company);

    expect($company->fresh()->name)->toBe('Birch')
        ->and(array_column(companyRow($company)->written, 'target'))->toBe(['linkedin', 'logo']);
});

it('stores the logo only when the company has none', function (bool $stored): void {
    companyFound($this->calls);
    $company = enrichableCompany($this->user, 'Birch');
    $favicon = $stored ? faviconLogo($company) : null;

    enrichNow($company);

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
    enrichNow($company);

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

    enrichNow($company);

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

    $kept = json_encode([$row->profile, $row->written], JSON_THROW_ON_ERROR);
    expect($kept)->not->toContain('jane.diaz@birch.test')
        ->not->toContain('+1 503 555 0100')
        ->not->toContain('facebook.com')
        ->not->toContain('nextjs')
        ->not->toContain('universalName');
});

it('returns a reserved match and deletes the rows when a company is deleted permanently', function (): void {
    Queue::fake([LookUpEnrichment::class]);
    $company = enrichableCompany($this->user, 'Birch');
    enrichNow($company);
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

it('sends the registrable domain of a host that mailbox sync stored', function (): void {
    companyFound($this->calls);
    $company = enrichableCompany($this->user, 'Birch', ['email.birch.test']);

    enrichNow($company);

    expect(enrichmentCallLog($this->http)[0])->toBe(['getleadsio.companies.enrich', ['domain' => 'birch.test']])
        ->and($company->fresh()->name)->toBe('Birch Works')
        ->and(companyRow($company)->status)->toBe(EnrichmentStatus::Applied);
});

it('counts an answer that differs only by www, letter case or a trailing dot', function (string $answered): void {
    companyFound($this->calls, ['org_domain' => $answered]);
    $company = enrichableCompany($this->user, 'Birch');

    enrichNow($company);

    expect(companyRow($company)->status)->toBe(EnrichmentStatus::Applied)
        ->and($company->fresh()->name)->toBe('Birch Works');
})->with(['www' => 'WWW.birch.test', 'letter case' => 'Birch.TEST', 'a trailing dot' => 'birch.test.']);

it('places a company by the range LinkedIn shows, not its member count', function (): void {
    companyFound($this->calls, ['employee_count_range' => null], [
        'employeeCount' => 17109, 'employeeCountRange' => ['start' => 5001, 'end' => 10000],
    ]);
    $company = enrichableCompany($this->user, 'Birch');

    enrichNow($company);

    expect(companyRow($company)->profile['employee_range'])->toBe('5001-10000')
        ->and(companyRow($company)->profile['employee_count'])->toBe(17109);
});

it('asks the second finder when the first answers empty, whatever its body', function (): void {
    $this->calls->push(['message' => 'No company found'], 200, ['X-Treg-Cost-Micro' => '0', 'X-Treg-Result-State' => 'empty'])
        ->push(crawledCompanyAnswer(), 200, ['X-Treg-Cost-Micro' => '740'])
        ->push(linkedInCompanyAnswer(), 200, ['X-Treg-Cost-Micro' => '1000']);
    $company = enrichableCompany($this->user, 'Birch');

    enrichNow($company);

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

    enrichNow($company);
    $written = collect(companyRow($company)->written)->firstWhere('target', 'logo');

    expect($written['after'])->not->toBe($favicon->uuid)
        ->and($company->fresh()->getMedia('logo')->pluck('uuid')->all())->toContain($written['after']);
});

it('keeps a logo stored elsewhere while its own download fails', function (): void {
    companyFound($this->calls);
    $company = enrichableCompany($this->user, 'Birch');
    $favicon = null;
    $this->logo = function () use ($company, &$favicon): never {
        $favicon = faviconLogo($company->fresh());

        throw new RuntimeException('download failed');
    };

    enrichNow($company);

    expect($company->fresh()->getMedia('logo')->pluck('uuid')->all())->toBe([$favicon->uuid])
        ->and(array_column(companyRow($company)->written, 'target'))->toBe(['linkedin', 'name']);
});

it('compares the name only with the domain it sent', function (string $name, array $domains): void {
    companyFound($this->calls);
    $company = enrichableCompany($this->user, $name, $domains);

    enrichNow($company);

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

    enrichNow($company);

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

    enrichNow($found);
    enrichNow($linked);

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

    enrichNow($company);

    expect(companyRow($company)->profile['country'])->toBe('United States');
});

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

function companyFinderMiss(ResponseSequence $calls): ResponseSequence
{
    return $calls->push(['ok' => true, 'found' => false, 'query_credits_used' => 0, 'creditsRemaining' => null], 200, [
        'X-Treg-Cost-Micro' => '0', 'X-Treg-Result-State' => 'empty',
    ]);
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
