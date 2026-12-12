<?php

declare(strict_types=1);

use App\Actions\Company\CreateCompany;
use App\Actions\People\CreatePeople;
use App\Enums\CreationSource;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\CustomAttributes\CustomAttributeInput;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Relaticle\Cloud\Admin\Enums\UserPlan;
use Relaticle\Cloud\Admin\Enums\UserSignal;
use Relaticle\Cloud\Admin\Metrics\GoodUsersQuery;
use Relaticle\Cloud\Console\Commands\SyncGoodUsersCommand;
use Tests\Helpers\OverviewData;

mutates(SyncGoodUsersCommand::class, GoodUsersQuery::class, UserSignal::class, UserPlan::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 12:00:00'));
    $this->hqOwner = OverviewData::internalOwner();
    $this->hq = OverviewData::workspaceOf($this->hqOwner);
    config()->set('hq.workspace_id', $this->hq->getKey());
});

function createHqFields(Workspace $hq): void
{
    $fields = [
        ['people', 'signed_up', 'date', []],
        ['people', 'last_active', 'date', []],
        ['people', 'plan', 'select', ['Trial', 'Trial ended', 'Free', 'Paid']],
        ['people', 'signals', 'multi-select', ['10+ records', 'API or MCP', 'Came back', 'Pays']],
        ['people', 'usage', 'text', []],
        ['people', 'outreach', 'select', ['Not contacted', 'Contacted', 'Replied', 'Not interested']],
        ['company', 'relationship', 'select', ['Customer', 'Prospect', 'User']],
    ];

    foreach ($fields as [$entityType, $code, $type, $options]) {
        $field = CustomAttribute::factory()->create([
            'tenant_id' => $hq->getKey(),
            'entity_type' => $entityType,
            'code' => $code,
            'name' => $code,
            'type' => $type,
        ]);

        foreach ($options as $order => $option) {
            $field->options()->create(['tenant_id' => $hq->getKey(), 'name' => $option, 'sort_order' => $order]);
        }
    }
}

function goodUser(string $email, CarbonImmutable $signedUpAt, int $records = 0, ?CarbonImmutable $at = null, CreationSource $source = CreationSource::WEB): User
{
    $user = OverviewData::owner($signedUpAt, ['email' => $email, 'name' => ucfirst(strtok($email, '@'))]);

    for ($record = 0; $record < $records; $record++) {
        OverviewData::ownRecord(OverviewData::workspaceOf($user), $user, $at ?? $signedUpAt, $source);
    }

    return $user;
}

function payingUser(string $email): User
{
    $user = goodUser($email, CarbonImmutable::parse('2026-09-01'));
    OverviewData::workspaceOf($user)->subscriptions()->create([
        'type' => 'default', 'stripe_id' => 'sub_'.Str::random(8), 'stripe_status' => 'active', 'stripe_price' => 'price_x', 'quantity' => 1,
    ]);

    return $user;
}

/**
 * @param  array<string, mixed>  $fields
 */
function hqRecord(Workspace $hq, User $owner, string $entity, string $name, array $fields): People|Company
{
    test()->actingAs($owner);

    return resolve(CurrentWorkspace::class)->within($hq, fn (): People|Company => $entity === 'people'
        ? resolve(CreatePeople::class)->execute($owner, ['name' => $name, 'custom_attributes' => resolve(CustomAttributeInput::class)->normalize($hq->getKey(), 'people', $fields)])
        : resolve(CreateCompany::class)->execute($owner, ['name' => $name, 'custom_attributes' => resolve(CustomAttributeInput::class)->normalize($hq->getKey(), 'company', $fields)]));
}

/**
 * @return Collection<string, array<string, mixed>>
 */
function hqPeople(Workspace $hq): Collection
{
    return resolve(CurrentWorkspace::class)->within($hq, fn (): Collection => People::query()
        ->with(['company.customAttributeValues.customAttribute.options', 'customAttributeValues.customAttribute.options'])
        ->get()
        ->mapWithKeys(function (People $person): array {
            $fields = hqFieldValues($person);

            return [$fields['emails'][0] => [
                'name' => $person->name,
                ...$fields,
                'company' => $person->company?->name,
                'relationship' => $person->company instanceof Company ? hqFieldValues($person->company)['relationship'] ?? null : null,
            ]];
        }));
}

/**
 * @return array<string, mixed>
 */
function hqFieldValues(People|Company $record): array
{
    return $record->customAttributeValues->mapWithKeys(function (mixed $value): array {
        $raw = $value->getValue();
        $options = $value->customAttribute->options->pluck('name', 'id');

        return [$value->customAttribute->code => match (true) {
            $raw instanceof Collection => $raw->map(fn (mixed $item): mixed => $options[$item] ?? $item)->values()->all(),
            $raw instanceof DateTimeInterface => $raw->format('Y-m-d'),
            default => $options[$raw] ?? $raw,
        }];
    })->all();
}

