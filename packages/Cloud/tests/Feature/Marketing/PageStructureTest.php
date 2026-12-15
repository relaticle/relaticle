<?php

declare(strict_types=1);

use App\Features\Billing;
use Illuminate\Support\Facades\Http;
use Laravel\Pennant\Feature;
use Relaticle\Cloud\Marketing\Enums\ConnectableAssistant;
use Relaticle\Cloud\Marketing\Support\LocalizedUrl;
use Relaticle\Ink\Models\Post;
use Symfony\Component\DomCrawler\Crawler;

beforeEach(function (): void {
    Http::fake([
        'api.github.com/*' => Http::response(['stargazers_count' => 42], 200),
    ]);
});

/**
 * @return list<array{0: string, 1: bool, 2?: bool}>
 */
function pageStructurePaths(): array
{
    /** @var array{compare: list<string>, alternatives: list<string>} $comparisons */
    $comparisons = require dirname(__DIR__, 3).'/config/comparisons.php';

    return [
        ['/', true],
        ['/pricing', true],
        ['/ai', true],
        ['/ai-native-crm', true],
        ['/crm-for-cleaning-business', true],
        ...array_map(fn (ConnectableAssistant $assistant): array => ["/crm-for-{$assistant->value}", true], ConnectableAssistant::cases()),
        ['/self-hosted', true],
        ['/security', true],
        ['/press', true],
        ['/about', true],
        ['/contact', true],
        ['/email-and-calendar', true],
        ['/developers', false],
        ['/help', true],
        ['/developers/api', false, false],
        ['/blog', true],
        ...array_map(fn (string $slug): array => ["/compare/relaticle-vs-{$slug}", true], $comparisons['compare']),
        ...array_map(fn (string $slug): array => ["/alternatives/{$slug}", true], $comparisons['alternatives']),
        ['/privacy-policy', true],
        ['/terms-of-service', true],
    ];
}

/**
 * @return list<string>
 */
function pageStructureHeadingPaths(): array
{
    return array_values(array_diff(
        array_column(array_filter(pageStructurePaths(), fn (array $row): bool => $row[1]), 0),
        ['/help'],
    ));
}

function pageStructureText(string $text): string
{
    return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5)));
}

/**
 * @return list<array<array-key, mixed>|null>
 */
function structuredDataNodes(string $html): array
{
    return (new Crawler($html))
        ->filter('script[type="application/ld+json"]')
        ->each(function (Crawler $script): ?array {
            $decoded = json_decode($script->text(normalizeWhitespace: false), true);

            return is_array($decoded) ? $decoded : null;
        });
}

/**
 * @return list<string>|null
 */
function faqNamesInSchema(string $html): ?array
{
    $pending = array_filter(structuredDataNodes($html));

    while ($pending !== []) {
        $node = array_shift($pending);

        if (($node['@type'] ?? null) === 'FAQPage') {
            return array_map(
                fn (array $question): string => pageStructureText((string) ($question['name'] ?? '')),
                array_values($node['mainEntity'] ?? []),
            );
        }

        array_push($pending, ...array_values(array_filter($node, is_array(...))));
    }

    return null;
}

/**
 * @return list<string>
 */
function visibleFaqQuestions(string $html): array
{
    return (new Crawler($html))
        ->filter('[id*="-question-"], #attio-faq details > summary')
        ->each(fn (Crawler $question): string => pageStructureText($question->text()));
}

/**
 * @return list<string>
 */
function internalLinkPaths(string $html): array
{
    $home = rtrim(url('/'), '/');

    $paths = (new Crawler($html))
        ->filter('a[href]')
        ->each(function (Crawler $link) use ($home): ?string {
            $href = (string) $link->attr('href');

            if (str_starts_with($href, $home)) {
                $href = substr($href, strlen($home)) ?: '/';
            }

            if (! str_starts_with($href, '/') || str_starts_with($href, '//')) {
                return null;
            }

            $path = (string) preg_replace('/[?#].*$/', '', $href) ?: '/';

            return $path === '/app' || str_starts_with($path, '/app/') ? null : $path;
        });

    return array_values(array_unique(array_filter($paths)));
}

function expectSearchResultBounds(string $url, string $html): void
{
    preg_match('/<title>(.*?)<\/title>/s', $html, $title);
    preg_match('/<meta name="description" content="([^"]*)"/', $html, $description);

    $titleText = html_entity_decode(trim($title[1] ?? ''));
    $descriptionText = html_entity_decode($description[1] ?? '');

    expect(mb_strlen($titleText))->toBeLessThanOrEqual(60, "{$url} title: {$titleText}")
        ->and(mb_strlen($titleText))->toBeGreaterThanOrEqual(20, "{$url} title: {$titleText}")
        ->and(mb_strlen($descriptionText))->toBeLessThanOrEqual(160, "{$url} description: {$descriptionText}")
        ->and(mb_strlen($descriptionText))->toBeGreaterThanOrEqual(70, "{$url} description: {$descriptionText}")
        ->and($titleText.$descriptionText)->not->toContain("\u{2014}");
}

