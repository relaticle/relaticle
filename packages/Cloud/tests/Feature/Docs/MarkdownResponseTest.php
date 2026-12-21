<?php

declare(strict_types=1);

use App\Support\DetectsPublicMarkdownRequest;
use App\Support\Locales;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Relaticle\Cloud\Docs\Http\Controllers\DocumentationController;
use Relaticle\Cloud\Docs\Http\Controllers\HelpController;
use Relaticle\Cloud\Docs\Support\DocResponder;
use Relaticle\Cloud\Docs\Support\LlmsTxt;
use Relaticle\Cloud\Marketing\Http\Controllers\ComparisonController;
use Relaticle\Cloud\Marketing\Http\Controllers\HomeController;
use Relaticle\Cloud\Marketing\Http\Middleware\AddVaryAcceptHeader;
use Relaticle\Cloud\Marketing\Http\Middleware\CanonicalizeMarkdownResponse;
use Relaticle\Cloud\Marketing\Support\LocalizedUrl;
use Relaticle\Documentation\Support\DocMarkdown;
use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;
use Relaticle\Ink\Models\Post;

mutates(DocumentationController::class, HelpController::class, DocResponder::class, DocMarkdown::class, HomeController::class, ComparisonController::class, AddVaryAcceptHeader::class, CanonicalizeMarkdownResponse::class, LocalizedUrl::class, DetectsPublicMarkdownRequest::class);

it('serves every page as markdown from its source', function (string $locale): void {
    $pages = app(DocsRepository::class)->pages($locale);

    expect($pages)->not->toBeEmpty();

    $pages->each(function (DocPage $page) use ($locale): void {
        $path = (string) parse_url(Locales::within($locale, fn (): string => DocUrl::markdown($page)), PHP_URL_PATH);

        $markdown = $this->get($path)
            ->assertOk()
            ->assertHeader('content-type', 'text/markdown; charset=UTF-8')
            ->getContent();

        expect($markdown)->toStartWith('> Documentation index: '.DocUrl::root().'/')
            ->and($markdown)->toContain("\n# {$page->title}\n")
            ->and($markdown)->not->toContain('{{ fact:')
            ->and($markdown)->not->toContain(':::')
            ->and($markdown)->not->toContain('](/')
            ->and($markdown)->not->toContain('](</')
            ->and($markdown)->not->toMatch('/^ {0,3}\[[^\]]+\]:[ \t]*<?\//m');
    });
})->with(['en', 'de', 'es', 'fr', 'it']);

it('writes directives in plain form, rewrites every link form outside code and omits a missing update date', function (): void {
    $root = storage_path('framework/testing/doc-markdown-'.Str::random(8));
    $this->beforeApplicationDestroyed(fn (): bool => File::deleteDirectory($root));
    File::ensureDirectoryExists("{$root}/help/fixture");
    File::put("{$root}/help/fixture/_index.md", "---\ntitle: Fixture\ndescription: A fixture category.\norder: 1\n---\n");
    File::put("{$root}/help/fixture/page.md", implode("\n", [
        '---', 'title: Fixture page', 'description: A fixture page.', 'order: 1', '---', '',
        ':::note', 'Read [the guide](/help/fixture).', ':::', '',
        '```text', '[kept](/help/fixture)', '```', '',
        'See [pricing](/pricing) and `[inline](/help)`.', '',
        'Open [the reference][guide] or [the plans](</pricing>).', '',
        '[guide]: /help/fixture "Guide"', '',
    ]));
    config()->set('documentation.content_path', $root);
    config()->set('documentation.cache.enabled', false);
    app()->forgetInstance(DocsRepository::class);

    $site = DocUrl::root();

    expect($this->get('/help/fixture/page.md')->assertOk()->getContent())->toBe(implode("\n", [
        "> Documentation index: {$site}/help/llms.txt",
        '> Docs MCP server: '.url('/docs-mcp'), '',
        '# Fixture page', '',
        'A fixture page.', '',
        "> **Note:** Read [the guide]({$site}/help/fixture).", '',
        '```text', '[kept](/help/fixture)', '```', '',
        "See [pricing]({$site}/pricing) and `[inline](/help)`.", '',
        "Open [the reference][guide] or [the plans](<{$site}/pricing>).", '',
        "[guide]: {$site}/help/fixture \"Guide\"", '',
    ]));
});

