<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Relaticle\Cloud\Docs\Http\Controllers\HelpController;
use Relaticle\Cloud\Docs\Support\DocsJsonLd;
use Relaticle\Cloud\Docs\Support\RenderDocMarkdown;
use Relaticle\Documentation\Support\BuildSearchIndex;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;
use Relaticle\Documentation\Support\HeadingAnchors;

mutates(HelpController::class, DocsJsonLd::class, BuildSearchIndex::class, HeadingAnchors::class, DocUrl::class);

/** @return list<string> Real heading-permalink ids, in document order, extracted from rendered HTML. */
function renderedHeadingIds(string $html): array
{
    $dom = new DOMDocument;
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?><body>'.$html.'</body>');
    libxml_clear_errors();

    $ids = [];

    foreach ((new DOMXPath($dom))->query('//a[contains(concat(" ", normalize-space(@class), " "), " heading-permalink ")]') as $node) {
        /** @var DOMElement $node */
        $ids[] = $node->getAttribute('id');
    }

    return $ids;
}

it('emits article and breadcrumb json-ld on a help article', function (): void {
    $html = $this->get('/help/getting-started/create-your-first-company')->assertOk()->getContent();
    $url = route('help.show', ['category' => 'getting-started', 'slug' => 'create-your-first-company']);

    expect($html)->toContain('"@type":"Article"')
        ->and($html)->toContain('"@type":"BreadcrumbList"')
        ->and($html)->toContain('"headline":"Create your first company"')
        ->and($html)->toContain('"description":"Follow the steps to create a company record in Relaticle, fill in its fields and add people, tasks or notes."')
        ->and($html)->toContain('"mainEntityOfPage":"'.$url.'"')
        ->and($html)->toContain('"publisher":{"@type":"Organization","name":"'.config('app.name').'"')
        ->and($html)->toContain('"position":1')
        ->and($html)->toContain('"position":2')
        ->and($html)->toContain('"position":3');
});

it('emits breadcrumb json-ld on the help hub and category pages', function (): void {
    $hub = $this->get('/help')->assertOk()->getContent();
    $category = $this->get('/help/getting-started')->assertOk()->getContent();

    expect($hub)->toContain('"@type":"BreadcrumbList"')
        ->and($hub)->not->toContain('"@type":"Article"')
        ->and($category)->toContain('"@type":"BreadcrumbList"')
        ->and($category)->not->toContain('"@type":"Article"');
});

it('serves a section-level search index', function (): void {
    $payload = $this->get('/help/search-index.json')->assertOk()->json();

    expect($payload['v'])->toBe(2)
        ->and($payload['records'])->not->toBeEmpty()
        ->and($payload['records'][0])->toHaveKeys(['path', 'title', 'section', 'anchor', 'content']);

    $sections = collect($payload['records'])->pluck('section');

    expect($sections)->toContain('Create your first company')
        ->and($sections)->toContain("If you don't see the fields you expect");

    $headingRecord = collect($payload['records'])
        ->first(fn (array $record): bool => $record['path'] === 'help/getting-started/create-your-first-company'
            && $record['section'] === "If you don't see the fields you expect");

    expect($headingRecord['anchor'])->toBe('if-you-dont-see-the-fields-you-expect')
        ->and($headingRecord['path'])->toBe('help/getting-started/create-your-first-company')
        ->and($headingRecord['content'])->toContain('Custom attributes');
});

it('indexes the developer guides alongside help, with a link and a crumb per record', function (): void {
    $records = collect($this->get('/help/search-index.json')->assertOk()->json('records'));

    $guide = $records->first(fn (array $record): bool => $record['path'] === 'docs/guides/mcp' && $record['anchor'] === '');
    $article = $records->first(fn (array $record): bool => $record['path'] === 'help/getting-started/create-your-first-company' && $record['anchor'] === '');

    expect($guide)->not->toBeNull()
        ->and($guide['url'])->toBe(route('documentation.show', ['type' => 'mcp']))
        ->and($guide['crumb'])->toBe('Developers')
        ->and($article['url'])->toBe(route('help.show', ['category' => 'getting-started', 'slug' => 'create-your-first-company']))
        ->and($article['crumb'])->toBe('Getting started');

    $section = $records->first(fn (array $record): bool => $record['path'] === 'help/getting-started/create-your-first-company'
        && $record['section'] === "If you don't see the fields you expect");

    expect($section['url'])->toEndWith('#if-you-dont-see-the-fields-you-expect');
});

it('builds every help and developer url on the path its route serves', function (): void {
    $repository = app(DocsRepository::class);

    foreach ($repository->pages() as $page) {
        expect(DocUrl::page($page))->toBe($page->area === DocUrl::HELP
            ? route('help.show', ['category' => $page->category, 'slug' => $page->slug])
            : route('documentation.show', ['type' => $page->slug]));
    }

    foreach ($repository->categories() as $category) {
        expect(DocUrl::category($category))->toBe($category->area === DocUrl::HELP
            ? route('help.category', ['category' => Str::after($category->path, '/')])
            : route('documentation.index'));
    }

    expect(DocUrl::area(DocUrl::HELP))->toBe(route('help.index'))
        ->and(DocUrl::area(DocUrl::DOCS))->toBe(route('documentation.index'));
});

