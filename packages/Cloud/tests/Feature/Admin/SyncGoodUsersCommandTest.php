<?php

declare(strict_types=1);

use App\Actions\Company\CreateCompany;
use App\Actions\People\CreatePeople;
use App\Enums\CreationSource;
use App\Enums\Plan;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\CustomAttributes\CustomAttributeInput;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Relaticle\Cloud\Admin\Enums\UserPlan;
use Relaticle\Cloud\Admin\Metrics\GoodUserFacts;
use Relaticle\Cloud\Admin\Metrics\GoodUsersQuery;
use Relaticle\Cloud\Console\Commands\SyncGoodUsersCommand;
use Tests\Helpers\OverviewData;

mutates(SyncGoodUsersCommand::class, GoodUsersQuery::class, GoodUserFacts::class, UserPlan::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 12:00:00'));
    $this->hqOwner = OverviewData::internalOwner();
    $this->hq = OverviewData::workspaceOf($this->hqOwner);
    config()->set('hq.workspace_id', $this->hq->getKey());
});

function createHqFields(Workspace $hq, ?string $omit = null): void
{
    $fields = [
        ['people', 'signed_up', 'date', []],
        ['people', 'last_active', 'date', []],
        ['people', 'days_used', 'number', []],
        ['people', 'plan', 'select', ['Trial', 'Trial ended', 'Free', 'Paid', 'Past due', 'No subscription', 'Legacy Cloud Free', 'Granted', 'Subscription ended', 'Active unpaid']],
        ['people', 'uses_via', 'multi-select', ['App', 'Rela', 'Import', 'API', 'MCP']],
        ['people', 'built', 'multi-select', ['Companies', 'People', 'Opportunities', 'Tasks', 'Notes']],
        ['people', 'teammates', 'number', []],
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
            'settings' => ['read_only' => in_array($code, GoodUserFacts::CODES, true)],
        ]);

        foreach ($options as $order => $option) {
            if ($option === $omit) {
                continue;
            }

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
    return payingUserWorkspace(goodUser($email, CarbonImmutable::parse('2026-09-01')));
}

function payingUserWorkspace(User $user): User
{
    $subscription = OverviewData::workspaceOf($user)->subscriptions()->create([
        'type' => 'default', 'stripe_id' => 'sub_'.Str::random(8), 'stripe_status' => 'active', 'stripe_price' => 'price_x', 'quantity' => 1,
    ]);
    DB::table('paid_subscriptions')->insert(['stripe_id' => $subscription->stripe_id, 'invoice_id' => 'in_'.Str::random(8), 'paid_at' => now()]);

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

it('copies each good user into HQ with their plan and lifetime use', function (): void {
    createHqFields($this->hq);
    $builder = goodUser('builder@acme.com', CarbonImmutable::parse('2026-10-10'), 10, CarbonImmutable::parse('2026-10-12 09:00'));
    OverviewData::workspaceOf($builder)->users()->attach(User::factory()->create(), ['role' => 'member']);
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
            'days_used' => 1,
            'plan' => 'No subscription',
            'uses_via' => ['App'],
            'built' => ['Companies'],
            'teammates' => 1,
            'outreach' => 'Not contacted',
            'company' => 'Acme',
            'relationship' => 'User',
        ])
        ->and($people['dev@gmail.com'])->toMatchArray(['uses_via' => ['API'], 'days_used' => 1, 'teammates' => 0, 'company' => null])
        ->and($people['returner@globex.io'])->toMatchArray(['uses_via' => ['Rela'], 'built' => [], 'last_active' => '2026-10-14'])
        ->and($people['owner@payco.io'])->toMatchArray(['plan' => 'Paid', 'company' => 'Payco', 'relationship' => 'Customer']);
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
        ->and($people['Rita@Globex.io'])->toMatchArray(['name' => 'Rita at Globex', 'outreach' => 'Replied', 'days_used' => 1, 'company' => null])
        ->and($people['sam@globex.io'])->toMatchArray(['company' => 'Globex Corporation', 'relationship' => 'Prospect', 'outreach' => 'Not contacted'])
        ->and(resolve(CurrentWorkspace::class)->within($this->hq, fn (): int => Company::query()->count()))->toBe(1)
        ->and($globex->name)->toBe('Globex Corporation');
});

