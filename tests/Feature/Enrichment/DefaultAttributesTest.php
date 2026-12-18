<?php

declare(strict_types=1);

use App\Data\EnrichmentSettings;
use App\Enums\WorkspaceCapability;
use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Actions\AddDefaultEnrichedAttributes;
use Relaticle\Enrichment\Actions\AddEnrichedAttribute;
use Relaticle\Enrichment\Actions\FillMappedAttributes;
use Relaticle\Enrichment\Actions\RunEnrichments;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\Enums\EnrichmentField;
use Relaticle\Enrichment\Jobs\LookUpEnrichment;

mutates(
    AddDefaultEnrichedAttributes::class,
    AddEnrichedAttribute::class,
    EnrichmentField::class,
    EnrichmentSettings::class,
    FillMappedAttributes::class,
    RunEnrichments::class,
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
    $this->http = linkedinGateway();
    $this->http->fake(['https://media.licdn.com/*' => Http::response(profilePhoto('birch.png'), 200, ['Content-Type' => 'image/png'])]);
    resolveHostsTo(['93.184.216.34']);
    $this->calls = $this->http->fakeSequence('https://treg.to/call/*');
});

afterEach(function (): void {
    Http::assertNothingSent();
});

it('adds the default attributes on the first run, mapped and owned by the workspace', function (): void {
    companyFound($this->calls);
    $company = enrichableCompany($this->user, 'Birch');

    enrichCompanyOnPage($company);

    $added = enrichedDefaults($this->workspace, 'company');
    expect(array_map(fn (CustomAttribute $attribute): array => [$attribute->name, $attribute->type, $attribute->active], $added))->toBe([
        'description' => [__('enrichment::enrichment.fields.description'), 'textarea', true],
        'industry' => [__('enrichment::enrichment.fields.industry'), 'text', true],
        'location' => [__('enrichment::enrichment.fields.location'), 'text', true],
        'employee_range' => [__('enrichment::enrichment.fields.employee_range'), 'select', true],
        'founded_year' => [__('enrichment::enrichment.fields.founded_year'), 'number', true],
    ])
        ->and(mappedValue($company, $added['description']))->toBe('Birch Works builds payment software.')
        ->and(mappedValue($company, $added['industry']))->toBe('Software Development')
        ->and(mappedValue($company, $added['location']))->toBe('Portland, Oregon, United States')
        ->and(mappedValue($company, $added['employee_range']))->toBe($added['employee_range']->options()->where('name', '11-50')->value('id'))
        ->and((int) mappedValue($company, $added['founded_year']))->toBe(2010)
        ->and(enrichedDefaults($this->workspace, 'people'))->toBe([])
        ->and($this->workspace->fresh()->enrichment_settings->addedFields)->toBe([
            'companies.profile:description', 'companies.profile:industry', 'companies.profile:location',
            'companies.profile:employee_range', 'companies.profile:founded_year',
        ]);
});

it('adds them even when a member without FieldsManage runs the lookup', function (): void {
    Queue::fake([LookUpEnrichment::class]);
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $member->switchWorkspace($this->workspace);
    $this->actingAs($member);
    $company = enrichableCompany($this->user, 'Birch');

    enrichCompanyOnPage($company);

    Queue::assertPushed(LookUpEnrichment::class, 1);
    expect($member->hasWorkspaceCapability($this->workspace->id, WorkspaceCapability::FieldsManage))->toBeFalse()
        ->and(array_keys(enrichedDefaults($this->workspace, 'company')))->toBe(['description', 'industry', 'location', 'employee_range', 'founded_year']);
});

