<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Actions;

use Relaticle\Cloud\Docs\Models\DocSearchGap;

final readonly class RecordDocsSearchGap
{
    private const array SOURCES = ['rela', 'mcp', 'site'];

    private const int MAX_LENGTH = 100;

    private const int MIN_LENGTH = 2;

    // A search box catches email addresses and phone numbers too. Such a query is dropped, and it is
    // matched before the cut, so cutting can never keep half of one.
    private const array PERSONAL_DATA = ['/[^\s@]+@[^\s@]+\.\p{L}{2,}/u', '/\d(?:[\s().+-]{0,2}\d){6,}/u'];

    public function execute(string $query, string $source, string $locale): void
    {
        $query = trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($query)));

        if (
            mb_strlen($query) < self::MIN_LENGTH
            || ! in_array($source, self::SOURCES, true)
            || ! in_array($locale, config('app.available_locales'), true)
            || $this->looksPersonal($query)
        ) {
            return;
        }

        DocSearchGap::query()->create([
            'query' => rtrim(mb_substr($query, 0, self::MAX_LENGTH)),
            'source' => $source,
            'locale' => $locale,
        ]);
    }

    private function looksPersonal(string $query): bool
    {
        return array_any(self::PERSONAL_DATA, fn (string $pattern): bool => preg_match($pattern, $query) === 1);
    }
}
