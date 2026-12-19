<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\QueryBuilders;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

use function Filament\Support\apply_search_constraint;
use function Filament\Support\generate_search_pattern;

/**
 * Search a lookup entity by the attributes its own configuration declares, following
 * Filament's global search rules for term splitting and case so a record lookup answers
 * the same as the resource it points at.
 *
 * @internal
 */
final readonly class EntitySearchQuery
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<int, string|array<int, string>>  $attributes
     * @param  ?class-string  $resourceClass
     * @return Builder<TModel>
     */
    public function apply(Builder $query, string $search, array $attributes, ?string $resourceClass = null): Builder
    {
        if ($attributes === []) {
            return $query;
        }

        $forcedCaseInsensitive = $this->isForcedCaseInsensitive($resourceClass);

        foreach ($this->terms($search, $resourceClass) as $word) {
            $query->where(fn (Builder $nested): Builder => $this->matchAnyAttribute($nested, $word, $attributes, $forcedCaseInsensitive));
        }

        return $query;
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<int, string|array<int, string>>  $attributes
     * @return Builder<TModel>
     */
    private function matchAnyAttribute(Builder $query, string $word, array $attributes, ?bool $forcedCaseInsensitive): Builder
    {
        foreach ($attributes as $group) {
            foreach (Arr::wrap($group) as $attribute) {
                $this->matchAttribute($query, $word, $attribute, $forcedCaseInsensitive);
            }
        }

        return $query;
    }

    /**
     * @param  Builder<covariant Model>  $query
     */
    private function matchAttribute(Builder $query, string $word, string $attribute, ?bool $forcedCaseInsensitive): void
    {
        if (! str_contains($attribute, '.')) {
            apply_search_constraint($query, $query->qualifyColumn($attribute), $this->pattern($query, $word), 'or', isSearchForcedCaseInsensitive: $forcedCaseInsensitive);

            return;
        }

        $query->orWhereHas(
            Str::beforeLast($attribute, '.'),
            fn (Builder $related): Builder => apply_search_constraint(
                $related,
                $related->qualifyColumn(Str::afterLast($attribute, '.')),
                $this->pattern($related, $word),
                isSearchForcedCaseInsensitive: $forcedCaseInsensitive,
            ),
        );
    }

    /**
     * @param  Builder<covariant Model>  $query
     */
    private function pattern(Builder $query, string $word): string
    {
        return generate_search_pattern($word, hasLeadingWildcard: true, hasTrailingWildcard: true, databaseConnection: $query->getConnection());
    }

    /**
     * Filament ANDs the words of a split term and ORs the attributes inside each word.
     *
     * @param  ?class-string  $resourceClass
     * @return array<int, string>
     */
    private function terms(string $search, ?string $resourceClass): array
    {
        if (! $this->shouldSplit($resourceClass)) {
            return [$search];
        }

        $search = mb_substr($search, 0, 1000, 'UTF-8');

        $words = str_getcsv(
            (string) preg_replace('/(\s|\x{3164}|\x{1160})+/u', ' ', $search),
            separator: ' ',
            escape: '\\',
        );

        $words = array_values(array_filter($words, filled(...)));

        return $words === [] || count($words) > 50 ? [$search] : $words;
    }

    /**
     * @param  ?class-string  $resourceClass
     */
    private function isForcedCaseInsensitive(?string $resourceClass): ?bool
    {
        if ($resourceClass === null || ! method_exists($resourceClass, 'isGlobalSearchForcedCaseInsensitive')) {
            return null;
        }

        return $resourceClass::isGlobalSearchForcedCaseInsensitive();
    }

    /**
     * @param  ?class-string  $resourceClass
     */
    private function shouldSplit(?string $resourceClass): bool
    {
        if ($resourceClass === null || ! method_exists($resourceClass, 'shouldSplitGlobalSearchTerms')) {
            return true;
        }

        return $resourceClass::shouldSplitGlobalSearchTerms();
    }
}