it('never adds a default again after a member deletes it or switches its source off', function (Closure $retire): void {
    Queue::fake([LookUpEnrichment::class]);
    enrichCompanyOnPage(enrichableCompany($this->user, 'Birch'));
    $retire(enrichedDefaults($this->workspace, 'company')['location']);
    $before = CustomAttribute::query()->where('entity_type', 'company')->pluck('name')->all();

    enrichCompanyOnPage(enrichableCompany($this->user, 'Oak', ['oak.test']));

    Queue::assertPushed(LookUpEnrichment::class, 2);
    expect(CustomAttribute::query()->where('entity_type', 'company')->pluck('name')->all())->toBe($before)
        ->and(array_keys(enrichedDefaults($this->workspace, 'company')))->toBe(['description', 'industry', 'employee_range', 'founded_year'])
        ->and($this->workspace->fresh()->enrichment_settings->addedFields)->toHaveCount(5);
})->with([
    'switched off' => [fn (CustomAttribute $attribute): Testable => mappingForm($attribute)
        ->fillForm(['settings.additional.autofill.mode' => 'off'])
        ->callMountedAction()
        ->assertHasNoFormErrors()],
    'deleted' => [fn (CustomAttribute $attribute): Testable => livewire('manage-fields-table', ['entityType' => $attribute->entity_type])
        ->callAction('deleteField', arguments: ['fieldId' => $attribute->id])],
]);

it('skips a field that already has a mapped attribute', function (): void {
    Queue::fake([LookUpEnrichment::class]);
    $sector = mappingAttribute($this->workspace, 'company', 'Sector', 'text');
    mapAttribute($sector, 'industry');
    $started = mappingAttribute($this->workspace, 'company', 'Started', 'number');
    mapAttribute($started, 'founded_year');
    $started->update(['active' => false]);
    $notes = mappingAttribute($this->workspace, 'company', 'description', 'text');

    enrichCompanyOnPage(enrichableCompany($this->user, 'Birch'));

    $added = enrichedDefaults($this->workspace, 'company');
    expect(array_map(fn (CustomAttribute $attribute): string => $attribute->id, $added))->toMatchArray(['industry' => $sector->id, 'founded_year' => $started->id])
        ->and(array_keys($added))->toEqualCanonicalizing(['industry', 'founded_year', 'location', 'employee_range'])
        ->and(AutofillSetting::fromAdditional($notes->fresh()->settings->additional)->stored())->toBe(['mode' => 'off'])
        ->and(CustomAttribute::query()->where('entity_type', 'company')->whereRaw('lower(name) = ?', ['description'])->count())->toBe(1)
        ->and($this->workspace->fresh()->enrichment_settings->addedFields)->toHaveCount(5);
});

it('still dispatches the lookup when a member adds a default at the same moment', function (): void {
    Queue::fake([LookUpEnrichment::class]);
    $collided = false;
    CustomAttribute::creating(static function (CustomAttribute $attribute) use (&$collided): void {
        if (! $collided && $attribute->code === 'industry') {
            $collided = true;
            DB::table($attribute->getTable())->insert([...$attribute->getAttributes(), 'id' => (string) Str::ulid()]);
        }
    });
    $first = enrichableCompany($this->user, 'Birch');
    $second = enrichableCompany($this->user, 'Oak', ['oak.test']);
    enrichmentOverApi($this->user);
    $run = fn (Company $company): TestResponse => $this->postJson('/api/v1/enrichments/run', [
        'ids' => [$this->postJson('/api/v1/enrichments', ['kind' => 'companies.profile', 'record_ids' => [$company->id]])->json('data.0.id')],
    ]);

    $run($first)->assertOk()->assertJsonPath('data.0.error', null)->assertJsonPath('data.0.status', 'queued');

    Queue::assertPushed(LookUpEnrichment::class, 1);
    expect($collided)->toBeTrue()
        ->and(array_keys(enrichedDefaults($this->workspace, 'company')))->toBe(['description', 'location', 'employee_range', 'founded_year'])
        ->and($this->workspace->fresh()->enrichment_settings->addedFields)->not->toContain('companies.profile:industry');

    $run($second)->assertOk()->assertJsonPath('data.0.error', null);

    Queue::assertPushed(LookUpEnrichment::class, 2);
    expect(array_keys(enrichedDefaults($this->workspace, 'company')))->toContain('industry')
        ->and($this->workspace->fresh()->enrichment_settings->addedFields)->toHaveCount(5);
});