it('replaces an HQ name that is an email address with the account name', function (): void {
    createHqFields($this->hq);
    hqRecord($this->hq, $this->hqOwner, 'people', 'paula@birchwood.io', ['emails' => ['paula@birchwood.io'], 'outreach' => 'Contacted']);
    hqRecord($this->hq, $this->hqOwner, 'people', 'zee@gmail.com', ['emails' => ['zee@gmail.com']]);
    goodUser('paula@birchwood.io', CarbonImmutable::parse('2026-10-13'), 10, now())->forceFill(['name' => ' Paula Grant '])->save();
    goodUser('zee@gmail.com', CarbonImmutable::parse('2026-10-13'), 10, now())->forceFill(['name' => 'zee@gmail.com'])->save();

    $this->artisan('cloud:sync-good-users')
        ->expectsOutputToContain('updates name to Paula Grant')
        ->assertSuccessful();

    expect(hqPeople($this->hq)->pluck('name')->sort()->values()->all())->toBe(['paula@birchwood.io', 'zee@gmail.com']);

    $this->artisan('cloud:sync-good-users', ['--force' => true])->assertSuccessful();

    $people = hqPeople($this->hq);

    expect($people['paula@birchwood.io'])->toMatchArray(['name' => 'Paula Grant', 'outreach' => 'Contacted'])
        ->and($people['zee@gmail.com']['name'])->toBe('zee@gmail.com');
});

it('combines the accounts that share one HQ person', function (): void {
    createHqFields($this->hq);
    hqRecord($this->hq, $this->hqOwner, 'people', 'Sam Rivera', ['emails' => ['sam.rivera@gmail.com', 'sam@northwind.io']]);
    goodUser('sam.rivera@gmail.com', CarbonImmutable::parse('2026-10-01'), 10, CarbonImmutable::parse('2026-10-14 09:00'));
    $work = goodUser('sam@northwind.io', CarbonImmutable::parse('2026-10-05'), 10, source: CreationSource::API);
    OverviewData::ownRecord(OverviewData::workspaceOf($work), $work, CarbonImmutable::parse('2026-10-14 17:00'), CreationSource::API);
    payingUserWorkspace($work);

    $this->artisan('cloud:sync-good-users', ['--force' => true])
        ->expectsOutputToContain('sam.rivera@gmail.com, sam@northwind.io')
        ->assertSuccessful();

    expect(hqPeople($this->hq))->toHaveCount(1)
        ->and(hqPeople($this->hq)['sam.rivera@gmail.com'])->toMatchArray([
            'signed_up' => '2026-10-01',
            'last_active' => '2026-10-14',
            'days_used' => 2,
            'plan' => 'Paid',
            'uses_via' => ['App', 'API'],
        ]);

    $this->artisan('cloud:sync-good-users', ['--force' => true])
        ->doesntExpectOutputToContain('updates')
        ->assertSuccessful();
});

it('counts every day of use since signup and dates the last use from sign-ins and API tokens', function (): void {
    createHqFields($this->hq);
    $customer = goodUser('ops@vendor.io', CarbonImmutable::parse('2026-07-01'), 10, CarbonImmutable::parse('2026-07-10'));
    $workspace = OverviewData::workspaceOf($customer);
    OverviewData::ownRecord($workspace, $customer, CarbonImmutable::parse('2026-08-20'));
    $record = OverviewData::ownRecord($workspace, $customer, CarbonImmutable::parse('2026-09-20'));
    DB::table('activity_log')->insert(['log_name' => 'default', 'description' => 'updated', 'event' => 'updated', 'subject_type' => $record->getMorphClass(), 'subject_id' => $record->getKey(), 'causer_type' => $customer->getMorphClass(), 'causer_id' => $customer->getKey(), 'workspace_id' => $workspace->getKey(), 'created_at' => '2026-09-05 10:00', 'updated_at' => '2026-09-05 10:00']);
    $customer->forceFill(['last_login_at' => CarbonImmutable::parse('2026-10-01 08:00')])->save();
    $customer->createToken('agent')->accessToken->forceFill(['last_used_at' => now()])->save();
    OverviewData::mcpConnector($workspace, $customer, 'Claude');

    $this->artisan('cloud:sync-good-users', ['--force' => true])->assertSuccessful();

    expect(hqPeople($this->hq)['ops@vendor.io'])->toMatchArray(['days_used' => 5, 'last_active' => '2026-10-15', 'uses_via' => ['App', 'API', 'MCP']]);
});

