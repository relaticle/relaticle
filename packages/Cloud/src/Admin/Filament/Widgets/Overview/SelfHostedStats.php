<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Admin\Filament\Widgets\Overview;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Arr;
use Relaticle\Cloud\Admin\Metrics\OverviewCache;
use Relaticle\Cloud\SelfHosted\Queries\SelfHostedInstallsQuery;
use Relaticle\SystemAdmin\Filament\Support\HelpLabel;
use Relaticle\SystemAdmin\Settings\InstanceSettings;

final class SelfHostedStats extends StatsOverviewWidget
{
    protected static ?int $sort = 7;

    protected ?string $heading = 'Who runs it themselves?';

    protected ?string $pollingInterval = null;

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        /** @var array{ever: int, active_before: int, new: int, quiet: int, versions: array<string, int>} $summary */
        $summary = (new OverviewCache)->remember('self-hosted', fn (): array => (new SelfHostedInstallsQuery)->summary(today()));
        $active = array_sum($summary['versions']);
        $change = $active - $summary['active_before'];
        $minimumSafe = config('self_hosted.minimum_safe_version');

        $stats = [
            Stat::make(HelpLabel::make('Active installs', 'Docker installs that sent the daily update check in the last 7 days. Installs that turned the check off, block outbound traffic or run a release from before the check never appear. The arrow compares with the 7 days before.'), number_format($active))
                ->description(($change >= 0 ? '+' : '').$change.' vs the 7 days before')
                ->descriptionIcon(match (true) {
                    $change > 0 => 'lucide-trending-up',
                    $change < 0 => 'lucide-trending-down',
                    default => 'lucide-minus',
                })
                ->color('gray'),
            Stat::make(HelpLabel::make('Unique installs ever', 'Every install that has sent at least one update check, active or not. A reinstall on a fresh database counts as a new install.'), number_format($summary['ever']))
                ->color('gray'),
            Stat::make(HelpLabel::make('Versions in use', 'The version each active install reported last, newest first.'), (string) count($summary['versions']))
                ->description($summary['versions'] === [] ? 'No active installs' : implode(', ', Arr::map($summary['versions'], fn (int $installs, string $version): string => "{$version}: {$installs}")))
                ->color('gray'),
            Stat::make(HelpLabel::make('New this week', 'Installs whose first update check was in the last 7 days.'), number_format($summary['new']))
                ->color('gray'),
            Stat::make(HelpLabel::make('Gone quiet', 'Installs whose last update check was 7 to 30 days ago: stopped, upgraded away from the check, or turned it off.'), number_format($summary['quiet']))
                ->color('gray'),
        ];

        if (is_string($minimumSafe) && $minimumSafe !== '') {
            $unsafe = array_sum(Arr::where($summary['versions'], fn (int $installs, string $version): bool => InstanceSettings::isRelease($version) && version_compare($version, $minimumSafe, '<')));

            $stats[] = Stat::make(HelpLabel::make('On an unsafe version', "Active installs below {$minimumSafe}, the oldest release without a known vulnerability. Red when any install is below it."), number_format($unsafe))
                ->description("{$unsafe} of {$active} active installs run a release below {$minimumSafe}")
                ->color($unsafe > 0 ? 'danger' : 'success');
        }

        return $stats;
    }
}
