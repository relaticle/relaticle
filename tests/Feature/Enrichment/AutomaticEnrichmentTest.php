<?php

declare(strict_types=1);

use App\Actions\Company\CreateCompany;
use App\Actions\Company\UpdateCompany;
use App\Actions\CustomAttributes\SetCustomAttributeOptions;
use App\Actions\People\CreatePeople;
use App\Actions\People\UpdatePeople;
use App\Enums\CreationSource;
use App\Enums\WorkspaceRole;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\ActivityLog\Activity;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentSource;
use App\Support\CurrentWorkspace;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Filament\Integration\Support\ValueMenuTarget;
use Relaticle\CustomAttributes\Livewire\ValueMenu;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\EmailIntegration\Actions\AutoCreateCompanyAction;
use Relaticle\EmailIntegration\Actions\AutoCreatePersonAction;
use Relaticle\Enrichment\Actions\EnrichAsOwner;
use Relaticle\Enrichment\Actions\EnrichImportedRecords;
use Relaticle\Enrichment\Actions\RefreshEnrichments;
use Relaticle\Enrichment\Agents\AutofillAgent;
use Relaticle\Enrichment\Console\Commands\RefreshEnrichmentsCommand;
use Relaticle\Enrichment\Console\Commands\RunQueuedEnrichmentsCommand;
use Relaticle\Enrichment\Console\Commands\SweepEnrichmentsCommand;
use Relaticle\Enrichment\EnrichmentServiceProvider;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Jobs\EnrichNewRecord;
use Relaticle\Enrichment\Jobs\LookUpEnrichment;
use Relaticle\Enrichment\Jobs\StoreEnrichedPhoto;
use Relaticle\Enrichment\Models\Enrichment;
use Relaticle\Enrichment\Suppressions;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Enums\RowMatchAction;
use Relaticle\ImportWizard\Jobs\ExecuteImportJob;
use Relaticle\ImportWizard\Store\ImportStore;
use Relaticle\OnboardSeed\OnboardSeedManager;
use Tests\Helpers\ImportExecutionFixture;

mutates(
    EnrichAsOwner::class,
    EnrichImportedRecords::class,
    EnrichNewRecord::class,
    EnrichmentServiceProvider::class,
    RefreshEnrichments::class,
    RefreshEnrichmentsCommand::class,
    RunQueuedEnrichmentsCommand::class,
    SweepEnrichmentsCommand::class,
);

beforeEach(function (): void {
    Http::fake();
    Queue::fake([LookUpEnrichment::class]);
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
    $this->paid = [];
    $this->lookups = 0;
});

afterEach(function (): void {
    Http::assertNothingSent();
    $gateway = resolve('enrichment.http');
    expect(enrichmentCallLog($gateway))->toBe($this->paid)
        ->and($gateway->recorded()->count() - count($this->paid))->toBe($this->lookups);
});

/** @return array{People, People|Company} */
function recordsArrivingFrom(CreationSource $source, User $user, string $domain = 'birch.test'): array
{
    $workspace = $user->currentWorkspace;

    return match ($source) {
        CreationSource::IMPORT => importedPeople($user, ["sam.thomas@{$domain}", "ada.lovelace@{$domain}"]),
        CreationSource::MAILBOX => [
            resolve(AutoCreatePersonAction::class)->execute('Sam Thomas', "sam.thomas@{$domain}", $workspace->getKey(), $workspace),
            resolve(AutoCreateCompanyAction::class)->execute($domain, $workspace->getKey()),
        ],
        default => CurrentSource::during($source, fn (): array => [
            resolve(CreatePeople::class)->execute($user, ['name' => 'Sam Thomas', 'custom_attributes' => ['emails' => ["sam.thomas@{$domain}"]]]),
            resolve(CreateCompany::class)->execute($user, ['name' => Str::headline(Str::before($domain, '.')), 'custom_attributes' => ['domains' => [$domain]]]),
        ]),
    };
}

/**
 * @param  list<string>  $emails
 * @return array{People, People}
 */
function importedPeople(User $user, array $emails): array
{
    $context = (object) ['user' => $user, 'workspace' => $user->currentWorkspace];
    $rows = array_map(fn (string $email, int $index): array => ImportExecutionFixture::row($index + 2, [
        'Name' => Str::headline(Str::before($email, '@')), 'Email' => $email,
    ], ['match_action' => RowMatchAction::Create->value]), $emails, array_keys($emails));
    [$import] = ImportExecutionFixture::readyStore($context, ['Name', 'Email'], $rows, [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Email', target: 'custom_attributes_emails'),
    ]);

    try {
        dispatch(new ExecuteImportJob($import->id, $user->currentWorkspace->getKey()));
    } finally {
        ImportStore::delete($import->id);
    }

    $people = People::query()->where('creation_source', CreationSource::IMPORT)->oldest('id')->get();
    expect($people)->toHaveCount(2);

    return [$people[0], $people[1]];
}

function lookupOf(People|Company $record): Enrichment
{
    return Enrichment::query()->forRecord($record)->lookups()->sole();
}

