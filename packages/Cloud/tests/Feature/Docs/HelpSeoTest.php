<?php

declare(strict_types=1);

use GuzzleHttp\HandlerStack;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Relaticle\Cloud\Docs\Http\Controllers\HelpController;
use Relaticle\Cloud\Docs\Support\DocAlternates;
use Relaticle\Cloud\Docs\Support\DocsJsonLd;
use Relaticle\Cloud\Docs\Support\RenderDocMarkdown;
use Relaticle\Documentation\Support\BuildSearchIndex;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;
use Relaticle\Documentation\Support\HeadingAnchors;
use Spatie\Crawler\Faking\FakeHandler;

mutates(HelpController::class, DocsJsonLd::class, BuildSearchIndex::class, HeadingAnchors::class, DocUrl::class, DocAlternates::class);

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

    $guide = $records->first(fn (array $record): bool => $record['path'] === 'docs/mcp/overview' && $record['anchor'] === '');
    $agentKit = $records->first(fn (array $record): bool => $record['path'] === 'docs/mcp/laravel-agent-kit' && $record['anchor'] === '');
    $mcp = app(DocsRepository::class)->findCategory('docs/mcp');
    $article = $records->first(fn (array $record): bool => $record['path'] === 'help/getting-started/create-your-first-company' && $record['anchor'] === '');

    expect($guide)->not->toBeNull()
        ->and($guide['url'])->toBe(route('documentation.show', ['category' => 'mcp']))
        ->and($guide['crumb'])->toBe($mcp->title)
        ->and($agentKit['url'])->toBe(route('documentation.page', ['category' => 'mcp', 'slug' => 'laravel-agent-kit']))
        ->and($agentKit['crumb'])->toBe($mcp->title)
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
            : ($page->slug === DocUrl::OVERVIEW
                ? route('documentation.show', ['category' => $page->category])
                : route('documentation.page', ['category' => $page->category, 'slug' => $page->slug])));
    }

    foreach ($repository->categories() as $category) {
        expect(DocUrl::category($category))->toBe($category->area === DocUrl::HELP
            ? route('help.category', ['category' => Str::after($category->path, '/')])
            : route('documentation.show', ['category' => Str::after($category->path, '/')]));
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
        '/help' => "{$root}/help.md",
        '/de/help' => "{$root}/de/help.md",
        '/help/getting-started' => "{$root}/help/getting-started.md",
        '/help/getting-started/create-your-first-company' => "{$root}/help/getting-started/create-your-first-company.md",
        '/de/help/getting-started/create-your-first-company' => "{$root}/de/help/getting-started/create-your-first-company.md",
        '/developers' => "{$root}/developers.md",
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
        $main = strpos($html, '<main');
        $sidebar = strpos($html, '<aside');

        expect($main)->toBeInt()
            ->and($sidebar)->toBeInt()
            ->and($main)->toBeLessThan($sidebar);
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

        expect($html)->toMatch('#<p class="sr-only">[^<]*<a href="'.preg_quote($index, '#').'" tabindex="-1">#');
    }

    expect($this->get('/developers/mcp')->getContent())
        ->toMatch('#<article id="documentation-content"[^>]*>\s*<p class="sr-only">#');
});

function writeTranslatedHelp(string $root): void
{
    File::ensureDirectoryExists("{$root}/help/open");
    File::ensureDirectoryExists("{$root}/de/help/open");
    File::put("{$root}/help/open/_index.md", "---\ntitle: Open\ndescription: An open category.\norder: 1\n---\n\nBody.\n");
    File::put("{$root}/help/open/outside.md", "---\ntitle: Outside\ndescription: An English page.\norder: 1\n---\n\nEnglish text.\n");
    File::put("{$root}/de/help/open/_index.md", "---\ntitle: Offen\ndescription: Eine offene Kategorie.\norder: 1\n---\n\nInhalt.\n");
    File::put("{$root}/de/help/open/outside.md", "---\ntitle: Draussen\ndescription: Eine deutsche Seite.\norder: 1\n---\n\nDeutscher Text.\n");

    Config::set('documentation.content_path', $root);
    Config::set('documentation.cache.enabled', false);
    Artisan::call('docs:stamp-translations');
    app()->forgetInstance(DocsRepository::class);
}