it('qualifies owners and members by verified active payments only', function (): void {
    createHqFields($this->hq);
    $workspace = OverviewData::workspaceOf(payingUser('owner@payco.io'));
    $workspace->users()->attach(goodUser('member@payco.io', now()), ['role' => 'member']);
    foreach (['past_due', 'trialing', 'canceled'] as $status) {
        $other = OverviewData::workspaceOf(payingUser("{$status}@other.io"));
        $other->subscriptions()->update(['stripe_status' => $status]);
    }
    OverviewData::workspaceOf(payingUser('pending@other.io'))->subscriptions()->update(['type' => 'managed_pending']);
    OverviewData::workspaceOf(payingUser('addon@other.io'))->subscriptions()->update(['type' => 'addon']);
    OverviewData::workspaceOf(goodUser('unpaid@other.io', now()))->subscriptions()->create([
        'type' => 'default', 'stripe_id' => 'sub_unpaid', 'stripe_status' => 'active',
    ]);

    $this->artisan('cloud:sync-good-users', ['--force' => true])->assertSuccessful();

    expect(hqPeople($this->hq)->pluck('plan')->all())->toBe(['Paid', 'Paid'])
        ->and(hqPeople($this->hq)->keys()->sort()->values()->all())->toBe(['member@payco.io', 'owner@payco.io']);
});

it('reports access separately from payment for users who qualify by activity', function (): void {
    createHqFields($this->hq);
    foreach ([
        'grant' => ['plan' => Plan::Pro],
        'enterprise' => ['plan' => Plan::Enterprise],
        'legacy' => ['hosted_free_grandfathered_at' => now()],
        'legacypro' => ['hosted_free_grandfathered_at' => now(), 'plan' => Plan::Pro],
        'expired' => ['pro_trial_used_at' => now()->subMonth()],
        'trial' => ['trial_ends_at' => now()->addDay()],
    ] as $name => $attributes) {
        OverviewData::workspaceOf(goodUser("{$name}@gmail.com", now(), 1, source: CreationSource::API))->forceFill($attributes)->save();
    }
    foreach (['active', 'trialing', 'canceled'] as $status) {
        OverviewData::workspaceOf(goodUser("{$status}@{$status}.io", now(), 1, source: CreationSource::API))->subscriptions()->create([
            'type' => 'default', 'stripe_id' => "sub_{$status}", 'stripe_status' => $status, 'ends_at' => $status === 'canceled' ? now()->subDay() : null,
        ]);
    }
    config()->set('services.stripe.products.enterprise', 'prod_enterprise_sync');
    $managed = OverviewData::workspaceOf(goodUser('managed@gmail.com', now(), 1, source: CreationSource::API));
    $managed->forceFill(['plan' => Plan::Enterprise])->save();
    $managed->subscriptions()->create(['type' => 'managed', 'stripe_id' => 'sub_managed', 'stripe_status' => 'active'])
        ->items()->create(['stripe_id' => 'si_managed', 'stripe_product' => 'prod_enterprise_sync', 'stripe_price' => 'price_managed', 'quantity' => 1]);

    $this->artisan('cloud:sync-good-users', ['--force' => true])->assertSuccessful();

    $people = hqPeople($this->hq);
    expect($people->map(fn (array $person): string => $person['plan'])->all())->toMatchArray([
        'grant@gmail.com' => 'Granted', 'enterprise@gmail.com' => 'Granted', 'legacy@gmail.com' => 'Legacy Cloud Free',
        'legacypro@gmail.com' => 'Granted', 'managed@gmail.com' => 'Active unpaid',
        'expired@gmail.com' => 'Trial ended', 'trial@gmail.com' => 'Trial', 'trialing@trialing.io' => 'Trial',
        'active@active.io' => 'Active unpaid', 'canceled@canceled.io' => 'Subscription ended',
    ])->and($people['active@active.io']['relationship'])->toBe('User');
});

it('shows a failing payment as past due, not paid', function (): void {
    createHqFields($this->hq);
    $customer = goodUser('owner@late.io', CarbonImmutable::parse('2026-09-01'), 10);
    OverviewData::workspaceOf($customer)->subscriptions()->create([
        'type' => 'default', 'stripe_id' => 'sub_late', 'stripe_status' => 'past_due', 'stripe_price' => 'price_x', 'quantity' => 1,
    ]);

    $this->artisan('cloud:sync-good-users', ['--force' => true])->assertSuccessful();

    expect(hqPeople($this->hq)['owner@late.io'])->toMatchArray(['plan' => 'Past due', 'relationship' => 'User']);
});