it('looks up a new person with an address and a new company with a domain', function (CreationSource $source): void {
    [$first, $second] = recordsArrivingFrom($source, $this->user);

    expect($first->creation_source)->toBe($source)
        ->and($second->creation_source)->toBe($source)
        ->and(lookupOf($first))->status->toBe(EnrichmentStatus::Queued)->source->toBe(CreationSource::SYSTEM)
        ->and(lookupOf($second))->status->toBe(EnrichmentStatus::Queued)->source->toBe(CreationSource::SYSTEM)
        ->and($this->usage->value('attempts'))->toBe(2);
    Queue::assertPushedOn('enrichment', LookUpEnrichment::class);
    Queue::assertPushed(LookUpEnrichment::class, 2);
})->with([
    CreationSource::WEB,
    CreationSource::MAILBOX,
    CreationSource::IMPORT,
    CreationSource::API,
    CreationSource::MCP,
    CreationSource::CHAT,
]);

it('skips sample records', function (): void {
    expect(resolve(OnboardSeedManager::class)->generateFor($this->user, $this->workspace, 'sales'))->toBeTrue();
    [$person, $company] = recordsArrivingFrom(CreationSource::SAMPLE, $this->user);

    expect(People::query()->where('creation_source', CreationSource::SAMPLE)->count())->toBeGreaterThan(1)
        ->and($person->creation_source)->toBe(CreationSource::SAMPLE)
        ->and($company->creation_source)->toBe(CreationSource::SAMPLE)
        ->and(Enrichment::query()->count())->toBe(0);
    Queue::assertNotPushed(LookUpEnrichment::class);

    $this->artisan('enrichment:sweep --force')->assertSuccessful();

    expect(Enrichment::query()->count())->toBe(0);
    Queue::assertNotPushed(LookUpEnrichment::class);
});

it('sends nothing from a workspace with no allowance', function (): void {
    config(['enrichment.allowance' => 0]);
    Queue::fake([LookUpEnrichment::class, EnrichNewRecord::class]);

    recordsArrivingFrom(CreationSource::WEB, $this->user);
    recordsArrivingFrom(CreationSource::MAILBOX, $this->user, 'oak.test');
    $this->artisan('enrichment:sweep --force')->assertSuccessful();
    $this->artisan('enrichment:run')->assertSuccessful();

    expect(Enrichment::query()->count())->toBe(0)
        ->and($this->usage->count())->toBe(0);
    Queue::assertNotPushed(EnrichNewRecord::class);
    Queue::assertNotPushed(LookUpEnrichment::class);
});

it('acts as the workspace owner', function (): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $member->switchWorkspace($this->workspace);
    $this->actingAs($member);

    [$person, $company] = recordsArrivingFrom(CreationSource::WEB, $member->fresh());

    expect($person->creator_id)->toBe($member->id)
        ->and(lookupOf($person)->requested_by)->toBe($this->user->id)
        ->and(lookupOf($company)->requested_by)->toBe($this->user->id);
});

it('sweeps existing records once, newest first, inside the allowance', function (): void {
    config(['enrichment.allowance' => 0]);
    $this->travelTo('2026-12-10 10:00:00');
    $oldest = enrichablePerson($this->user, 'ada.lovelace@birch.test', 'Ada Lovelace');
    $this->travel(1)->minute();
    $company = enrichableCompany($this->user, 'Birch');
    $this->travel(1)->minute();
    $newest = enrichablePerson($this->user, 'sam.thomas@birch.test');
    $this->travel(1)->minute();
    $addressless = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Lee Park']);
    config(['enrichment.allowance' => 2]);

    $this->artisan('enrichment:sweep')->expectsOutput('4 record(s) have no lookup. Run with --force to request them.')->assertSuccessful();

    expect(Enrichment::query()->count())->toBe(0);

    $this->artisan('enrichment:sweep --force')
        ->expectsOutput('Requested lookups for 4 record(s) and queued 2. The rest wait for the allowance or cannot be looked up.')
        ->assertSuccessful();

    expect(lookupOf($newest))->status->toBe(EnrichmentStatus::Queued)->requested_by->toBe($this->user->id)
        ->and(lookupOf($company)->status)->toBe(EnrichmentStatus::Queued)
        ->and(lookupOf($oldest))->status->toBe(EnrichmentStatus::Expired)->error->toBe('allowance')
        ->and(Enrichment::query()->forRecord($addressless)->exists())->toBeFalse()
        ->and($this->usage->value('attempts'))->toBe(2);
    Queue::assertPushed(LookUpEnrichment::class, 2);

    $this->artisan('enrichment:sweep --force')
        ->expectsOutput('Requested lookups for 0 record(s) and queued 0. The rest wait for the allowance or cannot be looked up.')
        ->assertSuccessful();

    expect(Enrichment::query()->count())->toBe(3);
    Queue::assertPushed(LookUpEnrichment::class, 2);
});

