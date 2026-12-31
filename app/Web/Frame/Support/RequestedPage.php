<?php

declare(strict_types=1);

namespace App\Web\Frame\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The part of a list that the address asks for.
 */
final readonly class RequestedPage
{
    private const int LONGEST_SEARCH = 1000;

    private const int LAST_PAGE = 100_000;

    public function __construct(public string $search, public int $page, public int $perPage) {}

    /**
     * @param  non-empty-list<int>  $sizes
     */
    public static function of(Request $request, string $list, array $sizes): self
    {
        $search = $request->query('search');

        return new self(
            is_string($search) ? Str::limit(trim($search), self::LONGEST_SEARCH, '') : '',
            min(self::LAST_PAGE, max(1, $request->integer('page', 1))),
            PageSize::of($request, $list, $sizes),
        );
    }
}
