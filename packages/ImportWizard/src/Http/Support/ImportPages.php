<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\Support;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Number;

/**
 * The line under a list of the wizard: which rows it shows, and whether there are more.
 */
final readonly class ImportPages
{
    /**
     * @param  LengthAwarePaginator<int, mixed>  $page
     * @return array{total: int, page: int, lastPage: int, overview: string}
     */
    public static function of(LengthAwarePaginator $page): array
    {
        return [
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'lastPage' => $page->lastPage(),
            'overview' => __(':from–:to of :total', [
                'from' => Number::format($page->firstItem() ?? 0),
                'to' => Number::format($page->lastItem() ?? 0),
                'total' => Number::format($page->total()),
            ]),
        ];
    }
}
