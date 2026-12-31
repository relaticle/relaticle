<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Number;

/**
 * What a React table draws under its rows.
 */
final readonly class PageLinks
{
    /**
     * @param  LengthAwarePaginator<int, mixed>  $page
     * @return array{total: int, results: string, overview: string, page: int, lastPage: int, pages: list<string>}
     */
    public static function of(LengthAwarePaginator $page): array
    {
        return [
            'total' => $page->total(),
            'results' => trans_choice('filament-tables::table.result_count', $page->total(), ['count' => Number::format($page->total())]),
            'overview' => trans_choice('filament::components/pagination.overview', $page->total(), [
                'first' => Number::format($page->firstItem() ?? 0),
                'last' => Number::format($page->lastItem() ?? 0),
                'total' => Number::format($page->total()),
            ]),
            'page' => $page->currentPage(),
            'lastPage' => $page->lastPage(),
            'pages' => array_values($page->onEachSide(0)->linkCollection()->slice(1, -1)->pluck('label')->all()),
        ];
    }
}
