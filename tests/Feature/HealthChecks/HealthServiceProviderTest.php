<?php

declare(strict_types=1);

use App\Health\ChatTurnFailureRateCheck;
use App\Health\SecretFileAccessCheck;
use App\Health\TorExitListCheck;
use App\Providers\HealthServiceProvider;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Bootstrap\BootProviders;
use Relaticle\Chat\Settings\ChatSettings;
use Spatie\CpuLoadHealthCheck\CpuLoadCheck;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\HorizonCheck;
use Spatie\Health\Checks\Checks\RedisCheck;
use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;
use Spatie\Health\Facades\Health;
use Tests\Helpers\ChatCatalog;

mutates(HealthServiceProvider::class);

it('does not register health checks when disabled', function (): void {
    Health::clearChecks();

    config()->set('app.health_checks_enabled', false);

    $provider = new HealthServiceProvider(app());
    $provider->boot();

    expect(Health::registeredChecks())->toBeEmpty();
});

it('registers health checks when enabled', function (): void {
    Health::clearChecks();

    config()->set('app.health_checks_enabled', true);

    $provider = new HealthServiceProvider(app());
    $provider->boot();

    $checkClasses = collect(Health::registeredChecks())
        ->map(fn ($check) => $check::class);

    expect($checkClasses)
        ->toContain(DatabaseCheck::class)
        ->toContain(RedisCheck::class)
        ->toContain(HorizonCheck::class)
        ->toContain(ChatTurnFailureRateCheck::class)
        ->toContain(TorExitListCheck::class);
});

it('registers the secret file check only when a status path is configured', function (): void {
    config()->set('app.health_checks_enabled', true);

    $registered = function (): bool {
        Health::clearChecks();
        new HealthServiceProvider(app())->boot();

        return collect(Health::registeredChecks())->contains(fn ($check): bool => $check instanceof SecretFileAccessCheck);
    };

    config()->set('health.secret_access_status_path');
    $withoutPath = $registered();

    config()->set('health.secret_access_status_path', '/var/lib/relaticle-audit/status.json');

    expect($withoutPath)->toBeFalse()
        ->and($registered())->toBeTrue();
});

it('skips the disk and cpu checks on laravel cloud', function (): void {
    config()->set('app.health_checks_enabled', true);

    $registered = function (): array {
        Health::clearChecks();
        new HealthServiceProvider(app())->boot();

        return collect(Health::registeredChecks())->map(fn ($check): string => $check::class)->all();
    };

    $onServer = $registered();

    $_SERVER['LARAVEL_CLOUD'] = '1';

    try {
        $onCloud = $registered();
    } finally {
        unset($_SERVER['LARAVEL_CLOUD']);
    }

    expect($onServer)->toContain(UsedDiskSpaceCheck::class, CpuLoadCheck::class)
        ->and($onCloud)->not->toContain(UsedDiskSpaceCheck::class)
        ->and($onCloud)->not->toContain(CpuLoadCheck::class)
        ->and($onCloud)->toContain(HorizonCheck::class);
});

it('watches the providers of the stored model catalog, not the shipped one', function (): void {
    $this->app = require base_path('bootstrap/app.php');
    $this->app->beforeBootstrapping(BootProviders::class, function (): void {
        config(['app.health_checks_enabled' => true, 'ai.providers.gemini.key' => 'test-key', 'ai.providers.openai.key' => 'test-key']);
        ChatSettings::fake([
            'models' => [ChatCatalog::entry(['provider' => 'gemini', 'model' => 'gemini-3.8-flash'])],
            'anthropic_effort' => 'high',
        ]);
    });
    $this->app->make(Kernel::class)->bootstrap();

    $watched = Health::registeredChecks()
        ->map(fn (Check $check): string => $check->getName())
        ->filter(fn (string $name): bool => str_starts_with($name, 'Chat provider: '));

    expect($watched->values()->all())->toBe(['Chat provider: gemini']);
});