it('looks up a record on the next sweep once it gains an address', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Lee Park']);

    expect(Enrichment::query()->forRecord($person)->exists())->toBeFalse();

    resolve(UpdatePeople::class)->execute($this->user, $person->fresh(), ['custom_attributes' => ['emails' => ['lee.park@birch.test']]]);

    expect(Enrichment::query()->forRecord($person)->exists())->toBeFalse();

    $this->artisan('enrichment:sweep --force')
        ->expectsOutput('Requested lookups for 1 record(s) and queued 1. The rest wait for the allowance or cannot be looked up.')
        ->assertSuccessful();

    expect(lookupOf($person)->status)->toBe(EnrichmentStatus::Queued);

    $this->artisan('enrichment:sweep --force')
        ->expectsOutput('Requested lookups for 0 record(s) and queued 0. The rest wait for the allowance or cannot be looked up.')
        ->assertSuccessful();

    Queue::assertPushed(LookUpEnrichment::class, 1);
});

it('asks once for the people an import creates, after their addresses are saved', function (): void {
    Queue::fake([LookUpEnrichment::class, EnrichNewRecord::class]);

    importedPeople($this->user, ['sam.thomas@birch.test', 'ada.lovelace@birch.test']);

    expect(Enrichment::query()->count())->toBe(0);
    Queue::assertPushedOn('enrichment', EnrichNewRecord::class);
    Queue::assertPushed(EnrichNewRecord::class, 1);
});

it('resumes the newest waiting record first, whatever its kind or row', function (): void {
    $this->travelTo('2026-12-20 10:00:00');
    config(['enrichment.allowance' => 0]);
    $oldest = enrichablePerson($this->user, 'ada.lovelace@birch.test', 'Ada Lovelace');
    $this->travel(1)->minute();
    $older = enrichablePerson($this->user, 'sam.thomas@birch.test');
    $this->travel(1)->minute();
    $newest = enrichableCompany($this->user, 'Birch');
    config(['enrichment.allowance' => 1]);
    $this->usage->insert(['workspace_id' => $this->workspace->id, 'month' => '2026-12-01', 'spend_day' => '2026-12-20', 'attempts' => 1]);
    foreach ([$newest, $oldest, $older] as $record) {
        $this->travel(1)->minute();
        resolve(EnrichAsOwner::class)->execute($this->workspace, EnrichmentKind::lookingUp($record), [$record->getKey()]);
    }

    expect(Enrichment::query()->where('error', 'allowance')->count())->toBe(3);

    $this->travelTo('2027-01-01 00:30:00');
    $this->artisan('enrichment:run')->expectsOutput('Failed 0, dispatched 0 and resumed 1 enrichment(s).')->assertSuccessful();

    expect(lookupOf($newest)->status)->toBe(EnrichmentStatus::Queued)
        ->and(lookupOf($older))->status->toBe(EnrichmentStatus::Expired)->error->toBe('allowance')
        ->and(lookupOf($oldest))->status->toBe(EnrichmentStatus::Expired)->error->toBe('allowance');
    Queue::assertPushed(LookUpEnrichment::class, 1);
});

it('holds a row the allowance cannot cover until the month turns', function (): void {
    $this->travelTo('2026-12-20 10:00:00');
    config(['enrichment.allowance' => 2]);
    $synced = collect(['ada.lovelace@birch.test', 'sam.thomas@birch.test', 'lee.parker@birch.test'])
        ->map(fn (string $email): People => resolve(AutoCreatePersonAction::class)->execute(Str::headline(Str::before($email, '@')), $email, $this->workspace->getKey(), $this->workspace));
    $waiting = lookupOf($synced->last());

    expect($synced->map(fn (People $person): EnrichmentStatus => lookupOf($person)->status)->all())
        ->toBe([EnrichmentStatus::Queued, EnrichmentStatus::Queued, EnrichmentStatus::Expired])
        ->and($waiting->error)->toBe('allowance');

    $this->artisan('enrichment:run')->assertSuccessful();

    expect($waiting->fresh())->status->toBe(EnrichmentStatus::Expired)->error->toBe('allowance');
    Queue::assertPushed(LookUpEnrichment::class, 4);

    $this->travelTo('2027-01-01 00:30:00');
    $this->artisan('enrichment:run')->expectsOutput('Failed 0, dispatched 2 and resumed 1 enrichment(s).')->assertSuccessful();

    expect($waiting->fresh())->status->toBe(EnrichmentStatus::Queued)->error->toBeNull()->reserved_month->toDateString()->toBe('2027-01-01')
        ->and($this->usage->where('month', '2027-01-01')->value('attempts'))->toBe(1);
    Queue::assertPushed(LookUpEnrichment::class, 7);
});

it('looks up after the record commits', function (): void {
    rescue(fn (): mixed => DB::transaction(function (): never {
        recordsArrivingFrom(CreationSource::WEB, $this->user);

        throw new RuntimeException('rolled back');
    }), report: false);

    expect(Enrichment::query()->count())->toBe(0);

    DB::transaction(function (): void {
        recordsArrivingFrom(CreationSource::WEB, $this->user);

        expect(Enrichment::query()->count())->toBe(0);
        Queue::assertNotPushed(LookUpEnrichment::class);
    });

    expect(Enrichment::query()->count())->toBe(2);
    Queue::assertPushed(LookUpEnrichment::class, 2);

    Queue::fake([LookUpEnrichment::class, EnrichNewRecord::class]);
    recordsArrivingFrom(CreationSource::MAILBOX, $this->user, 'oak.test');

    expect(Enrichment::query()->count())->toBe(2);
    Queue::assertPushedOn('enrichment', EnrichNewRecord::class);
    Queue::assertPushed(EnrichNewRecord::class, 2);
    Queue::assertNotPushed(LookUpEnrichment::class);
});

