<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\QueryBuilders;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

use function Filament\Support\apply_search_constraint;
use function Filament\Support\generate_search_pattern;

/**
 * Finds the records whose title holds every word of a search. Words between quotes stay together.
 *
 * @internal
 */
final readonly class EntitySearchQuery
{
    /** A pasted text is matched as it stands, because each word adds a condition. */
    private const int MOST_WORDS = 50;

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function apply(Builder $query, string $search, string $attribute): Builder
    {
        foreach ($this->words($search) as $word) {
            apply_search_constraint(
                $query,
                $query->qualifyColumn($attribute),
                generate_search_pattern($word, hasLeadingWildcard: true, hasTrailingWildcard: true, databaseConnection: $query->getConnection()),
                isSearchForcedCaseInsensitive: null,
            );
        }

        return $query;
    }

    /**
     * @return array<int, string>
     */
    private function words(string $search): array
    {
        $words = str_getcsv(
            (string) preg_replace('/(\s|\x{3164}|\x{1160})+/u', ' ', mb_substr($search, 0, 1000, 'UTF-8')),
            separator: ' ',
            escape: '\\',
        );

        $words = array_values(array_filter($words, filled(...)));

        return $words === [] || count($words) > self::MOST_WORDS ? [$search] : $words;
    }
}
