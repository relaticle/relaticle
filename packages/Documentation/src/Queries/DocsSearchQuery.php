<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Queries;

use App\Support\Locales;
use Illuminate\Support\Str;
use Relaticle\Documentation\Support\BuildSearchIndex;
use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;
use Relaticle\Documentation\Support\PageSections;

final readonly class DocsSearchQuery
{
    public const int MAX_RESULTS = 5;

    public const int DEFAULT_RESULTS = 3;

    private const string FALLBACK_LOCALE = 'en';

    private const int CONTENT_LIMIT = 1500;

    // One well-matched article otherwise wins every slot with its own sub-headings,
    // burying the second article that answers the other half of the question.
    private const int MAX_SECTIONS_PER_PAGE = 2;

    // A heading that names every term in the query is the page that answers it.
    private const float SECTION_COVERAGE_BONUS = 1.5;

    // Below this, a term is punctuation noise rather than a word.
    private const int MIN_TERM_LENGTH = 2;

    // Shorter terms match whole-word rather than by prefix, so "ai" does not hit "aim".
    private const int PREFIX_MATCH_LENGTH = 4;

    // Ranking costs terms x records regex calls, so a pasted wall of text must not scale it.
    private const int MAX_TERMS = 12;

    // Two-letter words are listed rather than excluded by length, because "ai" is a real term here.
    /** @var list<string> */
    private const array STOP_WORDS = [
        'about', 'all', 'am', 'an', 'and', 'any', 'are', 'as', 'at', 'be', 'but',
        'by', 'can', 'do', 'does', 'for', 'from', 'get', 'got', 'has', 'have',
        'help', 'here', 'how', 'if', 'in', 'into', 'is', 'it', 'its', 'me', 'my',
        'need', 'no', 'not', 'of', 'on', 'or', 'out', 'own', 'please', 'so',
        'that', 'the', 'them', 'there', 'they', 'this', 'to', 'up', 'use',
        'using', 'want', 'was', 'we', 'what', 'when', 'where', 'which', 'who',
        'why', 'will', 'with', 'would', 'you', 'your',
    ];

    /** @var array<string, string> */
    private const array SPELLINGS = [
        'vscode' => 'vs code',
    ];

    /** @var array<string, string> */
    private const array RETIRED_WORDS = [
        'field' => 'attribute',
        'fields' => 'attributes',
    ];

    public function __construct(
        private BuildSearchIndex $index,
        private DocsRepository $docs,
    ) {}

    /**
     * @return list<array{title: string, section: string, area: string, url: string, content: string}>
     */
    public function search(string $query, int $limit, string $locale): array
    {
        $terms = $this->terms($query);
        $limit = max(1, min($limit, self::MAX_RESULTS));
        $locale = Locales::isListed($locale) ? $locale : self::FALLBACK_LOCALE;

        return $terms === [] ? [] : $this->searchLocalizedFirst($terms, $limit, $locale);
    }

    /**
     * @param  list<string>  $terms
     * @return list<array{title: string, section: string, area: string, url: string, content: string}>
     */
    private function searchLocalizedFirst(array $terms, int $limit, string $locale): array
    {
        $hits = $this->rank($terms, $limit, $locale);

        if ($locale !== self::FALLBACK_LOCALE && count($hits) < $limit) {
            $answered = array_column($hits, 'path');

            foreach ($this->rank($terms, $limit, self::FALLBACK_LOCALE) as $hit) {
                if (count($hits) < $limit && ! in_array($hit['path'], $answered, true)) {
                    $hits[] = $hit;
                }
            }
        }

        return array_column($hits, 'result');
    }

    /**
     * @param  list<string>  $terms
     * @return list<array{path: string, result: array{title: string, section: string, area: string, url: string, content: string}}>
     */
    private function rank(array $terms, int $limit, string $locale): array
    {
        $records = ($this->index)($locale)['records'];
        $weights = $this->weights($records, $terms);

        if ($weights === []) {
            return [];
        }

        $scored = [];

        foreach ($records as $record) {
            $score = $this->score($record, $weights);

            if ($score > 0.0) {
                $scored[] = ['score' => $score, 'record' => $record];
            }
        }

        usort($scored, fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        $results = [];
        $perPage = [];

        foreach ($scored as $hit) {
            $path = $hit['record']['path'];

            if (($perPage[$path] ?? 0) >= self::MAX_SECTIONS_PER_PAGE) {
                continue;
            }

            $result = $this->present($hit['record'], $locale);

            if ($result === null) {
                continue;
            }

            $perPage[$path] = ($perPage[$path] ?? 0) + 1;
            $results[] = ['path' => $path, 'result' => $result];

            if (count($results) === $limit) {
                break;
            }
        }

        return $results;
    }

    /**
     * @param  list<array{path: string, title: string, section: string, anchor: string, content: string, url: string, crumb: string}>  $records
     * @param  list<string>  $terms
     * @return array<string, float>
     */
    private function weights(array $records, array $terms): array
    {
        $total = max(count($records), 1);
        $weights = [];

        foreach ($terms as $term) {
            $pattern = $this->pattern($term);

            $frequency = count(array_filter(
                $records,
                fn (array $record): bool => $this->matches(
                    $pattern,
                    $record['title'].' '.$record['section'].' '.$record['content'],
                ),
            ));

            // A word no page holds, such as a typo, would otherwise deny every record the coverage bonus.
            if ($frequency === 0) {
                continue;
            }

            // Rarity weighting: otherwise "custom connector" ranks the custom attribute articles first.
            $weights[$term] = max(log($total / (1 + $frequency)), 0.1);
        }

        return $weights;
    }

    /**
     * @param  array{path: string, title: string, section: string, anchor: string, content: string, url: string, crumb: string}  $record
     * @param  array<string, float>  $weights
     */
    private function score(array $record, array $weights): float
    {
        $score = 0.0;
        $matched = 0;
        $inSection = 0;

        foreach ($weights as $term => $weight) {
            $pattern = $this->pattern((string) $term);

            if ($this->matches($pattern, $record['section'])) {
                $inSection++;
            }

            // Where a term matches counts for more than how often it appears.
            $hits = ($this->matches($pattern, $record['title']) ? 8 : 0)
                + ($this->matches($pattern, $record['section']) ? 5 : 0)
                + ($this->matches($pattern, $record['crumb']) ? 2 : 0)
                + min((int) preg_match_all($pattern, $record['content']), 3);

            if ($hits > 0) {
                $matched++;
            }

            $score += $hits * $weight;
        }

        if ($score <= 0.0) {
            return 0.0;
        }

        $coverage = $inSection === count($weights) ? self::SECTION_COVERAGE_BONUS : 1.0;

        return $score * (1.0 + ($matched / count($weights))) * $coverage;
    }

    private function matches(string $pattern, string $haystack): bool
    {
        return preg_match($pattern, $haystack) === 1;
    }

    private function pattern(string $term): string
    {
        $quoted = preg_quote($this->stem($term), '/');

        return mb_strlen($term) >= self::PREFIX_MATCH_LENGTH
            ? '/\b'.$quoted.'/iu'
            : '/\b'.$quoted.'\b/iu';
    }

    // Prefix matching alone is one-directional ("connect" finds "connector", not the reverse),
    // so the term is trimmed back to a stem.
    private function stem(string $term): string
    {
        foreach (['ations', 'ation', 'ings', 'ing', 'ors', 'or', 'ers', 'er', 'es', 's'] as $suffix) {
            if (! str_ends_with($term, $suffix)) {
                continue;
            }

            $stem = mb_substr($term, 0, -mb_strlen($suffix));

            if (mb_strlen($stem) >= self::PREFIX_MATCH_LENGTH) {
                return $stem;
            }
        }

        return $term;
    }

    /**
     * @param  array{path: string, title: string, section: string, anchor: string, content: string, url: string, crumb: string}  $record
     * @return array{title: string, section: string, area: string, url: string, content: string}|null
     */
    private function present(array $record, string $locale): ?array
    {
        // Raw markdown, not the index's flattened copy: the index drops inline code, which holds URLs.
        $content = $this->sectionMarkdown($record, $locale) ?? $record['content'];

        if (trim($content) === '') {
            return null;
        }

        return [
            'title' => $record['title'],
            'section' => $record['section'],
            'area' => $record['crumb'],
            'url' => $record['url'],
            'content' => $this->readable($content),
        ];
    }

    /**
     * @param  array{path: string, title: string, section: string, anchor: string, content: string, url: string, crumb: string}  $record
     */
    private function sectionMarkdown(array $record, string $locale): ?string
    {
        $page = $this->docs->find($record['path'], $locale);

        if (! $page instanceof DocPage) {
            return null;
        }

        // Found by the record's anchor so the slice cannot drift from how the index sliced it.
        foreach ((new PageSections)($page->body) as $section) {
            if ($section['anchor'] === $record['anchor']) {
                return $section['markdown'];
            }
        }

        return null;
    }

    private function readable(string $markdown): string
    {
        // Images say nothing to a reader who cannot see them, and root-relative links
        // would resolve against the app panel's host rather than the docs host.
        $text = preg_replace('/!\[[^\]]*]\([^)]*\)/', '', $markdown) ?? $markdown;
        $text = preg_replace('/]\(\/(?!\/)/', ']('.DocUrl::root().'/', $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;

        return Str::limit(trim($text), self::CONTENT_LIMIT);
    }

    /**
     * @return list<string>
     */
    private function terms(string $query): array
    {
        $words = preg_split('/[^\p{L}\p{N}.]+/u', strtr(mb_strtolower(trim($query)), self::SPELLINGS), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $words = array_map(fn (string $word): string => trim($word, '.'), $words);
        $words = array_map(
            fn (string $word, int $index): string => ($words[$index - 1] ?? null) === 'custom' ? (self::RETIRED_WORDS[$word] ?? $word) : $word,
            $words,
            array_keys($words),
        );

        $terms = array_filter(
            $words,
            fn (string $word): bool => mb_strlen($word) >= self::MIN_TERM_LENGTH
                && ! in_array($word, self::STOP_WORDS, true),
        );

        return array_slice(array_values(array_unique($terms)), 0, self::MAX_TERMS);
    }
}
