<?php

declare(strict_types=1);

use App\Contracts\Billing as BillingContract;
use App\Contracts\Entitlements;
use App\Enums\WorkspaceRole;
use App\Features\Billing;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Providers\HealthServiceProvider;
use App\Services\NoBilling;
use App\Services\SelfHostedEntitlements;
use App\Support\CurrentWorkspace;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\SupervisorRepository;
use Laravel\Horizon\ProvisioningPlan;
use Laravel\Horizon\SupervisorOptions;
use Laravel\Pennant\Feature;
use Relaticle\Cloud\Billing\Filament\Billing as BillingPage;
use Relaticle\Cloud\Billing\StripeBilling;
use Relaticle\Cloud\CloudServiceProvider;
use Relaticle\Cloud\Entitlements\PlanEntitlements;
use Relaticle\Cloud\Marketing\Http\Controllers\AssistantPagesController;
use Relaticle\Cloud\WorkerCapacityCheck;
use Relaticle\Enrichment\Data\LinkedInSuggestion;
use Relaticle\Enrichment\Data\LookupInputs;
use Relaticle\Enrichment\LinkedInPilot;
use Relaticle\Enrichment\LinkedInReview;
use Spatie\CpuLoadHealthCheck\CpuLoadCheck;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Checks\HorizonCheck;
use Spatie\Health\Checks\Checks\PingCheck;
use Spatie\Health\Checks\Checks\QueueCheck;
use Spatie\Health\Enums\Status;
use Spatie\Health\Facades\Health;
use Spatie\Health\Jobs\HealthQueueJob;

mutates(CloudServiceProvider::class, PlanEntitlements::class, StripeBilling::class, NoBilling::class);

it('keeps all production queues staffed within the worker memory budget', function (): void {
    $plan = ProvisioningPlan::get('worker')->parsed['production'];

    expect($plan->sum('maxProcesses'))->toBeLessThanOrEqual(14);
    expect($plan->pluck('queue')->unique()->values()->all())->toEqualCanonicalizing([
        'default', 'imports', 'emails-priority', 'emails-bulk', 'emails-sync', 'emails-import', 'chat',
    ]);

    foreach ($plan as $options) {
        expect($options->minProcesses)->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual($options->maxProcesses);
    }
});

it('keeps Horizon monitoring until the default connection switches to managed queues', function (): void {
    config(['app.health_checks_enabled' => true, 'queue.default' => 'redis', 'queue.connections.cloud.driver' => 'cloud']);
    Health::clearChecks();
    new HealthServiceProvider(app())->boot();
    new CloudServiceProvider(app())->boot();

    expect(Health::registeredChecks()->map(fn (Check $check): string => $check::class))
        ->toContain(HorizonCheck::class, WorkerCapacityCheck::class);
});

it('checks every managed queue independently without depending on Horizon', function (): void {
    config(['app.health_checks_enabled' => true, 'queue.default' => 'cloud', 'queue.connections.cloud.driver' => 'sync']);
    Health::clearChecks();
    new HealthServiceProvider(app())->boot();
    new CloudServiceProvider(app())->boot();

    $checks = Health::registeredChecks();
    expect($checks->map(fn (Check $check): string => $check::class))->not->toContain(HorizonCheck::class, WorkerCapacityCheck::class);
    $queues = $checks->whereInstanceOf(QueueCheck::class)->keyBy(fn (QueueCheck $check): string => $check->getQueues()[0]);
    expect($queues->keys()->all())->toEqualCanonicalizing([
        'default', 'imports', 'emails-priority', 'emails-bulk', 'emails-sync', 'emails-import', 'chat',
    ]);
    $this->artisan('health:queue-check-heartbeat')->assertSuccessful();
    Cache::forget($queues['emails-import']->getHeartbeatCacheKey('emails-import'));
    foreach ($queues as $name => $check) {
        expect($check->run()->status)->toEqual($name === 'emails-import' ? Status::failed() : Status::ok());
    }
});