it('keeps the title, description and heading of :path within search-result bounds in each language', function (string $path, bool $expectsHeading, bool $translated = true): void {
    withHostedBilling();
    config()->set('services.gmail.client_id', 'gmail-client');
    config()->set('services.azure.client_id', 'azure-client');

    if ($path === '/blog') {
        foreach (LocalizedUrl::locales() as $locale) {
            Post::factory()->published()->create(['locale' => $locale]);
        }
    }

    foreach ($translated ? LocalizedUrl::locales() : ['en'] as $locale) {
        $url = rtrim(($locale === 'en' ? '' : '/'.$locale).$path, '/') ?: '/';
        $html = $this->get($url)->assertOk()->getContent();
        $page = new Crawler($html);

        expectSearchResultBounds($url, $html);

        if ($expectsHeading) {
            expect(substr_count($html, '<h1'))->toBe(1, "{$url} must render exactly one h1");
        }

        $canonicals = $page->filter('link[rel="canonical"]')->each(fn (Crawler $link): string => (string) $link->attr('href'));

        $openGraphUrls = $page->filter('meta[property="og:url"]')->each(fn (Crawler $meta): string => (string) $meta->attr('content'));

        expect($canonicals)->toBe([url($url)], "{$url} must carry one canonical that points at itself")
            ->and(array_diff($openGraphUrls, $canonicals))->toBe([], "{$url} og:url must match its canonical");

        if ($translated) {
            $languages = $page->filter('link[rel="alternate"][hreflang]')->each(fn (Crawler $link): string => (string) $link->attr('hreflang'));
            $expected = [...LocalizedUrl::locales(), 'x-default'];

            sort($languages);
            sort($expected);

            expect($languages)->toBe($expected, "{$url} must name every language once");
        }

        expect(structuredDataNodes($html))->not->toContain(null, "{$url} carries structured data that does not decode");

        $inSchema = faqNamesInSchema($html);

        if ($inSchema !== null) {
            expect($inSchema)->toBe(visibleFaqQuestions($html), "{$url} FAQ schema must match the questions on the page");
        }
    }
})->with(pageStructurePaths());

it('keeps /pricing within search-result bounds when billing is off', function (): void {
    Feature::define(Billing::class, false);
    Feature::purge(Billing::class);

    foreach (LocalizedUrl::locales() as $locale) {
        $url = ($locale === 'en' ? '' : '/'.$locale).'/pricing';

        expectSearchResultBounds($url, $this->get($url)->assertOk()->getContent());
    }
});

it('steps the headings of :path down one level at a time', function (string $path): void {
    $levels = (new Crawler($this->get($path)->assertOk()->getContent()))
        ->filter('h1, h2, h3, h4, h5, h6')
        ->each(fn (Crawler $heading): int => (int) substr($heading->nodeName(), 1));

    $skips = [];

    foreach (array_slice($levels, 1, preserve_keys: true) as $index => $level) {
        if ($level > $levels[$index - 1] + 1) {
            $skips[] = "h{$levels[$index - 1]} to h{$level}";
        }
    }

    expect($levels[0] ?? null)->toBe(1, "{$path} must open on its h1")
        ->and($skips)->toBe([], "{$path} skips a heading level");
})->with(pageStructureHeadingPaths());

it('renders one heading on each legal page and keeps it in the markdown version', function (string $path): void {
    $html = $this->get($path)->assertOk()->getContent();
    $markdown = $this->get($path, ['Accept' => 'text/markdown'])->assertOk()->getContent();

    $headings = (new Crawler($html))->filter('h1')->each(fn (Crawler $heading): string => pageStructureText($heading->text()));

    expect($headings)->toHaveCount(1)
        ->and($headings[0])->not->toBe('')
        ->and(preg_match_all('/^\s*(# )?'.preg_quote($headings[0], '/').'\s*$/m', $markdown))->toBe(1);
})->with([
    '/privacy-policy',
    '/terms-of-service',
]);

it('resolves every internal link of the marketing pages', function (): void {
    config()->set('services.discord.invite_url', 'https://discord.example/invite');

    $linkedFrom = [];

    foreach (array_column(pageStructurePaths(), 0) as $page) {
        foreach (internalLinkPaths($this->get($page)->assertOk()->getContent()) as $path) {
            $linkedFrom[$path] ??= $page;
        }
    }

    $broken = [];

    foreach ($linkedFrom as $path => $page) {
        $status = $this->get($path)->getStatusCode();

        if ($status >= 400 && ! is_file(public_path($path))) {
            $broken[] = "{$path} ({$status}, linked from {$page})";
        }
    }

    expect($linkedFrom)->not->toBeEmpty()
        ->and($broken)->toBe([]);
});
