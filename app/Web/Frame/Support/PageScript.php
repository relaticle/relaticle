<?php

declare(strict_types=1);

namespace App\Web\Frame\Support;

use Illuminate\Support\Str;

/**
 * The script of a page. A package keeps its own pages in a folder it adds to `inertia.pages.paths`.
 */
final readonly class PageScript
{
    public static function of(string $component): string
    {
        return Str::after(resolve('inertia.view-finder')->find($component), base_path('/'));
    }
}
