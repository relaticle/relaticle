<?php

declare(strict_types=1);

namespace App\Web\Frame\Support;

use Illuminate\Http\Request;

/**
 * The size a member picked for a list stays until they sign out. A page read ahead of the click picks nothing.
 */
final readonly class PageSize
{
    /**
     * @param  non-empty-list<int>  $sizes  The first one is what a list starts with.
     */
    public static function of(Request $request, string $list, array $sizes): int
    {
        $key = "{$list}.per_page";
        $asked = $request->integer('perPage');

        if (! in_array($asked, $sizes, true)) {
            return (int) $request->session()->get($key, $sizes[0]);
        }

        if (! $request->prefetch()) {
            $request->session()->put($key, $asked);
        }

        return $asked;
    }
}
