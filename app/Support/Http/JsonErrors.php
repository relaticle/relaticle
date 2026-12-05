<?php

declare(strict_types=1);

namespace App\Support\Http;

use Illuminate\Http\Request;

final readonly class JsonErrors
{
    public static function for(Request $request): bool
    {
        return $request->is('api/*') || $request->getHost() === config('app.api_domain') || $request->expectsJson();
    }
}
