<?php

declare(strict_types=1);

namespace Relaticle\SystemAdmin\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Relaticle\SystemAdmin\Settings\InstanceSettings;

#[Description('Send this instance ID and version to relaticle.com and store the newest release it reports')]
#[Signature('instance:check-for-updates')]
final class CheckForUpdatesCommand extends Command
{
    public function handle(InstanceSettings $settings): int
    {
        $version = (string) config('app.version');

        if (! config('relaticle.update_check.enabled') || config('relaticle.cloud') || $version === '') {
            return self::SUCCESS;
        }

        try {
            $reply = Http::connectTimeout(3)
                ->timeout(5)
                ->acceptJson()
                ->post((string) config('relaticle.update_check.url'), [
                    'instance_id' => $settings->id,
                    'version' => $version,
                ])
                ->throw();
        } catch (ConnectionException|RequestException $exception) {
            Log::warning('Update check failed: '.$exception->getMessage());

            return self::SUCCESS;
        }

        if (! array_key_exists('minimum_safe_version', (array) $reply->json())) {
            Log::warning('Update check failed: the reply carries no update fields.');

            return self::SUCCESS;
        }

        $latest = $reply->json('latest_version');
        $minimumSafe = $reply->json('minimum_safe_version');

        if (is_string($latest) && InstanceSettings::isRelease($latest)) {
            $settings->latest_version = $latest;
        }

        $settings->minimum_safe_version = is_string($minimumSafe) && InstanceSettings::isRelease($minimumSafe) ? $minimumSafe : null;
        $settings->save();

        return self::SUCCESS;
    }
}