/** @return array{People, ResponseSequence} */
function matchedForRefresh(object $test, string $title, string $headline, bool $employed = true): array
{
    $person = enrichablePerson($test->user, 'nora@example.test', 'Nora Reyes');
    if ($employed) {
        $person->company()->associate(Company::factory()->recycle([$test->user, $test->workspace])->create([
            'name' => 'Birch Group', 'custom_attributes' => ['linkedin' => ['https://www.linkedin.com/company/birch']],
        ]))->save();
    }

    $calls = linkedinGateway()->fakeSequence('https://treg.to/call/*');
    linkedInMatch($calls, 'nora', refreshProfile($title, $headline));
    enrichNow($person);

    return [$person, $calls];
}

function refreshProfile(string $title, string $headline, string $employer = 'https://www.linkedin.com/company/birch', array $element = []): array
{
    return ['firstName' => 'Nora', 'lastName' => 'Reyes', 'headline' => $headline, 'currentPosition' => [['position' => $title, 'companyLinkedinUrl' => $employer]], ...$element];
}

function refreshedWith(ResponseSequence $calls, string $title, string $headline, string $employer = 'https://www.linkedin.com/company/birch', array $element = []): void
{
    $calls->push(linkedInProfile('nora', refreshProfile($title, $headline, $employer, $element)), 200, ['X-Treg-Cost-Micro' => '4000']);
}

/** @return list<array{string, array<string, mixed>}> */
function refreshCallLog(int $refreshes): array
{
    $profile = ['harvestapi.linkedin.user.profile.main', ['main' => 'true', 'url' => 'https://www.linkedin.com/in/nora']];

    return [['getleadsio.people.enrich.from_email', ['items' => [['email' => 'nora@example.test']]]], $profile, ...array_fill(0, $refreshes, $profile)];
}

function valueRow(People $person, CustomAttribute $attribute): CustomAttributeValue
{
    return CustomAttributeValue::query()->where('entity_id', $person->id)->where('custom_attribute_id', $attribute->id)->sole();
}

it('refreshes a matched record with one profile call and one match', function (): void {
    Queue::fake([EnrichNewRecord::class]);
    $this->travelTo('2026-12-10 10:00:00');
    [$person, $calls] = matchedForRefresh($this, 'Founder', 'Head of Growth');
    $this->travelTo('2027-06-11 10:00:00');
    refreshedWith($calls, 'Founder', 'VP of Growth');

    $this->artisan('enrichment:refresh')->expectsOutput('Queued 1 refresh(es).')->assertSuccessful();

    expect(lookupOf($person))->status->toBe(EnrichmentStatus::Applied)->attempt->toBe(1)->requested_by->toBe($this->user->id)
        ->looked_up_at->toDateTimeString()->toBe('2027-06-11 10:00:00')
        ->profile->headline->toBe('VP of Growth')
        ->and($this->usage->where('month', '2027-06-01')->value('attempts'))->toBe(1);
    [$this->paid, $this->lookups] = [refreshCallLog(1), 2];
});

it('updates a value nobody edited', function (): void {
    Queue::fake([EnrichNewRecord::class]);
    $this->travelTo('2026-12-10 10:00:00');
    [$person, $calls] = matchedForRefresh($this, 'Founder', 'Head of Growth');
    $description = enrichedAttribute($this->workspace, 'people', 'description');
    $jobTitle = enrichedAttribute($this->workspace, 'people', 'job_title');
    $written = count(lookupOf($person)->written);

    expect(enrichedTitle($person))->toBe('Founder')
        ->and(mappedValue($person, $description))->toBe('Head of Growth');

    $this->travelTo('2027-06-11 10:00:00');
    refreshedWith($calls, 'CEO', 'VP of Growth');
    $this->artisan('enrichment:refresh')->assertSuccessful();

    $row = lookupOf($person);
    expect(enrichedTitle($person))->toBe('CEO')
        ->and(mappedValue($person, $description))->toBe('VP of Growth')
        ->and(valueRow($person, $jobTitle))->source->toBe(WriteSource::Enrichment)->updated_at->toDateTimeString()->toBe('2027-06-11 10:00:00')
        ->and(valueRow($person, $description))->source->toBe(WriteSource::Enrichment)->updated_at->toDateTimeString()->toBe('2027-06-11 10:00:00')
        ->and(array_map(fn (array $entry): array => [$entry['target'], $entry['before'], $entry['after']], array_slice($row->written, $written)))->toBe([
            ['job_title', 'Founder', 'CEO'],
            ['description', 'Head of Growth', 'VP of Growth'],
        ]);
    [$this->paid, $this->lookups] = [refreshCallLog(1), 2];
});

