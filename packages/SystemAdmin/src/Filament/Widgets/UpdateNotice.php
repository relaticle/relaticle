<?php

declare(strict_types=1);

namespace Relaticle\SystemAdmin\Filament\Widgets;

use Filament\Widgets\Widget;
use Relaticle\Documentation\Support\DocUrl;
use Relaticle\SystemAdmin\Settings\InstanceSettings;

final class UpdateNotice extends Widget
{
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'system-admin::filament.widgets.update-notice';

    public static function canView(): bool
    {
        $version = (string) config('app.version');

        return (bool) rescue(static function () use ($version): bool {
            $settings = resolve(InstanceSettings::class);

            return $settings->isBehind($version) || $settings->isUnsafe($version);
        }, false, report: false);
    }

    /**
     * @return array{unsafe: bool, current: string, latest: string, upgradeUrl: string}
     */
    protected function getViewData(): array
    {
        $settings = resolve(InstanceSettings::class);
        $version = (string) config('app.version');
        $unsafe = $settings->isUnsafe($version);

        return [
            'unsafe' => $unsafe,
            'current' => $version,
            'latest' => (string) ($unsafe && ! $settings->isBehind($version) ? $settings->minimum_safe_version : $settings->latest_version),
            'upgradeUrl' => DocUrl::docsPage('guides/self-hosting').'#upgrading',
        ];
    }
}
