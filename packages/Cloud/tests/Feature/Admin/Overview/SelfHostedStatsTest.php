<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Relaticle\Cloud\Admin\Filament\Pages\Overview;
use Relaticle\Cloud\Admin\Filament\Widgets\Overview\SelfHostedStats;
use Relaticle\Cloud\SelfHosted\Models\SelfHostedPing;
use Relaticle\Cloud\SelfHosted\Queries\SelfHostedInstallsQuery;
use Relaticle\SystemAdmin\Models\SystemAdministrator;

mutates(SelfHostedStats::class, SelfHostedInstallsQuery::class);

beforeEach(function (): void {
    $this->actingAs(SystemAdministrator::factory()->create(), 'sysadmin');
    Filament::setCurrentPanel(Filament::getPanel('sysadmin'));
    Cache::flush();
    $this->travelTo(CarbonImmutable::parse('2026-12-06 12:00:00'));
});

/**
 * @param  array<string, string>  $pings  date => version
 */
function pingsFrom(string $instance, array $pings): void
{
    foreach ($pings as $date => $version) {
        SelfHostedPing::query()->insert(['instance_id' => $instance, 'date' => $date, 'version' => $version]);
    }
}

it('counts every install, the active, new and quiet ones, and the version each one runs now', function (): void {
    pingsFrom('00000000-0000-4000-8000-000000000001', ['2026-10-01' => '3.4.9', '2026-11-28' => '3.14.0', '2026-12-05' => '3.14.2']);
    pingsFrom('00000000-0000-4000-8000-000000000002', ['2026-11-30' => '3.14.1']);
    pingsFrom('00000000-0000-4000-8000-000000000003', ['2026-12-06' => '3.14.2']);
    pingsFrom('00000000-0000-4000-8000-000000000004', ['2026-11-29' => '3.14.1']);
    pingsFrom('00000000-0000-4000-8000-000000000005', ['2026-11-06' => '3.9.0']);
    pingsFrom('00000000-0000-4000-8000-000000000006', ['2026-11-05' => '3.9.0']);

    expect((new SelfHostedInstallsQuery)->summary(today()))->toBe([
        'ever' => 6,
        'active_before' => 2,
        'new' => 2,
        'quiet' => 2,
        'versions' => ['3.14.2' => 2, '3.14.1' => 1],
    ]);
});

it('shows the installs on an unsafe version only once a safe floor is set', function (): void {
    pingsFrom('00000000-0000-4000-8000-000000000001', ['2026-12-05' => '3.14.2']);
    pingsFrom('00000000-0000-4000-8000-000000000002', ['2026-12-04' => '3.14.1']);
    pingsFrom('00000000-0000-4000-8000-000000000003', ['2026-12-03' => 'main']);

    livewire(SelfHostedStats::class)
        ->assertSee('Who runs it themselves?')
        ->assertSee('3.14.2: 1, 3.14.1: 1, main: 1')
        ->assertDontSee('On an unsafe version');

    config(['self_hosted.minimum_safe_version' => '3.14.2']);
    Cache::flush();

    $html = livewire(SelfHostedStats::class)->assertSee('On an unsafe version')->html();
    preg_match_all('/fi-wi-stats-overview-stat-value">\s*(\S+)\s*</', $html, $values);

    expect($values[1])->toBe(['3', '3', '3', '3', '0', '1']);

    expect(livewire(Overview::class)->instance()->getVisibleWidgets())->toContain(SelfHostedStats::class);
});