it('leaves an edited or a cleared value alone and suggests nothing', function (string $action, ?string $kept): void {
    Queue::fake([EnrichNewRecord::class]);
    $this->travelTo('2026-12-10 10:00:00');
    [$person, $calls] = matchedForRefresh($this, 'Founder', 'Head of Growth');
    $attributes = [enrichedAttribute($this->workspace, 'people', 'job_title'), enrichedAttribute($this->workspace, 'people', 'description')];
    foreach ($attributes as $attribute) {
        livewire(ValueMenu::class)->call($action, ValueMenuTarget::key($person), $attribute->id, ...array_filter([$kept]))->assertReturned(true);
    }
    $written = lookupOf($person)->written;

    $this->travelTo('2027-06-11 10:00:00');
    refreshedWith($calls, 'CEO', 'VP of Growth');
    $this->artisan('enrichment:refresh')->expectsOutput('Queued 1 refresh(es).')->assertSuccessful();

    expect(array_map(fn (CustomAttribute $attribute): mixed => mappedValue($person, $attribute), $attributes))->toBe([$kept, $kept])
        ->and(lookupOf($person))->status->toBe(EnrichmentStatus::Applied)->written->toBe($written);
    [$this->paid, $this->lookups] = [refreshCallLog(1), 2];
})->with([
    'edited' => ['paste', 'Typed by a member'],
    'cleared' => ['clear', null],
]);

it('never creates a company', function (): void {
    Queue::fake([EnrichNewRecord::class]);
    $this->travelTo('2026-12-10 10:00:00');
    [$person, $calls] = matchedForRefresh($this, 'Founder', 'Head of Growth', employed: false);
    $companies = Company::query()->count();

    $this->travelTo('2027-06-11 10:00:00');
    refreshedWith($calls, 'CEO', 'VP of Growth', 'https://www.linkedin.com/company/oak-labs');
    $this->artisan('enrichment:refresh')->expectsOutput('Queued 1 refresh(es).')->assertSuccessful();

    expect(Company::query()->count())->toBe($companies)
        ->and($person->fresh()->company_id)->toBeNull()
        ->and(enrichedTitle($person))->toBeNull()
        ->and(lookupOf($person)->writtenTargets())->not->toContain('company');
    [$this->paid, $this->lookups] = [refreshCallLog(1), 2];
});

it('sends nothing for a record refreshed less than 6 months ago', function (): void {
    Queue::fake([EnrichNewRecord::class]);
    $this->travelTo('2026-12-10 10:00:00');
    [$person, $calls] = matchedForRefresh($this, 'Founder', 'Head of Growth');

    $this->travelTo('2027-06-09 10:00:00');
    $this->artisan('enrichment:refresh')->expectsOutput('Queued 0 refresh(es).')->assertSuccessful();

    $this->travelTo('2027-06-11 10:00:00');
    refreshedWith($calls, 'Founder', 'VP of Growth');
    $this->artisan('enrichment:refresh')->expectsOutput('Queued 1 refresh(es).')->assertSuccessful();
    $this->travel(1)->month();
    $this->artisan('enrichment:refresh')->expectsOutput('Queued 0 refresh(es).')->assertSuccessful();

    expect(lookupOf($person))->attempt->toBe(1)->looked_up_at->toDateTimeString()->toBe('2027-06-11 10:00:00');
    [$this->paid, $this->lookups] = [refreshCallLog(1), 2];
});

it('keeps a cleared value empty after its change log is pruned', function (): void {
    Queue::fake([EnrichNewRecord::class]);
    $this->travelTo('2026-12-10 10:00:00');
    [$person, $calls] = matchedForRefresh($this, 'Founder', 'Head of Growth');
    $summary = mappingAttribute($this->workspace, 'people', 'Summary', 'text');
    $summary->update(['settings' => new CustomAttributeSettingsData(additional: ['autofill' => [
        'enabled' => true, 'type' => 'summarize', 'prompt' => 'Summarize the person.', 'confidence' => true, 'new_options' => false,
    ]])]);
    AutofillAgent::fake([['value' => 'Filled by AI', 'confidence' => 0.8, 'reasoning' => '', 'sources' => []]]);
    $autofill = fn (): Testable => livewire(ViewPeople::class, ['record' => $person->id])
        ->callAction(TestAction::make('autofill')->schemaComponent('quickActions', schema: 'infolist'));
    $autofill();
    $location = enrichedAttribute($this->workspace, 'people', 'location');
    livewire(ValueMenu::class)->call('paste', ValueMenuTarget::key($person), $location->id, 'Porto')->assertReturned(true);
    $attributes = [enrichedAttribute($this->workspace, 'people', 'job_title'), enrichedAttribute($this->workspace, 'people', 'description'), $summary->fresh(), $location];

    expect(array_map(fn (CustomAttribute $attribute): mixed => mappedValue($person, $attribute), $attributes))->toBe(['Founder', 'Head of Growth', 'Filled by AI', 'Porto']);

    foreach ($attributes as $attribute) {
        livewire(ValueMenu::class)->call('clear', ValueMenuTarget::key($person), $attribute->id)->assertReturned(true);
    }
    $this->travelTo('2027-12-11 10:00:00');
    $this->artisan('activitylog:clean', ['--force' => true])->assertSuccessful();

    expect(Activity::query()->withoutGlobalScopes()->forSubject($person)->exists())->toBeFalse();

    refreshedWith($calls, 'CEO', 'VP of Growth', element: ['location' => ['parsed' => ['city' => 'Lisbon', 'country' => 'Portugal']]]);
    $this->artisan('enrichment:refresh')->expectsOutput('Queued 1 refresh(es).')->assertSuccessful();
    $autofill();

    expect(array_map(fn (CustomAttribute $attribute): mixed => mappedValue($person, $attribute), $attributes))->toBe([null, null, null, null])
        ->and(lookupOf($person)->profile)->toMatchArray(['city' => 'Lisbon', 'country' => 'Portugal'])
        ->and(lookupOf($person)->looked_up_at->toDateTimeString())->toBe('2027-12-11 10:00:00');
    AutofillAgent::assertPromptedTimes(1);
    [$this->paid, $this->lookups] = [refreshCallLog(1), 2];
});

