<?php

declare(strict_types=1);

namespace Relaticle\SystemAdmin\Settings;

use Spatie\LaravelSettings\Settings;

final class InstanceSettings extends Settings
{
    public string $id;

    public ?string $latest_version = null;

    public ?string $minimum_safe_version = null;

    public static function group(): string
    {
        return 'instance';
    }

    public function isBehind(string $version): bool
    {
        return self::isRelease($version)
            && self::isRelease($this->latest_version)
            && version_compare($version, $this->latest_version, '<');
    }

    public function isUnsafe(string $version): bool
    {
        return self::isRelease($version)
            && self::isRelease($this->minimum_safe_version)
            && version_compare($version, $this->minimum_safe_version, '<');
    }

    public static function isRelease(?string $version): bool
    {
        return $version !== null && preg_match('/^\d+\.\d+\.\d+$/', $version) === 1;
    }
}
