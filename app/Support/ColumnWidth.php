<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Number;

final readonly class ColumnWidth
{
    // Cell padding, the options button reserve, the type icon and the sort chevron take 94px,
    // so the floor keeps a few characters of the name beside them.
    public const int MIN = 120;

    public const int MAX = 1000;

    public const int DEFAULT = 180;

    public static function clamp(int $width): int
    {
        return (int) Number::clamp($width, self::MIN, self::MAX);
    }
}