function dueRow(People|Company $record, array $attributes = []): Enrichment
{
    return Enrichment::factory()->create([
        'workspace_id' => $record->workspace_id, 'record_type' => $record->getMorphClass(), 'record_id' => $record->getKey(),
        'kind' => EnrichmentKind::lookingUp($record), 'status' => EnrichmentStatus::Applied, 'looked_up_at' => '2026-11-01 10:00:00',
        'inputs_fingerprint' => str_repeat('0', 64), ...$attributes,
    ]);
}

function linkedPerson(User $user, int $number): People
{
    return resolve(CurrentWorkspace::class)->within($user->currentWorkspace, fn (): People => People::factory()->recycle([$user, $user->currentWorkspace])->create([
        'name' => "Lee Park {$number}", 'custom_attributes' => ['linkedin' => ["https://www.linkedin.com/in/lee-park-{$number}"]],
    ]));
}

it('retries a refresh whose profile call failed on the next daily run', function (): void {
    Queue::fake([EnrichNewRecord::class]);
    $this->travelTo('2026-12-10 10:00:00');
    [$person, $calls] = matchedForRefresh($this, 'Founder', 'Head of Growth');
    $written = lookupOf($person)->written;
    $this->travelTo('2027-06-11 10:00:00');
    $calls->push(['error' => 'invalid_request'], 422, ['X-Treg-Cost-Micro' => '0']);

    $this->artisan('enrichment:refresh')->expectsOutput('Queued 1 refresh(es).')->assertSuccessful();

    expect(lookupOf($person))->status->toBe(EnrichmentStatus::Applied)->error->toBe('failed')->refresh_failures->toBe(1)
        ->looked_up_at->toDateTimeString()->toBe('2026-12-10 10:00:00')
        ->written->toBe($written)
        ->profile->headline->toBe('Head of Growth')
        ->and(enrichedTitle($person))->toBe('Founder')
        ->and((clone $this->usage)->where('month', '2027-06-01')->value('attempts'))->toBe(0);

    $this->travel(1)->day();
    refreshedWith($calls, 'CEO', 'VP of Growth');
    $this->artisan('enrichment:refresh')->expectsOutput('Queued 1 refresh(es).')->assertSuccessful();

    expect(lookupOf($person))->status->toBe(EnrichmentStatus::Applied)->error->toBeNull()->refresh_failures->toBeNull()
        ->looked_up_at->toDateTimeString()->toBe('2027-06-12 10:00:00')
        ->and(enrichedTitle($person))->toBe('CEO')
        ->and((clone $this->usage)->where('month', '2027-06-01')->value('attempts'))->toBe(1);
    [$this->paid, $this->lookups] = [refreshCallLog(2), 3];
});

it('keeps the record\'s values when a refresh finds no match, and stays applied', function (): void {
    Queue::fake([EnrichNewRecord::class]);
    $this->travelTo('2026-12-10 10:00:00');
    [$person, $calls] = matchedForRefresh($this, 'Founder', 'Head of Growth');
    $description = enrichedAttribute($this->workspace, 'people', 'description');
    $written = lookupOf($person)->written;
    $this->travelTo('2027-06-11 10:00:00');
    refreshedWith($calls, 'CEO', 'VP of Growth', element: ['firstName' => 'Sam', 'lastName' => 'Thomas']);

    $this->artisan('enrichment:refresh')->expectsOutput('Queued 1 refresh(es).')->assertSuccessful();

    expect(lookupOf($person))->status->toBe(EnrichmentStatus::Applied)->error->toBe('no_match')->refresh_failures->toBe(1)
        ->looked_up_at->toDateTimeString()->toBe('2026-12-10 10:00:00')
        ->written->toBe($written)
        ->profile->headline->toBe('Head of Growth')
        ->and(enrichedTitle($person))->toBe('Founder')
        ->and(mappedValue($person, $description))->toBe('Head of Growth')
        ->and(savedLinkedIn($person))->toBe(['https://www.linkedin.com/in/nora'])
        ->and((clone $this->usage)->where('month', '2027-06-01')->value('attempts'))->toBe(0);
    [$this->paid, $this->lookups] = [refreshCallLog(1), 2];
});

