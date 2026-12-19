<?php

declare(strict_types=1);

use App\Actions\Company\CreateCompany;
use App\Actions\People\CreatePeople;
use App\Actions\People\UpdatePeople;
use App\Enums\CreationSource;
use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentSource;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\EmailIntegration\Actions\AutoCreateCompanyAction;
use Relaticle\EmailIntegration\Actions\AutoCreatePersonAction;
use Relaticle\Enrichment\Actions\EnrichAsOwner;
use Relaticle\Enrichment\Actions\EnrichImportedRecords;
use Relaticle\Enrichment\Console\Commands\RunQueuedEnrichmentsCommand;
use Relaticle\Enrichment\Console\Commands\SweepEnrichmentsCommand;
use Relaticle\Enrichment\EnrichmentServiceProvider;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Jobs\EnrichNewRecord;
use Relaticle\Enrichment\Jobs\LookUpEnrichment;
use Relaticle\Enrichment\Models\Enrichment;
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
});

afterEach(function (): void {
    Http::assertNothingSent();
    expect(resolve('enrichment.http')->recorded())->toBeEmpty();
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
    return Enrichment::query()->forRecord($record)->sole();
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