it('copies each good user into HQ with their signals, plan and usage', function (): void {
    createHqFields($this->hq);
    goodUser('builder@acme.com', CarbonImmutable::parse('2026-10-10'), 10, CarbonImmutable::parse('2026-10-12 09:00'));
    goodUser('dev@gmail.com', now(), 1, source: CreationSource::API);
    $returner = goodUser('returner@globex.io', CarbonImmutable::parse('2026-09-01'));
    OverviewData::typedMessage(OverviewData::workspaceOf($returner), $returner, now()->subDay());
    payingUser('owner@payco.io');

    $this->artisan('cloud:sync-good-users', ['--force' => true])->assertSuccessful();

    $people = hqPeople($this->hq);

    expect($people->keys()->sort()->values()->all())->toBe(['builder@acme.com', 'dev@gmail.com', 'owner@payco.io', 'returner@globex.io'])
        ->and($people['builder@acme.com'])->toMatchArray([
            'name' => 'Builder',
            'signed_up' => '2026-10-10',
            'last_active' => '2026-10-12',
            'plan' => 'Free',
            'signals' => ['10+ records'],
            'usage' => '10 records, 1 active day',
            'outreach' => 'Not contacted',
            'company' => 'Acme',
            'relationship' => 'User',
        ])
        ->and($people['dev@gmail.com'])->toMatchArray(['signals' => ['API or MCP'], 'usage' => '1 record, 1 active day, uses API', 'company' => null])
        ->and($people['returner@globex.io'])->toMatchArray(['signals' => ['Came back'], 'last_active' => '2026-10-14'])
        ->and($people['owner@payco.io'])->toMatchArray(['signals' => ['Pays'], 'plan' => 'Paid', 'company' => 'Payco', 'relationship' => 'Customer']);
});

it('leaves out users with no strong signal, synced or sample data only, internal accounts and their teammates, farms, disposable addresses and early signups', function (): void {
    createHqFields($this->hq);
    goodUser('tryer@acme.com', now()->subDays(3), 9);
    goodUser('synced@acme.com', CarbonImmutable::parse('2026-09-01'), 20, now()->subDay(), CreationSource::MAILBOX);
    $sampled = goodUser('sampled@acme.com', CarbonImmutable::parse('2026-09-01'));
    OverviewData::sampleRecord(OverviewData::workspaceOf($sampled), now()->subDay());

    $internal = OverviewData::internalOwner();
    for ($record = 0; $record < 10; $record++) {
        OverviewData::ownRecord(OverviewData::workspaceOf($internal), $internal, now()->subDay());
    }

    config()->set('system-admin.abuse_timezones', ['Asia/Tehran']);
    $farmer = OverviewData::owner(CarbonImmutable::parse('2026-09-01'), ['timezone' => 'Asia/Tehran']);
    OverviewData::workspaceOf($farmer)->forceFill(['pro_trial_used_at' => CarbonImmutable::parse('2026-09-01')])->save();
    OverviewData::typedMessage(OverviewData::workspaceOf($farmer), $farmer, now()->subDays(2));
    OverviewData::typedMessage(OverviewData::workspaceOf($farmer), $farmer, now()->subDay());

    goodUser('early@acme.com', CarbonImmutable::parse('2026-05-01'), 10, now()->subDay());
    goodUser('burner@mailinator.com', CarbonImmutable::parse('2026-09-01'), 10, now()->subDay());
    $this->hq->users()->attach(payingUser('teammate@partner.io'), ['role' => 'member']);

    $this->artisan('cloud:sync-good-users', ['--force' => true])->assertSuccessful();

    expect(hqPeople($this->hq))->toBeEmpty();
});

it('matches an existing HQ person by email and keeps what was written there', function (): void {
    createHqFields($this->hq);
    $globex = hqRecord($this->hq, $this->hqOwner, 'company', 'Globex Corporation', ['domains' => ['globex.io'], 'relationship' => 'Prospect']);
    hqRecord($this->hq, $this->hqOwner, 'people', 'Rita at Globex', ['emails' => ['Rita@Globex.io'], 'outreach' => 'Replied']);
    goodUser('rita@globex.io', CarbonImmutable::parse('2026-10-13'), 10, now());
    goodUser('sam@globex.io', CarbonImmutable::parse('2026-10-13'), 10, now());

    $this->artisan('cloud:sync-good-users', ['--force' => true])->assertSuccessful();

    $people = hqPeople($this->hq);

    expect($people)->toHaveCount(2)
        ->and($people['Rita@Globex.io'])->toMatchArray(['name' => 'Rita at Globex', 'outreach' => 'Replied', 'signals' => ['10+ records'], 'company' => null])
        ->and($people['sam@globex.io'])->toMatchArray(['company' => 'Globex Corporation', 'relationship' => 'Prospect', 'outreach' => 'Not contacted'])
        ->and(resolve(CurrentWorkspace::class)->within($this->hq, fn (): int => Company::query()->count()))->toBe(1)
        ->and($globex->name)->toBe('Globex Corporation');
});