it('refuses a release when the worker sample expires, capacity runs low or workers exceed the budget', function (): void {
    $this->mock(MasterSupervisorRepository::class)->shouldReceive('all')->andReturn([
        (object) ['name' => 'worker', 'pid' => '101', 'status' => 'running', 'environment' => 'production'],
    ]);
    $supervisors = ProvisioningPlan::get('worker')->parsed['production']->map(fn (SupervisorOptions $options): object => (object) [
        'name' => $options->name,
        'master' => 'worker',
        'status' => 'running',
        'processes' => ["{$options->connection}:{$options->queue}" => $options->maxProcesses],
        'options' => $options->toArray(),
    ]);
    $processes = ['101 98 150000 php8.5 artisan horizon'];
    foreach ($supervisors->values() as $index => $supervisor) {
        $supervisor->pid = 200 + $index;
        $processes[] = "{$supervisor->pid} 101 120000 php artisan horizon:supervisor";
        for ($i = 0; $i < array_sum($supervisor->processes); $i++) {
            $pid = 300 + count($processes);
            $processes[] = "{$pid} {$supervisor->pid} 110000 php artisan horizon:work redis";
        }
    }
    $snapshot = implode("\n", $processes);
    $this->mock(SupervisorRepository::class)->shouldReceive('all')->andReturn($supervisors->values()->all());
    Process::fake(['*ps*' => Process::result($snapshot)]);
    config(['app.health_checks_enabled' => true]);
    Health::clearChecks()->checks([CpuLoadCheck::new()]);

    $this->artisan('deploy:check')->assertFailed();
    Queue::fake();
    Cache::put('health:memory:worker', ['available' => 1023, 'pressure' => 0]);
    $this->artisan('deploy:check')->assertFailed();
    Cache::put('health:memory:worker', ['available' => 2048, 'pressure' => 12]);
    $this->artisan('deploy:check')->assertFailed();
    Cache::put('health:memory:worker', ['available' => 2048, 'pressure' => 0, 'release' => 'new'], 20);
    config(['app.health_checks_enabled' => false]);
    $this->artisan('deploy:check')->assertFailed();
    config(['app.health_checks_enabled' => true]);
    $this->artisan('deploy:check')->assertSuccessful();
    $this->artisan('deploy:check --paused')->assertFailed();

    $this->artisan('queue:pause redis-chat:chat')->assertSuccessful();
    $this->artisan('deploy:check')->assertFailed();
    $this->artisan('queue:resume redis-chat:chat')->assertSuccessful();
    $this->artisan('queue:pause --all')->assertSuccessful();
    $this->artisan('deploy:check')->assertFailed();
    $this->artisan('queue:resume --all')->assertSuccessful();
    $this->artisan('deploy:check')->assertSuccessful();

    $this->artisan('schedule:pause')->assertSuccessful();
    $this->artisan('deploy:check --release=old')->assertFailed();
    $this->artisan('deploy:check --release=new')->assertSuccessful();
    $this->artisan('deploy:check --draining')->assertSuccessful();
    Queue::laterOn('chat', 60, new HealthQueueJob(QueueCheck::new()));
    $this->artisan('deploy:check --draining')->assertExitCode(75);
    $this->artisan('schedule:resume')->assertSuccessful();

    Http::fake();
    Health::clearChecks()->checks([CpuLoadCheck::new()->failWhenLoadIsHigherInTheLast5Minutes(-1)]);
    $this->artisan('deploy:check')->assertFailed();
    Health::clearChecks()->checks([CpuLoadCheck::new()]);
    (new CloudServiceProvider(app()))->boot();
    $since = now()->getTimestamp();
    Cache::put(QueueCheck::new()->getHeartbeatCacheKey('default'), $since);
    Cache::put(QueueCheck::new()->getHeartbeatCacheKey('imports'), $since);
    $this->artisan("deploy:check --since={$since}")->assertFailed();
    $check = QueueCheck::new()->onQueue(['default', 'imports'])->cacheKey('release');
    Health::checks([$check]);
    Cache::put($check->getHeartbeatCacheKey('default'), $since);
    Cache::put($check->getHeartbeatCacheKey('imports'), $since - 1);
    $this->artisan("deploy:check --since={$since}")->assertExitCode(75);
    Cache::put($check->getHeartbeatCacheKey('imports'), $since);
    $this->artisan("deploy:check --since={$since}")->assertSuccessful();
    Http::assertSentCount(2);

    Process::fake(['*ps*' => Process::result(str_replace('101 98 ', '101 1 ', $snapshot))]);
    $this->artisan('deploy:check')->assertFailed();
    Process::fake(['*ps*' => Process::result(str_replace('101 98 ', '102 98 ', $snapshot))]);
    $this->artisan('deploy:check')->assertFailed();
    Process::fake(['*ps*' => Process::result(implode("\n", array_slice($processes, 0, -1)))]);
    $this->artisan('deploy:check')->assertFailed();
    Process::fake(['*ps*' => Process::result($snapshot)]);
    $this->artisan('deploy:check')->assertSuccessful();

    $supervisors->first()->processes = ['redis:default' => 2];
    $this->artisan('deploy:check')->assertFailed();
    $supervisors->first()->processes = ['redis:default' => 1];
    $this->travel(21)->seconds();
    $this->artisan('deploy:check')->assertFailed();
});