it('shows a user who pays through another workspace as paid while their current workspace is past due', function (): void {
    createHqFields($this->hq);
    $payer = payingUser('owner@payco.io');
    $late = OverviewData::workspaceOf(goodUser('owner@late.io', now()));
    $late->subscriptions()->create([
        'type' => 'default', 'stripe_id' => 'sub_late', 'stripe_status' => 'past_due', 'stripe_price' => 'price_x', 'quantity' => 1,
    ]);
    $late->users()->attach($payer, ['role' => 'member']);
    $payer->forceFill(['current_workspace_id' => $late->getKey()])->save();

    $this->artisan('cloud:sync-good-users', ['--force' => true])->assertSuccessful();

    expect(hqPeople($this->hq)['owner@payco.io']['plan'])->toBe('Paid');
});

it('keeps the customer relationship when a verified subscription lapses', function (): void {
    createHqFields($this->hq);
    $owner = payingUserWorkspace(goodUser('owner@payco.io', now(), 1, source: CreationSource::API));
    $this->artisan('cloud:sync-good-users', ['--force' => true])->assertSuccessful();
    OverviewData::workspaceOf($owner)->subscriptions()->update(['stripe_status' => 'canceled', 'ends_at' => now()->subDay()]);

    $this->artisan('cloud:sync-good-users')->expectsOutputToContain('Paid -> Subscription ended')->assertSuccessful();
    $this->artisan('cloud:sync-good-users', ['--force' => true])->assertSuccessful();

    expect(hqPeople($this->hq)['owner@payco.io'])->toMatchArray(['plan' => 'Subscription ended', 'relationship' => 'Customer']);
});

it('refreshes a payer without activity after payment fails without admitting unrelated users', function (): void {
    createHqFields($this->hq);
    $owner = payingUser('owner@payco.io');
    goodUser('other@payco.io', now());
    hqRecord($this->hq, $this->hqOwner, 'people', 'Other', ['emails' => ['other@payco.io']]);
    $this->artisan('cloud:sync-good-users', ['--force' => true])->assertSuccessful();
    OverviewData::workspaceOf($owner)->subscriptions()->update(['stripe_status' => 'past_due']);

    $this->artisan('cloud:sync-good-users')->expectsOutputToContain('Paid -> Past due')->assertSuccessful();
    expect(hqPeople($this->hq)['owner@payco.io']['plan'])->toBe('Paid');

    $this->artisan('cloud:sync-good-users', ['--force' => true])->assertSuccessful();
    $people = hqPeople($this->hq);
    expect($people['owner@payco.io'])->toMatchArray(['plan' => 'Past due', 'relationship' => 'Customer'])
        ->and($people['other@payco.io'])->not->toHaveKey('plan');
});

it('does not preview a plan change for the same option with different casing', function (): void {
    createHqFields($this->hq);
    $field = CustomAttribute::withoutGlobalScopes()->where('tenant_id', $this->hq->getKey())->where('code', 'plan')->sole();
    $field->options()->where('name', 'Paid')->update(['name' => 'paid']);
    payingUser('owner@payco.io');
    $this->artisan('cloud:sync-good-users', ['--force' => true])->assertSuccessful();

    $this->artisan('cloud:sync-good-users')->expectsOutputToContain('unchanged')->doesntExpectOutputToContain('paid -> Paid')->assertSuccessful();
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

    payingUserWorkspace($builder);

    $this->artisan('cloud:sync-good-users')->expectsOutputToContain('No subscription -> Paid')->assertSuccessful();
    expect(hqPeople($this->hq)['builder@acme.com']['plan'])->toBe('No subscription');

    $this->artisan('cloud:sync-good-users', ['--force' => true])
        ->expectsOutputToContain('updates plan')
        ->assertSuccessful();

    expect(hqPeople($this->hq)['builder@acme.com'])->toMatchArray([
        'plan' => 'Paid',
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

it('lists missing options and refuses writes before creating any records', function (): void {
    createHqFields($this->hq, 'No subscription');
    payingUser('owner@payco.io');
    goodUser('builder@acme.com', now(), 1, source: CreationSource::API);

    $this->artisan('cloud:sync-good-users')->expectsOutputToContain('builder@acme.com')->expectsOutputToContain('people.plan: No subscription')->assertFailed();
    $this->artisan('cloud:sync-good-users', ['--force' => true])
        ->expectsOutputToContain('people.plan: No subscription')
        ->doesntExpectOutputToContain('builder@acme.com')
        ->assertFailed();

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
