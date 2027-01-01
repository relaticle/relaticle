<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Uri;

final readonly class WorkspaceUrlPrefix
{
    public static function get(): string
    {
        $domain = config('app.app_panel_domain');

        return filled($domain)
            ? "{$domain}/"
            : Uri::of((string) config('app.url'))->host().'/'.config()->string('app.app_panel_path').'/';
    }
}