it('blocks the final copy while a Horizon process survives an empty Redis registry', function (): void {
    config(['app.health_checks_enabled' => true]);
    Health::clearChecks()->checks([CpuLoadCheck::new()]);
    $this->mock(MaintenanceMode::class)->shouldReceive('active')->andReturnTrue();
    $this->mock(MasterSupervisorRepository::class)->shouldReceive('all')->andReturn([]);

    $this->artisan('deploy:check --stopped')->assertFailed();
    $this->artisan('schedule:pause')->assertSuccessful();
    Queue::fake();
    $other = '107 98 150000 php artisan reverb:start';
    Process::fake(['*ps*' => Process::result($other)]);
    $this->artisan('deploy:check --stopped')->assertSuccessful();

    foreach (['horizon:work', 'horizon:supervisor', 'horizon'] as $role) {
        Process::fake(['*ps*' => Process::result("{$other}\n201 1 110000 /usr/bin/php8.5 /home/forge/site/artisan {$role} redis")]);
        $this->artisan('deploy:check --stopped')->assertFailed();
    }

    Process::fake(['*ps*' => Process::result('PID PPID RSS COMMAND')]);
    $this->artisan('deploy:check --stopped')->assertFailed();
});

it('detects a page outage even when the uptime probe responds', function (): void {
    config(['app.url' => 'https://example.test', 'app.app_panel_domain' => 'app.example.test']);
    Http::fake([
        'https://example.test/' => Http::response(status: 503),
        'https://app.example.test/login' => Http::response(status: 503),
        '*' => Http::response(),
    ]);
    Health::clearChecks();
    config()->set('app.health_checks_enabled', true);
    (new CloudServiceProvider(app()))->boot();

    $checks = Health::registeredChecks()->filter(fn (Check $check): bool => $check instanceof PingCheck);
    expect($checks)->toHaveCount(2);
    foreach ($checks as $check) {
        expect($check->run()->status)->toEqual(Status::failed());
    }
});

it('binds plan entitlements when billing is on', function (): void {
    Feature::define(Billing::class, true);

    expect(resolve(Entitlements::class))->toBeInstanceOf(PlanEntitlements::class);
});

it('binds self-hosted entitlements when billing is off', function (): void {
    Feature::define(Billing::class, false);

    expect(resolve(Entitlements::class))->toBeInstanceOf(SelfHostedEntitlements::class);
});

it('binds stripe billing when billing is on', function (): void {
    Feature::define(Billing::class, true);

    expect(resolve(BillingContract::class))->toBeInstanceOf(StripeBilling::class);
});

