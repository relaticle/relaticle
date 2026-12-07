<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Support;

use App\Support\Locales;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * One record per `##` and `###` heading, plus a lead record for the text above
 * the first one, so client-side search can jump straight to a section instead of
 * just the page. `v` lets a client refuse a payload shape it doesn't
 * understand instead of guessing at it.
 *
 * Every area is indexed, not just help: the search dialog is reachable from
 * both surfaces, and a reader looking for "MCP" from a help article should
 * find the guide rather than nothing.
 */
final readonly class BuildSearchIndex
{
    private const int VERSION = 2;

    // Bump when the text cleaning changes: the cache lives forever, so unchanged content would keep older text.
    private const int TEXT_REVISION = 1;

    private const string CACHE_KEY = 'documentation.search-index';

    public function __construct(private DocsRepository $repository) {}

    /** @return array{v: int, records: list<array{path: string, title: string, section: string, anchor: string, content: string, url: string, crumb: string}>} */
    public function __invoke(?string $locale = null, bool $withCode = false): array
    {
        $locale ??= app()->getLocale();

        return ['v' => self::VERSION, 'records' => Locales::within($locale, fn (): array => $this->records($locale, $withCode))];
    }

    /** @return list<array{path: string, title: string, section: string, anchor: string, content: string, url: string, crumb: string}> */
    private function records(string $locale, bool $withCode): array
    {
        $pages = $this->repository->pages($locale);

        if (! $this->cachingEnabled()) {
            return $this->build($pages, $locale, $withCode);
        }

        $signature = $this->signature($pages, $locale);
        $cacheKey = self::CACHE_KEY.".{$locale}".($withCode ? '.code' : '');

        /** @var array{signature: string, records: list<array{path: string, title: string, section: string, anchor: string, content: string, url: string, crumb: string}>}|null $cached */
        $cached = Cache::get($cacheKey);

        if (is_array($cached) && $cached['signature'] === $signature) {
            return $cached['records'];
        }

        $records = $this->build($pages, $locale, $withCode);

        Cache::forever($cacheKey, ['signature' => $signature, 'records' => $records]);

        return $records;
    }

    /**
     * Mirrors DocsRepository's own cache gate: local dev bypasses it
     * entirely, and DOCUMENTATION_CACHE_ENABLED is the operator override.
     */
    private function cachingEnabled(): bool
    {
        if ((bool) config('app.debug')) {
            return false;
        }

        return (bool) config('documentation.cache.enabled', true);
    }

    /** @param Collection<string, DocPage> $pages */
    private function signature(Collection $pages, string $locale): string
    {
        $categories = $this->repository->categories($locale)
            ->map(fn (DocCategory $category): string => "{$category->path}:{$category->title}")
            ->implode('|');

        return hash('sha256', self::TEXT_REVISION.'||'.$pages
            ->map(fn (DocPage $page): string => "{$page->path}:{$page->title}:{$page->body}")
            ->implode('|').'||'.$categories.'||'.DocUrl::root().'||'.DocUrl::localePrefix());
    }

    /**
     * @param  Collection<string, DocPage>  $pages
     * @return list<array{path: string, title: string, section: string, anchor: string, content: string, url: string, crumb: string}>
     */
    private function build(Collection $pages, string $locale, bool $withCode): array
    {
        return array_values($pages
            ->flatMap(fn (DocPage $page): array => $this->sections($page, $locale, $withCode))
            ->all());
    }

    /** @return list<array{path: string, title: string, section: string, anchor: string, content: string, url: string, crumb: string}> */
    private function sections(DocPage $page, string $locale, bool $withCode): array
    {
        $records = array_map(
            fn (array $section): array => $this->record($page, $locale, $section['section'] === '' ? $page->title : $section['section'], $section['anchor'], $this->plainText($section['markdown'], $withCode)),
            (new PageSections)($page->body),
        );

        return array_values(array_filter(
            $records,
            fn (array $record): bool => $record['content'] !== '',
        ));
    }

    /** @return array{path: string, title: string, section: string, anchor: string, content: string, url: string, crumb: string} */
    private function record(DocPage $page, string $locale, string $section, string $anchor, string $content): array
    {
        $url = DocUrl::page($page);

        return [
            'path' => $page->path,
            'title' => $page->title,
            'section' => trim($section),
            'anchor' => $anchor,
            'content' => $content,
            'url' => $anchor === '' ? $url : "{$url}#{$anchor}",
            'crumb' => $this->crumb($page, $locale),
        ];
    }

    private function crumb(DocPage $page, string $locale): string
    {
        $category = $this->repository->findCategory("{$page->area}/{$page->category}", $locale);

        return $category instanceof DocCategory ? $category->title : DocUrl::areaTitle($page->area);
    }

    private function plainText(string $markdown, bool $withCode): string
    {
        $markdown = $this->withoutBlockSyntax($markdown);
        $text = $withCode
            ? preg_replace(['/```[^\n]*/', '/`([^`]*)`/'], [' ', '$1'], $markdown) ?? $markdown
            : preg_replace(['/```.*?```/s', '/`[^`]*`/'], ' ', $markdown) ?? $markdown;
        $text = preg_replace('/!\[[^\]]*]\([^)]*\)/', ' ', $text) ?? $text;
        $text = preg_replace('/\[([^\]]*)]\([^)]*\)/', '$1', $text) ?? $text;
        // Code keeps the underscore inside a word, so `custom_attributes` stays one searchable term.
        $text = preg_replace($withCode ? '/[*#>`]|(?<![\p{L}\p{N}])_|_(?![\p{L}\p{N}])/u' : '/[*_#>`]/', ' ', $text) ?? $text;
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;
        $text = preg_replace(['/ +(?=[,.;:!?)])/', '/\( +/'], ['', '('], $text) ?? $text;

        return trim($text);
    }

    // Search shows this text as excerpts, so table syntax and headers, list markers and directive fences would read as noise.
    private function withoutBlockSyntax(string $markdown): string
    {
        $text = preg_replace([
            '/^[ \t]*\|.*\R(?=[ \t]*\|?[ \t:|-]*-{3,})/m',
            '/^[ \t]*:{3,}[\w-]*[ \t]*$/m',
            '/^[ \t]*[|: \t-]*-{3,}[|: \t-]*$/m',
            '/^[ \t]*(?:[-+*]|\d+[.)])[ \t]+/m',
        ], '', $markdown) ?? $markdown;

        return preg_replace_callback('/^[ \t]*\|(.*)$/m', fn (array $row): string => $this->tableRow($row[1]), $text) ?? $text;
    }

    private function tableRow(string $row): string
    {
        $cells = array_values(array_filter(
            array_map(trim(...), preg_split('/(?<!\\\\)\|/', $row) ?: []),
            fn (string $cell): bool => $cell !== '',
        ));

        if ($cells === []) {
            return '';
        }

        $text = count($cells) === 1 ? $cells[0] : $cells[0].': '.implode(', ', array_slice($cells, 1));

        return preg_match('/[.!?:]$/', $text) === 1 ? $text : "{$text}.";
    }
}