it('points every markdown page at the area index and the docs mcp server', function (string $path, string $area): void {
    $lines = explode("\n", (string) $this->get($path, ['Accept' => 'text/markdown'])->assertOk()->getContent());

    expect(array_slice($lines, 0, 3))->toBe([
        '> Documentation index: '.DocUrl::llmsTxt($area),
        '> Docs MCP server: '.url('/docs-mcp'),
        '',
    ]);
})->with([
    'help article' => ['/help/getting-started/create-your-first-company', 'help'],
    'german help article' => ['/de/help/getting-started/create-your-first-company', 'help'],
    'developer page' => ['/developers/mcp/laravel-agent-kit', 'docs'],
    'api reference' => ['/developers/api', 'docs'],
]);

it('states the update date in iso form in every locale', function (string $locale): void {
    $page = app(DocsRepository::class)->find('help/getting-started/import-your-existing-data', $locale);
    $path = (string) parse_url(Locales::within($locale, fn (): string => DocUrl::markdown($page)), PHP_URL_PATH);

    expect($page->updated)->not->toBeNull()
        ->and($this->get($path)->assertOk()->getContent())
        ->toContain("\n\n{$page->description}\n\nUpdated: {$page->updated->format('Y-m-d')}\n\n");
})->with(['en', 'de']);

it('serves html when markdown responses are switched off', function (): void {
    foreach ([false, '0'] as $switchedOff) {
        config()->set('markdown-response.enabled', $switchedOff);

        $this->get('/help/getting-started/import-your-existing-data', ['Accept' => 'text/markdown'])
            ->assertOk()
            ->assertHeader('content-type', 'text/html; charset=UTF-8')
            ->assertHeaderMissing('Link');
    }
});

it('sends the same content signal as a marketing page', function (): void {
    $marketing = $this->get('/compare/relaticle-vs-twenty', ['Accept' => 'text/markdown'])->assertOk()->headers->get('Content-Signal');
    $docs = $this->get('/help/getting-started/import-your-existing-data.md')->assertOk()->headers->get('Content-Signal');

    expect($marketing)->not->toBeEmpty()
        ->and($docs)->toBe($marketing);
});

it('keeps html for a wire:navigate fetch', function (): void {
    $this->get('/help/getting-started/import-your-existing-data', [
        'Accept' => '*/*',
        'X-Livewire-Navigate' => '1',
        'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 15_0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
    ])
        ->assertOk()
        ->assertHeader('content-type', 'text/html; charset=UTF-8');
});

it('localizes links to docs pages and leaves other links unprefixed', function (): void {
    $markdown = $this->get('/de/developers/rest-api.md')->assertOk()->getContent();

    expect($markdown)->toContain('](https://jsonapi.org/)')
        ->and($markdown)->toContain('('.DocUrl::root().'/developers/api)')
        ->and($markdown)->toContain('('.DocUrl::root().'/de/developers/mcp)')
        ->and($markdown)->not->toContain('/de/de/');
});

it('answers the md suffix, the accept header and an ai crawler with the same body', function (): void {
    $url = '/help/getting-started/import-your-existing-data';

    $suffix = $this->get("{$url}.md")->assertOk()->getContent();
    $accept = $this->get($url, ['Accept' => 'text/markdown'])->assertOk()->getContent();
    $crawler = $this->get($url, ['Accept' => '*/*', 'User-Agent' => 'Mozilla/5.0 (compatible; ClaudeBot/1.0)'])->assertOk()->getContent();

    expect($suffix)->toContain('# Import your existing data')
        ->and($accept)->toBe($suffix)
        ->and($crawler)->toBe($suffix);
});

it('keeps html for a browser', function (): void {
    $this->get('/help/getting-started/import-your-existing-data')
        ->assertOk()
        ->assertHeader('content-type', 'text/html; charset=UTF-8')
        ->assertHeaderMissing('Link');
});

it('serves the full body to a GET after a HEAD', function (): void {
    $url = '/help/getting-started/import-your-existing-data';

    $this->call('HEAD', $url, [], [], [], ['HTTP_ACCEPT' => 'text/markdown'])
        ->assertOk()
        ->assertHeader('content-type', 'text/markdown; charset=UTF-8');

    $body = $this->get($url, ['Accept' => 'text/markdown'])->assertOk()->getContent();

    expect(strlen($body))->toBeGreaterThan(200)
        ->and($body)->toContain('# Import your existing data');
});

it('points markdown at its html page as canonical', function (): void {
    $this->get('/de/help/getting-started/import-your-existing-data.md')
        ->assertOk()
        ->assertHeader('Link', '<'.url('/de/help/getting-started/import-your-existing-data').'>; rel="canonical"')
        ->assertHeader('Vary', 'Accept');
});