it('waits a full refresh period after three failed refreshes in a row', function (): void {
    Queue::fake([EnrichNewRecord::class]);
    $this->travelTo('2026-12-10 10:00:00');
    [$person, $calls] = matchedForRefresh($this, 'Founder', 'Head of Growth');
    $this->travelTo('2027-06-11 10:00:00');
    foreach (range(1, 3) as $day) {
        $calls->push(['error' => 'invalid_request'], 422, ['X-Treg-Cost-Micro' => '0']);
        $this->artisan('enrichment:refresh')->expectsOutput('Queued 1 refresh(es).')->assertSuccessful();
        $this->travel(1)->day();
    }

    expect(lookupOf($person))->status->toBe(EnrichmentStatus::Applied)->error->toBe('failed')->refresh_failures->toBeNull()
        ->refresh_after->toDateTimeString()->toBe('2027-12-13 10:00:00')
        ->looked_up_at->toDateTimeString()->toBe('2026-12-10 10:00:00');

    $this->artisan('enrichment:refresh')->expectsOutput('Queued 0 refresh(es).')->assertSuccessful();
    $this->travelTo('2027-12-11 10:00:00');
    $this->artisan('enrichment:prune')->expectsOutput('Cleared 1 stored profile(s).')->assertSuccessful();
    $this->artisan('enrichment:refresh')->expectsOutput('Queued 0 refresh(es).')->assertSuccessful();

    expect(lookupOf($person)->profile)->toBeNull();
    $this->travelTo('2027-12-14 10:00:00');
    refreshedWith($calls, 'CEO', 'VP of Growth');
    $this->artisan('enrichment:refresh')->expectsOutput('Queued 1 refresh(es).')->assertSuccessful();

    expect(enrichedTitle($person))->toBe('CEO')
        ->and(lookupOf($person))->refresh_after->toBeNull()->looked_up_at->toDateTimeString()->toBe('2027-12-14 10:00:00');
    [$this->paid, $this->lookups] = [refreshCallLog(4), 5];
});

it('sends nothing while lookups wait for the allowance', function (): void {
    Queue::fake([EnrichNewRecord::class]);
    $this->travelTo('2026-12-10 10:00:00');
    [$person] = matchedForRefresh($this, 'Founder', 'Head of Growth');
    $this->travelTo('2027-06-11 10:00:00');
    $waiting = enrichablePerson($this->user, 'ada.lovelace@birch.test', 'Ada Lovelace');
    dueRow($waiting, ['status' => EnrichmentStatus::Expired, 'error' => 'allowance', 'looked_up_at' => null]);

    $this->artisan('enrichment:refresh')->expectsOutput('Queued 0 refresh(es).')->assertSuccessful();

    expect(lookupOf($person))->attempt->toBe(0)->looked_up_at->toDateTimeString()->toBe('2026-12-10 10:00:00');
    [$this->paid, $this->lookups] = [refreshCallLog(0), 1];
});

it('refreshes at most an even daily share of what the month has left', function (): void {
    Queue::fake([LookUpEnrichment::class, EnrichNewRecord::class]);
    config(['enrichment.allowance' => 300]);
    $this->travelTo('2027-06-01 10:00:00');
    foreach (range(1, 11) as $number) {
        dueRow(linkedPerson($this->user, $number));
    }

    $this->artisan('enrichment:refresh')->expectsOutput('Queued 10 refresh(es).')->assertSuccessful();

    expect(Enrichment::query()->where('status', EnrichmentStatus::Queued)->count())->toBe(10)
        ->and($this->usage->value('attempts'))->toBe(10);
    Queue::assertPushed(LookUpEnrichment::class, 10);
});

it('never asks for a record a refresh cannot look up', function (): void {
    Queue::fake([LookUpEnrichment::class, EnrichNewRecord::class]);
    $this->travelTo('2027-06-11 10:00:00');
    $unlinked = enrichablePerson($this->user, 'ada.lovelace@birch.test', 'Ada Lovelace');
    $deleted = linkedPerson($this->user, 1);
    $domainOnly = enrichableCompany($this->user, 'Oak', ['oak.test']);
    $rows = [dueRow($unlinked), dueRow($deleted), dueRow($domainOnly)];
    $deleted->delete();

    $this->artisan('enrichment:refresh')->expectsOutput('Queued 0 refresh(es).')->assertSuccessful();
    $this->artisan('enrichment:refresh')->expectsOutput('Queued 0 refresh(es).')->assertSuccessful();

    expect(array_map(fn (Enrichment $row): array => $row->fresh()->only(['status', 'inputs_fingerprint', 'attempt']), $rows))
        ->each->toBe(['status' => EnrichmentStatus::Applied, 'inputs_fingerprint' => str_repeat('0', 64), 'attempt' => 0])
        ->and($this->usage->count())->toBe(0);
    Queue::assertNotPushed(LookUpEnrichment::class);
});

