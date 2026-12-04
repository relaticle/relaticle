<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Support;

use App\Support\Locales;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Laravel\Pennant\Feature;
use Relaticle\Documentation\Data\DocFrontMatter;
use Relaticle\Documentation\Facts\DocFacts;
use RuntimeException;
use Symfony\Component\Finder\SplFileInfo;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads {area}/{category}/{slug}.md content files into DocPage/DocCategory
 * value objects, keyed by their path. Nav, search, sitemap entries, and the
 * `.md` variant of a page all derive from this manifest. The content files
 * are the single source of truth, never front matter.
 */
final readonly class DocsRepository
{
    private const string CACHE_KEY = 'documentation.manifest';

    private const string DEFAULT_LOCALE = 'en';

    // Bump when DocPage or DocCategory gain a property: an older cached object unserializes without it.
    private const int MANIFEST_VERSION = 3;

    /** @var Collection<string, array{pages: Collection<string, DocPage>, categories: Collection<string, DocCategory>}> */
    private Collection $manifests;

    /** @var Collection<string, string> */
    private Collection $signatures;

    private DocFacts $facts;

    public function __construct()
    {
        $this->manifests = collect();
        $this->signatures = collect();
        $this->facts = resolve(DocFacts::class);
        $this->manifest(null);
    }

    /** @return Collection<string, DocPage> */
    public function pages(?string $locale = null): Collection
    {
        return $this->manifest($locale)['pages'];
    }

    /** @return Collection<string, DocCategory> */
    public function categories(?string $locale = null): Collection
    {
        return $this->manifest($locale)['categories'];
    }

    public function find(string $path, ?string $locale = null): ?DocPage
    {
        return $this->pages($locale)->get($path);
    }

    public function findCategory(string $path, ?string $locale = null): ?DocCategory
    {
        return $this->categories($locale)->get($path);
    }

    /** @return Collection<string, DocPage> */
    public function pagesIn(string $categoryPath, ?string $locale = null): Collection
    {
        return $this->pages($locale)
            ->filter(fn (DocPage $page): bool => "{$page->area}/{$page->category}" === $categoryPath)
            ->sortBy(fn (DocPage $page): int => $page->order);
    }

    /** @return array{pages: Collection<string, DocPage>, categories: Collection<string, DocCategory>} */
    private function manifest(?string $locale): array
    {
        $locale ??= app()->getLocale();

        $manifest = $this->manifests->get($locale);

        if ($manifest === null) {
            $manifest = $this->gated($this->resolve($locale));
            $this->manifests->put($locale, $manifest);
        }

        return $manifest;
    }

    /**
     * @param  array{0: Collection<string, DocPage>, 1: Collection<string, DocCategory>}  $manifest
     * @return array{pages: Collection<string, DocPage>, categories: Collection<string, DocCategory>}
     */
    private function gated(array $manifest): array
    {
        [$pages, $categories] = $manifest;

        $open = $categories->filter(
            fn (DocCategory $category): bool => $category->feature === null || Feature::active($category->feature),
        );

        $gated = $categories->diffKeys($open);

        return [
            'pages' => $pages->reject(fn (DocPage $page): bool => $gated->has("{$page->area}/{$page->category}")
                || ($page->feature !== null && ! Feature::active($page->feature))),
            'categories' => $open,
        ];
    }

    /** @return array{0: Collection<string, DocPage>, 1: Collection<string, DocCategory>} */
    private function resolve(string $locale): array
    {
        $root = $this->root($locale);

        if (! $this->cachingEnabled()) {
            return $this->build($root, $locale);
        }

        // A translation's freshness depends on the English files, so an English edit must rebuild it.
        $signature = $locale === self::DEFAULT_LOCALE
            ? $this->signature($locale)
            : hash('sha256', $this->signature($locale).'|'.$this->signature(self::DEFAULT_LOCALE));
        $cacheKey = self::CACHE_KEY.".{$locale}";

        /** @var array{signature: string, pages: Collection<string, DocPage>, categories: Collection<string, DocCategory>}|null $cached */
        $cached = Cache::get($cacheKey);

        if (is_array($cached) && $cached['signature'] === $signature) {
            return [$cached['pages'], $cached['categories']];
        }

        [$pages, $categories] = $this->build($root, $locale);

        // One stable key per language holding the current manifest, not one key
        // per content state. Otherwise every edit abandons the previous key
        // forever with no TTL to reclaim it.
        Cache::forever($cacheKey, [
            'signature' => $signature,
            'pages' => $pages,
            'categories' => $categories,
        ]);

        return [$pages, $categories];
    }

    // Other languages mirror the English tree under {root}/{locale}. A page missing there is absent, never borrowed.
    private function root(string $locale): string
    {
        $root = (string) config('documentation.content_path');

        return $locale === self::DEFAULT_LOCALE ? $root : "{$root}/{$locale}";
    }

    /** @return list<SplFileInfo> */
    private function files(string $root): array
    {
        $files = [];

        foreach ([DocUrl::HELP, DocUrl::DOCS] as $area) {
            if (File::isDirectory("{$root}/{$area}")) {
                array_push($files, ...File::allFiles("{$root}/{$area}"));
            }
        }

        return $files;
    }

    /**
     * Local dev edits content constantly, so `app.debug` always bypasses the
     * cache. `documentation.cache.enabled` (env DOCUMENTATION_CACHE_ENABLED)
     * is the operator-facing override for forcing a rebuild in any
     * environment without waiting for a file to change.
     */
    private function cachingEnabled(): bool
    {
        if ((bool) config('app.debug')) {
            return false;
        }

        return (bool) config('documentation.cache.enabled', true);
    }

    /** @return array{0: Collection<string, DocPage>, 1: Collection<string, DocCategory>} */
    private function build(string $root, string $locale): array
    {
        /** @var array{0: Collection<string, DocPage>, 1: Collection<string, DocCategory>} $manifest */
        $manifest = Locales::within($locale, fn (): array => $this->read($root, $locale));
        [$pages, $categories] = $locale === self::DEFAULT_LOCALE ? $manifest : $this->withEnglishForStale($manifest);

        /** @var array<string, int> $categoryOrder */
        $categoryOrder = $categories->mapWithKeys(
            fn (DocCategory $category): array => [$category->path => $category->order],
        )->all();

        // Grouped by category, alphabetical within, which is a sane default listing.
        // This is deliberately NOT sorted by $page->order: pagesIn() is the
        // one place that contract lives, so a regression there can't hide
        // behind an accidentally-already-sorted pages() collection.
        return [
            $pages->sortBy(fn (DocPage $page): array => [
                $categoryOrder["{$page->area}/{$page->category}"] ?? PHP_INT_MAX,
                $page->title,
            ]),
            $categories->sortBy(fn (DocCategory $category): int => $category->order),
        ];
    }

    /**
     * @param  array{0: Collection<string, DocPage>, 1: Collection<string, DocCategory>}  $manifest
     * @return array{0: Collection<string, DocPage>, 1: Collection<string, DocCategory>}
     */
    private function withEnglishForStale(array $manifest): array
    {
        [$pages, $categories] = $manifest;
        [$englishPages, $englishCategories] = $this->resolve(self::DEFAULT_LOCALE);

        return [
            $pages->map(function (DocPage $page) use ($englishPages): DocPage {
                $english = $englishPages->get($page->path);

                return $english instanceof DocPage && $english->source !== $page->source ? $english->asStaleTranslation() : $page;
            }),
            $categories->map(function (DocCategory $category) use ($englishCategories): DocCategory {
                $english = $englishCategories->get($category->path);

                return $english instanceof DocCategory && $english->source !== $category->source ? $english->asStaleTranslation() : $category;
            }),
        ];
    }

    /** @return array{0: Collection<string, DocPage>, 1: Collection<string, DocCategory>} */
    private function read(string $root, string $locale): array
    {
        /** @var Collection<string, DocPage> $pages */
        $pages = collect();

        /** @var Collection<string, DocCategory> $categories */
        $categories = collect();

        foreach ($this->files($root) as $file) {
            if ($file->getExtension() !== 'md') {
                continue;
            }

            $relative = str($file->getPathname())->replace(DIRECTORY_SEPARATOR, '/')->after("{$root}/")->beforeLast('.md')->value();
            $segments = explode('/', $relative);

            throw_if(count($segments) !== 3, RuntimeException::class, "Content file [{$relative}.md] must be nested as {area}/{category}/{slug}.md.");

            [$area, $category, $slugOrIndex] = $segments;
            [$meta, $body] = $this->parseFrontMatter($file->getContents(), $relative);
            $source = $locale === self::DEFAULT_LOCALE ? self::hashBody($body) : $meta->source;
            $body = $this->facts->expand($body);

            if ($slugOrIndex === '_index') {
                $categories->put("{$area}/{$category}", $this->category($area, $category, $meta, $body, $source));

                continue;
            }

            $pages->put($relative, $this->page($area, $category, $slugOrIndex, $meta, $body, $source));
        }

        return [$pages, $categories];
    }

    private function page(string $area, string $category, string $slug, DocFrontMatter $meta, string $body, ?string $source): DocPage
    {
        return new DocPage(
            path: "{$area}/{$category}/{$slug}",
            area: $area,
            category: $category,
            slug: $slug,
            title: $meta->title,
            description: $meta->description,
            order: $meta->order,
            related: $meta->related,
            body: $body,
            updated: $meta->updated,
            feature: $meta->feature,
            source: $source,
        );
    }

    private function category(string $area, string $category, DocFrontMatter $meta, string $body, ?string $source): DocCategory
    {
        return new DocCategory(
            path: "{$area}/{$category}",
            area: $area,
            title: $meta->title,
            description: $meta->description,
            order: $meta->order,
            body: $body,
            feature: $meta->feature,
            source: $source,
        );
    }

    /**
     * A hash of every content file's name and modification time, plus every
     * resolved fact. An edit, addition, removal, or changed fact value changes
     * the hash, so a stale cached manifest is detected by comparing signatures
     * rather than by a separate bust signal.
     */
    private function signature(string $locale): string
    {
        if ($this->signatures->has($locale)) {
            return $this->signatures->get($locale);
        }

        $root = $this->root($locale);
        $fileList = collect($this->files($root))
            ->map(fn (SplFileInfo $file): string => $file->getPathname().':'.$file->getMTime())
            ->implode('|');

        $facts = Locales::within($locale, fn (): string => $this->facts->signature());

        $signature = hash('sha256', self::MANIFEST_VERSION.'|'.$root.'|'.$fileList.'|'.$facts);
        $this->signatures->put($locale, $signature);

        return $signature;
    }

    // Taken before fact expansion, so a changed fact value never stales a translation.
    public static function sourceHash(string $raw, string $path): string
    {
        return self::hashBody(self::splitFrontMatter($raw, $path)[1]);
    }

    /** @return array{0: string, 1: string} */
    public static function splitFrontMatter(string $raw, string $path): array
    {
        throw_unless(str_starts_with($raw, "---\n"), RuntimeException::class, "Content file [{$path}.md] is missing its front-matter block.");

        $remainder = substr($raw, 4);

        throw_unless(str_contains($remainder, "\n---\n"), RuntimeException::class, "Content file [{$path}.md] has an unterminated front-matter block.");

        [$yaml, $body] = explode("\n---\n", $remainder, 2);

        return [$yaml, ltrim($body)];
    }

    private static function hashBody(string $body): string
    {
        return substr(hash('sha256', $body), 0, 12);
    }

    /** @return array{0: DocFrontMatter, 1: string} */
    private function parseFrontMatter(string $raw, string $path): array
    {
        [$yaml, $body] = self::splitFrontMatter($raw, $path);

        return [DocFrontMatter::fromYaml((array) Yaml::parse($yaml), $path), $body];
    }
}