it('serves a category and both hubs as markdown', function (): void {
    $docs = app(DocsRepository::class);
    $category = $docs->findCategory('help/getting-started');
    $markdown = $this->get('/help/getting-started.md')->assertOk()->getContent();

    expect($markdown)->toStartWith('> Documentation index: '.DocUrl::root()."/help/llms.txt\n> Docs MCP server: ".url('/docs-mcp')."\n\n# {$category->title}\n\n{$category->description}\n");

    foreach ($docs->pagesIn('help/getting-started') as $page) {
        expect($markdown)->toContain("- [{$page->title}](".DocUrl::page($page)."): {$page->description}");
    }

    $help = $this->get('/help.md')->assertOk()->assertHeader('content-type', 'text/markdown; charset=UTF-8')->getContent();
    $developers = $this->get('/developers', ['Accept' => 'text/markdown'])->assertOk()->getContent();

    expect($help)->toBe(app(LlmsTxt::class)->help())
        ->and($developers)->toBe(app(LlmsTxt::class)->developers());
});

it('gives a missing help page the markdown 404 with the closest pages', function (): void {
    $this->get('/help/getting-started/create-your-frist-company', ['Accept' => 'text/markdown'])
        ->assertNotFound()
        ->assertHeader('content-type', 'text/markdown; charset=UTF-8')
        ->assertSee('## Closest pages', false);
});

it('serves the full markdown body to a get that follows a head request for the same page', function (): void {
    $this->call('HEAD', '/developers/self-hosting', server: ['HTTP_ACCEPT' => 'text/markdown'])->assertOk();

    $markdown = $this->get('/developers/self-hosting', ['Accept' => 'text/markdown'])
        ->assertOk()
        ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
        ->getContent();

    expect($markdown)->toContain('## Quick start')
        ->and($markdown)->toContain('## Reverse proxy and SSL');
});

it('serves the homepage as markdown without nav chrome or alpine fragments', function (): void {
    Http::fake([
        'api.github.com/*' => Http::response(['stargazers_count' => 42], 200),
    ]);

    $markdown = $this->get('/', ['Accept' => 'text/markdown'])
        ->assertOk()
        ->getContent();

    expect($markdown)->not->toContain('mobileMenu')
        ->and($markdown)->not->toContain('Skip to main content')
        ->and(substr_count($markdown, 'Pricing'))->toBeLessThanOrEqual(1);
});

it('decodes html entities instead of leaking double-escaped ampersands', function (): void {
    Http::fake([
        'api.github.com/*' => Http::response(['stargazers_count' => 42], 200),
    ]);

    $markdown = $this->get('/press', ['Accept' => 'text/markdown'])
        ->assertOk()
        ->getContent();

    expect($markdown)->toContain('Press & brand resources')
        ->and($markdown)->not->toContain('Press &amp; brand resources');
});

it('declares Vary: Accept on both variants of a content-negotiated route', function (): void {
    $htmlVary = $this->get('/compare/relaticle-vs-twenty')
        ->assertOk()
        ->headers->get('Vary', '');

    $markdownVary = $this->get('/compare/relaticle-vs-twenty', ['Accept' => 'text/markdown'])
        ->assertOk()
        ->headers->get('Vary', '');

    expect($htmlVary)->toContain('Accept')
        ->and($markdownVary)->toContain('Accept');
});

it('lets ai crawlers index a public page and names its html url as canonical', function (string $path, string $canonical): void {
    Http::fake(['api.github.com/*' => Http::response(['stargazers_count' => 42], 200)]);
    Post::factory()->published()->count(config('ink.per_page') + 1)->create();
    Post::factory()->published()->create(['slug' => 'crawled-post']);

    foreach (['fresh', 'cached'] as $reply) {
        $this->get($path, ['Accept' => '*/*', 'User-Agent' => 'Mozilla/5.0 (compatible; GPTBot/1.2)'])
            ->assertOk()
            ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
            ->assertHeaderMissing('X-Robots-Tag')
            ->assertHeader('Link', '<'.url($canonical).'>; rel="canonical"');
    }
})->with([
    'homepage' => ['/', '/'],
    'pricing with tracking' => ['/pricing?utm_source=ai&page=2', '/pricing'],
    'md suffix' => ['/pricing.md', '/pricing'],
    'german alternative' => ['/de/alternatives/attio', '/de/alternatives/attio'],
    'blog post' => ['/blog/crawled-post', '/blog/crawled-post'],
    'second blog page' => ['/blog?page=2&utm_source=ai', '/blog?page=2'],
]);

it('keeps blog search results out of search in markdown', function (): void {
    foreach (['fresh', 'cached'] as $reply) {
        $this->get('/blog?q=laravel', ['User-Agent' => 'Mozilla/5.0 (compatible; GPTBot/1.2)'])
            ->assertOk()
            ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
            ->assertHeader('X-Robots-Tag', 'noindex');
    }
});
