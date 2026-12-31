<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Requests\Concerns;

use App\Domain\Records\Support\RecordTable;
use App\Web\Frame\Support\PageSize;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Reads a list out of an address. One nobody can make by hand still opens the page, so nothing here is refused.
 *
 * @mixin FormRequest
 */
trait ReadsListAddress
{
    private const int LONGEST_SEARCH = 1000;

    // The database cannot count to the rows of a page far beyond this one.
    private const int LAST_PAGE = 1_000_000;

    /** A key can also be sent as a list, and then it says nothing. */
    private function text(string $key): string
    {
        $value = $this->input($key);

        return is_string($value) ? $value : '';
    }

    private function searched(): string
    {
        return Str::limit($this->text('search'), self::LONGEST_SEARCH, '');
    }

    private function page(): int
    {
        return min(self::LAST_PAGE, max(1, $this->integer('page', 1)));
    }

    private function perPage(string $list): int
    {
        return PageSize::of($this, $list, RecordTable::PAGE_SIZES);
    }
}
