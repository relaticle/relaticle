<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Relaticle\SystemAdmin\Console\Commands\CheckForUpdatesCommand;
use Relaticle\SystemAdmin\Filament\Pages\Dashboard;
use Relaticle\SystemAdmin\Filament\Widgets\UpdateNotice;
use Relaticle\SystemAdmin\Models\SystemAdministrator;
use Relaticle\SystemAdmin\Settings\InstanceSettings;

mutates(CheckForUpdatesCommand::class, UpdateNotice::class, InstanceSettings::class);

beforeEach(function (): void {
    config([
        'app.version' => '3.14.1',
        'relaticle.cloud' => false,
        'relaticle.update_check.enabled' => true,
        'relaticle.update_check.url' => 'https://relaticle.test/self-hosted/update-check',
    ]);
    Http::preventStrayRequests();
    $this->actingAs(SystemAdministrator::factory()->create(), 'sysadmin');
    Filament::setCurrentPanel('sysadmin');
});

function replyWith(?string $latest, ?string $minimumSafe): void
{
    Http::fake(['relaticle.test/*' => Http::response(['latest_version' => $latest, 'minimum_safe_version' => $minimumSafe])]);
}

function visibleDashboardWidgets(): array
{
    return livewire(Dashboard::class)->instance()->getVisibleWidgets();
}

it('sends the instance id and version, and shows the newer release on the instance dashboard', function (): void {
    replyWith('3.15.0', '3.14.0');

    $this->artisan('instance:check-for-updates')->assertSuccessful();

    $settings = resolve(InstanceSettings::class);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->data() === ['instance_id' => $settings->id, 'version' => '3.14.1']);
    expect($settings->id)->toBeUuid()
        ->and(visibleDashboardWidgets())->toContain(UpdateNotice::class);

    livewire(UpdateNotice::class)
        ->assertSee('Relaticle 3.15.0 is out')
        ->assertSee('This server runs 3.14.1.')
        ->assertDontSee('security issue')
        ->assertSee('/developers/guides/self-hosting#upgrading', escape: false);
});

it('turns the notice into a security warning below the minimum safe version', function (?string $latest, string $named): void {
    replyWith($latest, '3.14.2');

    $this->artisan('instance:check-for-updates')->assertSuccessful();

    livewire(UpdateNotice::class)
        ->assertSee("Relaticle {$named} fixes a security issue")
        ->assertSee('This server runs 3.14.1. Upgrade soon to get the fix.');
})->with([
    'newest release known' => ['3.15.0', '3.15.0'],
    'newest release unknown' => [null, '3.14.2'],
]);

it('shows nothing when the install is current or runs a build that is not a release', function (string $version): void {
    replyWith('3.15.0', '3.14.2');
    $this->artisan('instance:check-for-updates')->assertSuccessful();

    config(['app.version' => $version]);

    expect(visibleDashboardWidgets())->not->toContain(UpdateNotice::class);
})->with(['3.15.0', 'main']);

it('sends nothing when the check is off, on the hosted app, or without a version', function (): void {
    replyWith('3.15.0', null);

    foreach ([
        ['relaticle.update_check.enabled' => false],
        ['relaticle.cloud' => true],
        ['app.version' => ''],
    ] as $override) {
        config(['relaticle.update_check.enabled' => true, 'relaticle.cloud' => false, 'app.version' => '3.14.1', ...$override]);

        $this->artisan('instance:check-for-updates')->assertSuccessful();
    }

    Http::assertNothingSent();
    expect(resolve(InstanceSettings::class)->latest_version)->toBeNull();
});

it('keeps the last reply when relaticle.com fails or answers with junk', function (): void {
    Http::fake(['relaticle.test/*' => Http::sequence()
        ->push(['latest_version' => '3.15.0', 'minimum_safe_version' => '3.14.2'])
        ->pushStatus(500)
        ->pushFailedConnection()
        ->push(['latest_version' => '<script>', 'minimum_safe_version' => '3.14.2'])
        ->push('<html>Sign in to the proxy</html>', 200, ['Content-Type' => 'text/html'])]);

    foreach (range(1, 5) as $attempt) {
        $this->artisan('instance:check-for-updates')->assertSuccessful();
    }

    $settings = resolve(InstanceSettings::class);
    $settings->refresh();
    expect($settings->latest_version)->toBe('3.15.0')
        ->and($settings->minimum_safe_version)->toBe('3.14.2');
});