it('keeps a value a member set back to what enrichment wrote', function (): void {
    Queue::fake([EnrichNewRecord::class]);
    $this->travelTo('2026-12-10 10:00:00');
    [$person, $calls] = matchedForRefresh($this, 'Founder', 'Head of Growth');
    $attributes = [enrichedAttribute($this->workspace, 'people', 'job_title'), enrichedAttribute($this->workspace, 'people', 'description')];
    foreach ($attributes as $attribute) {
        $enriched = mappedValue($person, $attribute);
        livewire(ValueMenu::class)->call('paste', ValueMenuTarget::key($person), $attribute->id, 'Typed by a member')->assertReturned(true);
        livewire(ValueMenu::class)->call('paste', ValueMenuTarget::key($person), $attribute->id, $enriched)->assertReturned(true);
    }

    $this->travelTo('2027-06-11 10:00:00');
    refreshedWith($calls, 'CEO', 'VP of Growth');
    $this->artisan('enrichment:refresh')->expectsOutput('Queued 1 refresh(es).')->assertSuccessful();

    expect(array_map(fn (CustomAttribute $attribute): mixed => mappedValue($person, $attribute), $attributes))->toBe(['Founder', 'Head of Growth'])
        ->and(array_map(fn (CustomAttribute $attribute): ?WriteSource => valueRow($person, $attribute)->source, $attributes))->toBe([WriteSource::User, WriteSource::User]);
    [$this->paid, $this->lookups] = [refreshCallLog(1), 2];
});

it('refreshes a company with one profile call, keeping an edit and a value cleared by deleting its option', function (): void {
    Queue::fake([EnrichNewRecord::class, StoreEnrichedPhoto::class]);
    $this->travelTo('2026-12-10 10:00:00');
    $company = enrichableCompany($this->user, 'Birch');
    $calls = linkedinGateway()->fakeSequence('https://treg.to/call/*');
    companyFound($calls, ['employee_count_range' => null], ['employeeCountRange' => null, 'employeeCount' => null]);
    enrichNow($company);
    [$description, $industry, $range] = array_map(
        fn (string $code): CustomAttribute => enrichedAttribute($this->workspace, 'company', $code),
        ['description', 'industry', 'employee_range'],
    );

    expect(mappedValue($company, $description))->toBe('Birch Works builds payment software.')
        ->and(mappedValue($company, $industry))->toBe('Software Development')
        ->and(mappedValue($company, $range))->toBeNull();

    livewire(ValueMenu::class)->call('paste', ValueMenuTarget::key($company), $industry->id, 'Furniture')->assertReturned(true);
    $options = $range->options->pluck('id', 'name');
    resolve(UpdateCompany::class)->execute($this->user, $company->fresh(), ['custom_attributes' => ['employee_range' => $options['51-200']]]);
    resolve(SetCustomAttributeOptions::class)->execute($this->user, $range, [
        'options' => $options->except('51-200')->map(fn (string $id, string $name): array => ['id' => $id, 'name' => $name, 'was' => $name])->values()->all(),
        'replacements' => [$options['51-200'] => null],
        'removed' => [$options['51-200']],
    ], capsClears: false);

    $this->travelTo('2027-06-11 10:00:00');
    $calls->push(linkedInCompanyAnswer(element: [
        'description' => 'Birch Works builds furniture software.', 'employeeCountRange' => ['start' => 201, 'end' => 500],
        'industries' => [['id' => '9', 'name' => 'Furniture Manufacturing', 'urn' => 'urn:li:industry:9', 'title' => 'Furniture Manufacturing', 'hierarchy' => 'Manufacturing']],
    ]), 200, ['X-Treg-Cost-Micro' => '1000']);
    $this->artisan('enrichment:refresh')->expectsOutput('Queued 1 refresh(es).')->assertSuccessful();

    expect(mappedValue($company, $description))->toBe('Birch Works builds furniture software.')
        ->and(mappedValue($company, $industry))->toBe('Furniture')
        ->and(mappedValue($company, $range->fresh()))->toBeNull()
        ->and(lookupOf($company))->status->toBe(EnrichmentStatus::Applied)->looked_up_at->toDateTimeString()->toBe('2027-06-11 10:00:00');
    $company = ['harvestapi.linkedin.company.profile', ['universalName' => 'birch-works']];
    [$this->paid, $this->lookups] = [[['getleadsio.companies.enrich', ['domain' => 'birch.test']], $company, $company], 2];
});

it('flushes pending custom attributes before dispatching EnrichNewRecord on non-transactional create', function (): void {
    $valuesAtCreated = null;
    People::created(static function (People $record) use (&$valuesAtCreated): void {
        $valuesAtCreated = $record->customAttributeValues()->count();
    });

    $person = People::query()->create([
        'workspace_id' => $this->workspace->getKey(),
        'creator_id' => $this->user->getKey(),
        'name' => 'Nora Reyes',
        'custom_attributes' => ['emails' => ['nora@example.test']],
    ]);

    expect($valuesAtCreated)->toBeGreaterThan(0)
        ->and(lookupOf($person)?->status)->toBe(EnrichmentStatus::Queued);
});

it('dispatches StoreEnrichedPhoto onto the enrichment queue and ignores Suppressions without a workspace', function (): void {
    $job = new StoreEnrichedPhoto('row-1', $this->workspace->getKey(), 'cand-1', 'https://media.licdn.com/dms/image/nora.jpg');

    expect($job->queue)->toBe('enrichment');

    resolve(CurrentWorkspace::class)->forget();
    $suppressions = resolve(Suppressions::class);
    $suppressions->suppress('nora@example.test');

    expect($suppressions->suppressed('nora@example.test'))->toBeFalse();
});