it('binds no billing when billing is off', function (): void {
    Feature::define(Billing::class, false);

    expect(resolve(BillingContract::class))->toBeInstanceOf(NoBilling::class);
});

it('stays out of the provider list while the cloud switch is off', function (): void {
    config()->set('relaticle.cloud', false);

    expect(require base_path('bootstrap/providers.php'))->not->toContain(CloudServiceProvider::class);
});

it('stays out of the provider list when a cached config predates the cloud switch', function (): void {
    $relaticle = config('relaticle');
    unset($relaticle['cloud']);
    config()->set('relaticle', $relaticle);

    expect(config()->has('relaticle.cloud'))->toBeFalse()
        ->and(require base_path('bootstrap/providers.php'))->not->toContain(CloudServiceProvider::class);
});

it('reads the cloud switch as a boolean however the operator spells it', function (string $value, bool $expected): void {
    $_SERVER['RELATICLE_CLOUD'] = $value;

    try {
        expect((require base_path('config/relaticle.php'))['cloud'])->toBe($expected);
    } finally {
        unset($_SERVER['RELATICLE_CLOUD']);
    }
})->with([
    'true' => ['true', true],
    '1' => ['1', true],
    'yes' => ['yes', true],
    'on' => ['on', true],
    'false' => ['false', false],
    '0' => ['0', false],
    'off' => ['off', false],
    'no' => ['no', false],
    'empty' => ['', false],
]);

it('joins the provider list while the cloud switch is on', function (): void {
    config()->set('relaticle.cloud', true);

    expect(require base_path('bootstrap/providers.php'))->toContain(CloudServiceProvider::class);
});

it('resolves the pre-move billing page component name to the cloud page', function (): void {
    expect(app('livewire.factory')->resolveComponentClass('App\\Filament\\Pages\\Billing'))->toBe(BillingPage::class)
        ->and(app('livewire.factory')->resolveComponentName(BillingPage::class))->toBe(BillingPage::class);
});

it('keeps the pre-move managed plan invoice mail name loadable for queued jobs', function (): void {
    expect(class_exists('Relaticle\\SystemAdmin\\Mail\\ManagedPlanInvoiceMail'))->toBeTrue();
});

it('points the legal links at its own privacy, terms and contact pages', function (): void {
    expect(config('relaticle.legal.privacy_url'))->toBe(route('policy.show'))
        ->and(config('relaticle.legal.terms_url'))->toBe(route('terms.show'))
        ->and(config('relaticle.legal.contact_url'))->toBe(route('contact'));
});

it('renders the sign-in footer with its legal links', function (): void {
    $this->get(url()->getAppUrl('login'))
        ->assertOk()
        ->assertSee('href="'.route('terms.show').'"', escape: false)
        ->assertSee('href="'.route('policy.show').'"', escape: false)
        ->assertSee('href="'.route('contact').'"', escape: false);
});

it('keeps a legal link the operator configured', function (): void {
    config()->set('relaticle.legal.privacy_url', 'https://legal.example.test/privacy');
    config()->set('relaticle.legal.terms_url', null);

    (new CloudServiceProvider(app()))->boot();

    expect(config('relaticle.legal.privacy_url'))->toBe('https://legal.example.test/privacy')
        ->and(config('relaticle.legal.terms_url'))->toBe(route('terms.show'));
});

it('links the documentation to its own public root', function (): void {
    expect(config('documentation.public_url'))->toBe(url()->getPublicUrl());
});

it('gives the assistant the hosted chatgpt plugin link', function (): void {
    expect(config('chat.chatgpt_plugin_url'))->toBe(AssistantPagesController::CHATGPT_PLUGIN_URL);
});

it('never lets an inactivity deletion proceed when billing is off', function (): void {
    Feature::define(Billing::class, false);

    expect(resolve(BillingContract::class)->inactivityDeletionStands(Workspace::factory()->make()))->toBeFalse();
});