it('rebuilds the cached search index when the documentation public url changes', function (): void {
    config()->set('app.debug', false);

    config()->set('documentation.public_url', 'https://one.example.test');
    $first = $this->get('/help/search-index.json')->assertOk()->json('records.0.url');

    config()->set('documentation.public_url', 'https://two.example.test');
    $second = $this->get('/help/search-index.json')->assertOk()->json('records.0.url');

    expect($first)->toStartWith('https://one.example.test/')
        ->and($second)->toStartWith('https://two.example.test/');
});

it('titles every content page base-title-dash-brand, exactly once', function (): void {
    $brand = config('app.name');
    $offenders = [];

    foreach (app(DocsRepository::class)->pages() as $page) {
        $html = $this->get(DocUrl::page($page))->assertOk()->getContent();

        preg_match('/<title>(.*?)<\/title>/', $html, $match);

        $expected = "{$page->title} - {$brand}";

        if (($match[1] ?? null) !== $expected || substr_count($match[1] ?? '', " - {$brand}") !== 1) {
            $offenders[] = "{$page->path} -> ".($match[1] ?? '(no title)');
        }
    }

    expect($offenders)->toBe([]);
});

it('marks content pages as articles and the hubs as websites in open graph', function (): void {
    $article = $this->get('/help/getting-started/create-your-first-company')->assertOk()->getContent();
    $guide = $this->get('/developers/mcp')->assertOk()->getContent();
    $hub = $this->get('/help')->assertOk()->getContent();

    expect($article)->toContain('<meta property="og:type" content="article" />')
        ->and($guide)->toContain('<meta property="og:type" content="article" />')
        ->and($hub)->toContain('<meta property="og:type" content="website" />');
});

it('lazy-loads article images', function (): void {
    $html = $this->get('/help/records/company-records')->assertOk()->getContent();

    expect($html)->toContain('<img loading="lazy" decoding="async" src="/help-assets/records/company-records-1.png"');
});

it('gives the search index anchors that equal the real heading ids the renderer emits', function (): void {
    $fixturePath = storage_path('framework/testing/search-index-anchors-'.Str::random(8));

    File::ensureDirectoryExists("{$fixturePath}/help/anchors");
    File::put(
        "{$fixturePath}/help/anchors/duplicate-and-unicode-headings.md",
        <<<'MARKDOWN'
        ---
        title: Duplicate and unicode headings
        description: Exercises duplicate and non-ASCII heading anchors.
        order: 1
        ---

        Intro text above the first heading.

        ## Settings

        First settings section.

        ## Café Settings

        A non-ASCII heading -- must keep its Unicode letters, not transliterate them.

        ## Settings

        A second heading with the same text as the first, forcing the
        renderer to append a disambiguating suffix.
        MARKDOWN,
    );

    Config::set('documentation.content_path', $fixturePath);

    $repository = new DocsRepository;
    $page = $repository->find('help/anchors/duplicate-and-unicode-headings');

    expect($page)->not->toBeNull();

    $renderedIds = renderedHeadingIds(app(RenderDocMarkdown::class)($page->body));

    $indexAnchors = collect((new BuildSearchIndex($repository))()['records'])
        ->where('path', $page->path)
        ->pluck('anchor')
        ->reject(fn (string $anchor): bool => $anchor === '')
        ->values()
        ->all();

    File::deleteDirectory($fixturePath);

    expect($renderedIds)->toBe(['settings', 'café-settings', 'settings-1'])
        ->and($indexAnchors)->toBe($renderedIds);
});

it('gives sub-heading records anchors that equal the real heading ids the renderer emits', function (): void {
    $fixturePath = storage_path('framework/testing/search-index-subanchors-'.Str::random(8));

    File::ensureDirectoryExists("{$fixturePath}/help/anchors");
    File::put(
        "{$fixturePath}/help/anchors/nested-headings.md",
        <<<'MARKDOWN'
        ---
        title: Nested headings
        description: Exercises sub-heading anchors.
        order: 1
        ---

        Intro text above the first heading.

        ## Settings

        Lead-in for settings.

        ### Settings

        A sub-heading repeating its parent's text.

        #### Deep

        A level four heading between two sub-headings.

        ### Café

        A non-ASCII sub-heading.

        ## Settings

        A second top-level heading with the same text.
        MARKDOWN,
    );

    Config::set('documentation.content_path', $fixturePath);

    $repository = new DocsRepository;
    $page = $repository->find('help/anchors/nested-headings');

    $renderedIds = renderedHeadingIds(app(RenderDocMarkdown::class)($page->body));

    $records = collect((new BuildSearchIndex($repository))()['records'])->where('path', $page->path);

    File::deleteDirectory($fixturePath);

    expect($records->pluck('section')->all())->toBe(['Nested headings', 'Settings', 'Settings / Settings', 'Settings / Café', 'Settings'])
        ->and($records->pluck('anchor')->reject(fn (string $anchor): bool => $anchor === '')->values()->all())
        ->toBe(['settings', 'settings-1', 'café', 'settings-2'])
        ->and($renderedIds)->toBe(['settings', 'settings-1', 'deep', 'café', 'settings-2']);
});