it('replaces an HQ name that is an email address with the account name', function (): void {
    createHqFields($this->hq);
    hqRecord($this->hq, $this->hqOwner, 'people', 'polly@5forests.com', ['emails' => ['polly@5forests.com'], 'outreach' => 'Contacted']);
    hqRecord($this->hq, $this->hqOwner, 'people', 'zee@gmail.com', ['emails' => ['zee@gmail.com']]);
    goodUser('polly@5forests.com', CarbonImmutable::parse('2026-10-13'), 10, now())->forceFill(['name' => ' Polly Hammond '])->save();
    goodUser('zee@gmail.com', CarbonImmutable::parse('2026-10-13'), 10, now())->forceFill(['name' => 'zee@gmail.com'])->save();

    $this->artisan('cloud:sync-good-users')
        ->expectsOutputToContain('updates name to Polly Hammond')
        ->assertSuccessful();

    expect(hqPeople($this->hq)->pluck('name')->sort()->values()->all())->toBe(['polly@5forests.com', 'zee@gmail.com']);

    $this->artisan('cloud:sync-good-users', ['--force' => true])->assertSuccessful();

    $people = hqPeople($this->hq);

    expect($people['polly@5forests.com'])->toMatchArray(['name' => 'Polly Hammond', 'outreach' => 'Contacted'])
        ->and($people['zee@gmail.com']['name'])->toBe('zee@gmail.com');
});

it('writes the most recently active account when two accounts share one HQ person', function (): void {
    createHqFields($this->hq);
    hqRecord($this->hq, $this->hqOwner, 'people', 'Mo Kaddoura', ['emails' => ['mo@gmail.com', 'mo@iih.ai']]);
    goodUser('mo@gmail.com', CarbonImmutable::parse('2026-10-01'), 10, CarbonImmutable::parse('2026-10-14 09:00'));
    goodUser('mo@iih.ai', CarbonImmutable::parse('2026-10-05'), 10);

    $this->artisan('cloud:sync-good-users', ['--force' => true])
        ->expectsOutputToContain('skipped: same person as mo@gmail.com')
        ->assertSuccessful();

    expect(hqPeople($this->hq)['mo@gmail.com'])->toMatchArray(['last_active' => '2026-10-14', 'signals' => ['10+ records', 'Came back']]);

    $this->artisan('cloud:sync-good-users', ['--force' => true])
        ->doesntExpectOutputToContain('updates')
        ->assertSuccessful();
});

it('writes nothing on a second run when nothing changed', function (): void {
    createHqFields($this->hq);
    goodUser('builder@acme.com', CarbonImmutable::parse('2026-10-10'), 10, now());
    payingUser('owner@payco.io');

    $this->artisan('cloud:sync-good-users', ['--force' => true])->assertSuccessful();
    $before = hqPeople($this->hq);

    $this->artisan('cloud:sync-good-users', ['--force' => true])
        ->expectsOutputToContain('unchanged')
        ->doesntExpectOutputToContain('updates')
        ->doesntExpectOutputToContain('new')
        ->assertSuccessful();

    expect(hqPeople($this->hq)->all())->toBe($before->all());
});

it('updates only the synced fields when a user starts paying', function (): void {
    createHqFields($this->hq);
    $builder = goodUser('builder@acme.com', CarbonImmutable::parse('2026-10-10'), 10, now());
    $this->artisan('cloud:sync-good-users', ['--force' => true])->assertSuccessful();

    OverviewData::workspaceOf($builder)->subscriptions()->create([
        'type' => 'default', 'stripe_id' => 'sub_builder', 'stripe_status' => 'active', 'stripe_price' => 'price_x', 'quantity' => 1,
    ]);

    $this->artisan('cloud:sync-good-users', ['--force' => true])
        ->expectsOutputToContain('updates plan, signals')
        ->assertSuccessful();

    expect(hqPeople($this->hq)['builder@acme.com'])->toMatchArray([
        'plan' => 'Paid',
        'signals' => ['10+ records', 'Pays'],
        'outreach' => 'Not contacted',
        'relationship' => 'User',
    ]);
});

it('only reports what it would write without --force', function (): void {
    createHqFields($this->hq);
    goodUser('builder@acme.com', CarbonImmutable::parse('2026-10-10'), 10, now());

    $this->artisan('cloud:sync-good-users')
        ->expectsOutputToContain('new: Acme (acme.com)')
        ->expectsOutputToContain('Nothing was written')
        ->assertSuccessful();

    expect(hqPeople($this->hq))->toBeEmpty()
        ->and(resolve(CurrentWorkspace::class)->within($this->hq, fn (): int => Company::query()->count()))->toBe(0);
});

it('refuses to run until the HQ fields exist', function (): void {
    goodUser('builder@acme.com', CarbonImmutable::parse('2026-10-10'), 10, now());

    $this->artisan('cloud:sync-good-users', ['--force' => true])
        ->expectsOutputToContain('people.signed_up')
        ->assertFailed();

    expect(hqPeople($this->hq))->toBeEmpty();
});