it('gives only the HQ workspace an enrichment allowance when billing is on', function (): void {
    Feature::define(Billing::class, true);
    $hq = Workspace::factory()->create();
    $other = Workspace::factory()->create();
    config(['hq.workspace_id' => $hq->getKey(), 'enrichment.treg.token' => 'offline-only']);

    expect(resolve(Entitlements::class)->enrichmentAllowance($hq))->toBe(500)
        ->and(resolve(Entitlements::class)->enrichmentAllowance($other))->toBe(0);
});

it('gives no hosted workspace an enrichment allowance while the HQ workspace is unset', function (): void {
    Feature::define(Billing::class, true);
    config(['hq.workspace_id' => null]);

    expect(resolve(Entitlements::class)->enrichmentAllowance(Workspace::factory()->create()))->toBe(0);
});

it('gives a self-hosted workspace the configured allowance only once a provider token is set', function (): void {
    Feature::define(Billing::class, false);
    $workspace = Workspace::factory()->create();
    config(['enrichment.allowance' => 120, 'enrichment.treg.token' => null]);

    expect(resolve(Entitlements::class)->enrichmentAllowance($workspace))->toBe(0);

    config(['enrichment.treg.token' => 'offline-only']);

    expect(resolve(Entitlements::class)->enrichmentAllowance($workspace))->toBe(120);
});

it('offers enrichment for the HQ workspace alone, whichever workspace is open', function (): void {
    Feature::define(Billing::class, true);
    $user = User::factory()->withWorkspace()->create();
    $hq = $user->currentWorkspace;
    $other = Workspace::factory()->create();
    $other->users()->attach($user, ['role' => WorkspaceRole::Member->value]);
    config([
        'hq.workspace_id' => $hq->getKey(),
        'enrichment.live' => true,
        'enrichment.treg.token' => 'offline-only',
        'enrichment.treg.org' => 42,
        'enrichment.treg.daily_micro' => 100000,
    ]);

    foreach ([$hq, $other] as $open) {
        resolve(CurrentWorkspace::class)->set($open);

        expect($user->can('offer-enrichment', $hq->getKey()))->toBeTrue()
            ->and($user->can('offer-enrichment', $other->getKey()))->toBeFalse()
            ->and(LinkedInPilot::allowance($hq->getKey()))->toBe(500)
            ->and(LinkedInPilot::allowance($other->getKey()))->toBe(0);
    }
});

it('reads a review stored under its pre-move class names', function (): void {
    config(['cache.stores.redis' => ['driver' => 'database', 'connection' => null, 'table' => 'cache', 'lock_connection' => null]]);
    $user = User::factory()->withWorkspace()->create();
    resolve(CurrentWorkspace::class)->set($user->currentWorkspace);
    $person = People::factory()->recycle([$user, $user->currentWorkspace])->create();
    $review = LinkedInReview::start($user, $person, new LookupInputs($person->id, 'nora@example.test', 'Nora Reyes', null, 'linkedin'))
        ->transition($user, 'ready', [new LinkedInSuggestion('https://www.linkedin.com/in/nora', 'Nora Reyes', 'Founder', null, [])]);

    $row = fn (): Builder => DB::table('cache')->where('key', 'like', '%:request:'.$review->id);
    $header = fn (string $class): string => 'O:'.strlen($class).':"'.$class.'"';
    $row()->update(['value' => strtr((string) $row()->value('value'), [
        $header(LinkedInReview::class) => $header('Relaticle\Cloud\Enrichment\LinkedInReview'),
        $header(LinkedInSuggestion::class) => $header('Relaticle\Cloud\Enrichment\Data\LinkedInSuggestion'),
    ])]);

    expect($row()->value('value'))->toContain($header('Relaticle\Cloud\Enrichment\LinkedInReview'), $header('Relaticle\Cloud\Enrichment\Data\LinkedInSuggestion'))
        ->and(LinkedInReview::find($user, $review->id)?->suggestions[0]->url)->toBe('https://www.linkedin.com/in/nora');
});
