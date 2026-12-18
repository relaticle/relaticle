<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Enums;

enum EmployeeRange: string
{
    case UpTo10 = '1-10';
    case UpTo50 = '11-50';
    case UpTo200 = '51-200';
    case UpTo500 = '201-500';
    case UpTo1000 = '501-1000';
    case UpTo5000 = '1001-5000';
    case UpTo10000 = '5001-10000';
    case Over10000 = '10001+';

    /** @param  array<array-key, mixed>|string|int|null  $value */
    public static function fromProvider(array|string|int|null $value): ?self
    {
        // A provider's range ("1 to 10", "11-50 employees") is placed by its lower bound, so a range that straddles two of ours lands in the lower one.
        $count = match (true) {
            is_int($value) => $value,
            is_array($value) => is_int($value['start'] ?? null) ? $value['start'] : null,
            is_string($value) && preg_match('/\d[\d,]*/', $value, $number) === 1 => (int) str_replace(',', '', $number[0]),
            default => null,
        };
        if ($count === null || $count < 1) {
            return null;
        }

        return array_find(self::cases(), static fn (self $range): bool => $count <= $range->upperBound()) ?? self::Over10000;
    }

    private function upperBound(): int
    {
        return match ($this) {
            self::UpTo10 => 10,
            self::UpTo50 => 50,
            self::UpTo200 => 200,
            self::UpTo500 => 500,
            self::UpTo1000 => 1000,
            self::UpTo5000 => 5000,
            self::UpTo10000 => 10000,
            self::Over10000 => PHP_INT_MAX,
        };
    }
}