it('serves english with noindex when the english body changed after translation', function (): void {
    $root = storage_path('framework/testing/stale-translation-'.Str::random(8));
    $this->beforeApplicationDestroyed(fn (): bool => File::deleteDirectory($root));
    writeTranslatedHelp($root);
    File::put("{$root}/help/open/outside.md", "---\ntitle: Outside\ndescription: An English page.\norder: 1\n---\n\nRewritten English text.\n");
    app()->forgetInstance(DocsRepository::class);
    $notice = __('cloud::docs.stale_translation', [], 'de');

    $html = $this->get('/de/help/open/outside')->assertOk()
        ->assertSee('Rewritten English text.', false)
        ->assertDontSee('Deutscher Text.', false)
        ->assertSee('<meta name="robots" content="noindex, follow">', false)
        ->assertSee($notice, false)
        ->getContent();

    expect($html)->toContain('<html lang="de">')
        ->toMatch('#<article id="documentation-content"\s+lang="en"#')
        ->toMatch('#<h1\s+lang="en"[^>]*>\s*Outside\s*</h1>#')
        ->and(Str::before($html, $notice))->not->toMatch('#\slang="en"#');

    $category = $this->get('/de/help/open')->assertOk()
        ->assertSee('Inhalt.', false)
        ->assertDontSee('<meta name="robots"', false)
        ->assertDontSee($notice, false)
        ->getContent();

    expect($category)->not->toMatch('#lang="en"\s+class="(min-w-0|prose-docs mt-8)"#');

    $markdown = $this->get('/de/help/open/outside.md')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow');

    expect($markdown->getContent())
        ->toContain('Rewritten English text.')
        ->not->toContain('Deutscher Text.');

    $this->get('/de/help/open.md')->assertOk()->assertHeaderMissing('X-Robots-Tag');
});

it('rates the body the reader sees in its own locale', function (string $englishBody, string $locale): void {
    $root = storage_path('framework/testing/stale-translation-'.Str::random(8));
    $this->beforeApplicationDestroyed(fn (): bool => File::deleteDirectory($root));
    writeTranslatedHelp($root);
    File::put("{$root}/help/open/outside.md", "---\ntitle: Outside\ndescription: An English page.\norder: 1\n---\n\n{$englishBody}\n");
    app()->forgetInstance(DocsRepository::class);

    $this->get('/de/help/open/outside')->assertOk()
        ->assertSee("<input type=\"hidden\" name=\"locale\" value=\"{$locale}\">", false);
})->with([
    'fresh translation' => ['English text.', 'de'],
    'stale translation' => ['Rewritten English text.', 'en'],
]);

it('serves an english category with noindex when the english category body changed after translation', function (): void {
    $root = storage_path('framework/testing/stale-translation-'.Str::random(8));
    $this->beforeApplicationDestroyed(fn (): bool => File::deleteDirectory($root));
    writeTranslatedHelp($root);
    File::put("{$root}/help/open/_index.md", "---\ntitle: Open\ndescription: An open category.\norder: 1\n---\n\nRewritten English category.\n");
    app()->forgetInstance(DocsRepository::class);
    $notice = __('cloud::docs.stale_translation', [], 'de');

    $html = $this->get('/de/help/open')->assertOk()
        ->assertSee('Rewritten English category.', false)
        ->assertDontSee('Inhalt.', false)
        ->assertSee('<meta name="robots" content="noindex, follow">', false)
        ->assertSee($notice, false)
        ->assertSee('Draussen', false)
        ->getContent();

    expect($html)->toContain('<html lang="de">')
        ->toMatch('#<div\s+lang="en"\s+class="prose-docs mt-8"><p>Rewritten English category.</p>#')
        ->toMatch('#<div\s+lang="en"\s+class="min-w-0">\s*<h1[^>]*>\s*Open\s*</h1>#')
        ->and(Str::before($html, $notice))->not->toMatch('#\slang="en"#');

    $this->get('/de/help/open.md')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow');
});

it('drops a stale translation from hreflang and the sitemap', function (): void {
    $root = storage_path('framework/testing/stale-translation-'.Str::random(8));
    $this->beforeApplicationDestroyed(fn (): bool => File::deleteDirectory($root));
    writeTranslatedHelp($root);
    File::put("{$root}/help/open/outside.md", "---\ntitle: Outside\ndescription: An English page.\norder: 1\n---\n\nRewritten English text.\n");
    app()->forgetInstance(DocsRepository::class);
    config(['sitemap.guzzle_options.handler' => HandlerStack::create(new FakeHandler([config('app.url') => '<html><body></body></html>']))]);
    Storage::fake('public');

    $page = Str::before($this->get('/help/open/outside')->assertOk()->getContent(), '</head>');
    $category = Str::before($this->get('/help/open')->assertOk()->getContent(), '</head>');

    expect($page)->not->toContain('hreflang="de"')
        ->toContain('hreflang="en" href="'.route('help.show', ['category' => 'open', 'slug' => 'outside']).'"')
        ->toContain('hreflang="x-default"')
        ->toContain('hreflang="es"')
        ->and($category)->toContain('hreflang="de" href="'.route('de.help.category', ['category' => 'open']).'"');

    $this->artisan('app:generate-sitemap')->assertSuccessful();

    expect(Storage::disk('public')->get('sitemap.xml'))
        ->toContain('<loc>'.route('help.show', ['category' => 'open', 'slug' => 'outside']).'</loc>')
        ->toContain('<loc>'.route('de.help.category', ['category' => 'open']).'</loc>')
        ->not->toContain(route('de.help.show', ['category' => 'open', 'slug' => 'outside']));
});