it('points every real search record at an id the rendered page contains', function (): void {
    $repository = new DocsRepository;
    $renderer = app(RenderDocMarkdown::class);

    $records = collect((new BuildSearchIndex($repository))()['records'])->groupBy('path');
    $missing = [];

    foreach ($repository->pages() as $page) {
        $ids = renderedHeadingIds($renderer($page->body));

        foreach ($records->get($page->path, []) as $record) {
            if ($record['anchor'] !== '' && ! in_array($record['anchor'], $ids, true)) {
                $missing[] = "{$page->path}#{$record['anchor']}";
            }
        }
    }

    expect($missing)->toBe([]);
});

it('busts the cached search index on a front-matter-only title edit', function (): void {
    $bodyTemplate = <<<'MARKDOWN'
        ---
        title: %s
        description: Exercises the search-index cache signature.
        order: 1
        ---

        Same body both times, only the title changes.
        MARKDOWN;

    $original = storage_path('framework/testing/search-index-cache-original-'.Str::random(8));
    File::ensureDirectoryExists("{$original}/help/cache-guard");
    File::put("{$original}/help/cache-guard/page.md", sprintf($bodyTemplate, 'Original title'));

    $updated = storage_path('framework/testing/search-index-cache-updated-'.Str::random(8));
    File::ensureDirectoryExists("{$updated}/help/cache-guard");
    File::put("{$updated}/help/cache-guard/page.md", sprintf($bodyTemplate, 'Updated title'));

    Config::set('documentation.content_path', $original);
    $firstRecord = collect((new BuildSearchIndex(new DocsRepository))()['records'])
        ->firstWhere('path', 'help/cache-guard/page');

    Config::set('documentation.content_path', $updated);
    $secondRecord = collect((new BuildSearchIndex(new DocsRepository))()['records'])
        ->firstWhere('path', 'help/cache-guard/page');

    File::deleteDirectory($original);
    File::deleteDirectory($updated);

    expect($firstRecord['title'])->toBe('Original title')
        ->and($secondRecord['title'])->toBe('Updated title');
});

it('links the markdown variant and llms.txt from every docs page head', function (): void {
    $root = DocUrl::root();

    $pages = [
        '/help' => "{$root}/help/llms.txt",
        '/help/getting-started' => "{$root}/help/getting-started.md",
        '/help/getting-started/create-your-first-company' => "{$root}/help/getting-started/create-your-first-company.md",
        '/de/help/getting-started/create-your-first-company' => "{$root}/de/help/getting-started/create-your-first-company.md",
        '/developers' => "{$root}/developers/llms.txt",
        '/developers/mcp' => "{$root}/developers/mcp.md",
    ];

    foreach ($pages as $url => $markdown) {
        $head = Str::before($this->get($url)->assertOk()->getContent(), '</head>');

        expect($head)
            ->toContain("<link rel=\"alternate\" type=\"text/markdown\" href=\"{$markdown}\">")
            ->toContain("<link rel=\"alternate\" type=\"text/plain\" title=\"llms.txt\" href=\"{$root}/llms.txt\">");
    }
});

it('puts the article before the sidebar navigation in the html source', function (): void {
    foreach (['/help/getting-started/create-your-first-company', '/developers/mcp'] as $url) {
        $html = $this->get($url)->assertOk()->getContent();
        $article = strpos($html, 'id="documentation-content"');
        $sidebar = strpos($html, 'aria-label="Documentation navigation"');

        expect($article)->toBeInt()
            ->and($sidebar)->toBeInt()
            ->and($article)->toBeLessThan($sidebar);
    }
});

it('opens every docs page with a hidden sentence linking its area llms.txt', function (): void {
    $root = DocUrl::root();

    $pages = [
        '/help' => "{$root}/help/llms.txt",
        '/help/getting-started' => "{$root}/help/llms.txt",
        '/de/help/getting-started/create-your-first-company' => "{$root}/help/llms.txt",
        '/developers' => "{$root}/developers/llms.txt",
        '/developers/mcp' => "{$root}/developers/llms.txt",
    ];

    foreach ($pages as $url => $index) {
        $html = $this->get($url)->assertOk()->getContent();

        expect($html)->toMatch('#<p class="sr-only">[^<]*<a href="'.preg_quote($index, '#').'">#');
    }

    expect($this->get('/developers/mcp')->getContent())
        ->toMatch('#<article id="documentation-content"[^>]*>\s*<p class="sr-only">#');
});