it('adds nothing while the allowance is 0', function (): void {
    Queue::fake([LookUpEnrichment::class]);
    $company = enrichableCompany($this->user, 'Birch');
    enrichmentOverApi($this->user);
    $id = $this->postJson('/api/v1/enrichments', ['kind' => 'companies.profile', 'record_ids' => [$company->id]])->assertOk()->json('data.0.id');
    $month = today('UTC')->startOfMonth()->toDateString();
    DB::table('linkedin_usage')->insert(['workspace_id' => $this->workspace->id, 'month' => $month, 'spend_day' => $month, 'attempts' => 500]);

    $this->postJson('/api/v1/enrichments/run', ['ids' => [$id]])->assertOk()->assertJsonPath('data.0.error', 'allowance');
    config(['enrichment.allowance' => 0]);
    $this->postJson('/api/v1/enrichments/run', ['ids' => [$id]])->assertForbidden();

    Queue::assertNothingPushed();
    expect(enrichedDefaults($this->workspace, 'company'))->toBe([])
        ->and($this->workspace->fresh()->enrichment_settings->addedFields)->toBe([]);
});

it('fills the defaults from a profile stored before they existed without a call', function (): void {
    Queue::fake([LookUpEnrichment::class]);
    $earlier = enrichableCompany($this->user, 'Birch');
    storedProfile($earlier, [
        'description' => 'Birch Works makes software.', 'industry' => 'Software', 'employee_range' => '11-50',
        'founded_year' => 1999, 'city' => 'Lisbon', 'country' => 'Portugal',
    ]);

    enrichCompanyOnPage(enrichableCompany($this->user, 'Oak', ['oak.test']));

    $added = enrichedDefaults($this->workspace, 'company');
    expect(mappedValue($earlier, $added['description']))->toBe('Birch Works makes software.')
        ->and(mappedValue($earlier, $added['industry']))->toBe('Software')
        ->and(mappedValue($earlier, $added['location']))->toBe('Lisbon, Portugal')
        ->and(mappedValue($earlier, $added['employee_range']))->toBe($added['employee_range']->options()->where('name', '11-50')->value('id'))
        ->and((int) mappedValue($earlier, $added['founded_year']))->toBe(1999)
        ->and($this->http->recorded())->toBeEmpty();
});

it('joins city, region and country into the location', function (array $parts, ?string $location): void {
    Queue::fake([LookUpEnrichment::class]);
    $earlier = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    storedProfile($earlier, $parts);

    enrichOnPage(enrichablePerson($this->user, 'sam@example.test'));

    $added = enrichedDefaults($this->workspace, 'people');
    expect(array_keys($added))->toBe(['location'])
        ->and(mappedValue($earlier, $added['location']))->toBe($location)
        ->and($this->http->recorded())->toBeEmpty();
})->with([
    'every part' => [['city' => 'Lisbon', 'region' => 'Lisbon District', 'country' => 'Portugal'], 'Lisbon, Lisbon District, Portugal'],
    'a blank region' => [['city' => 'Portland', 'region' => '', 'country' => 'United States'], 'Portland, United States'],
    'a country alone' => [['country' => 'Germany'], 'Germany'],
    'no part' => [['headline' => 'Founder'], null],
]);

/** @return array<string, CustomAttribute> */
function enrichedDefaults(Workspace $workspace, string $entity): array
{
    $attributes = resolve(CurrentWorkspace::class)->within($workspace, fn (): array => CustomAttribute::query()->withoutGlobalScopes()
        ->where('tenant_id', $workspace->id)->where('entity_type', $entity)->orderBy('sort_order')->get()->all());
    $mapped = [];
    foreach ($attributes as $attribute) {
        $field = AutofillSetting::fromAdditional($attribute->settings->additional)->enrichedFrom();
        if ($field instanceof EnrichmentField) {
            $mapped[$field->value] = $attribute;
        }
    }

    return $mapped;
}
