<?php

declare(strict_types=1);

namespace App\Web\Records\Support;

use App\Web\Records\Enums\RecordPage;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * The address under which React opens the form of a record, made from an old link that names the record as Filament does.
 */
final readonly class OpenFormAddress
{
    public static function of(Request $request, RecordPage $records): string
    {
        return $request->url().'?'.Arr::query([$records->entity()->value => $request->string('tableActionRecord')->toString()]);
    }
}
