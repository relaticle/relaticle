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
use Relaticle\Documentation\Support\DocMarkdown;
use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;

mutates(DocumentationController::class, HelpController::class, DocResponder::class, DocMarkdown::class, HomeController::class, ComparisonController::class, AddVaryAcceptHeader::class, DetectsPublicMarkdownRequest::class);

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
            ->and($markdown)->not->toContain('](/');
    });
})->with(['en', 'de', 'es', 'fr']);

it('writes directives in plain form and leaves links inside code alone', function (): void {
    $root = storage_path('framework/testing/doc-markdown-'.Str::random(8));
    $this->beforeApplicationDestroyed(fn (): bool => File::deleteDirectory($root));
    File::ensureDirectoryExists("{$root}/help/fixture");
    File::put("{$root}/help/fixture/_index.md", "---\ntitle: Fixture\ndescription: A fixture category.\norder: 1\n---\n");
    File::put("{$root}/help/fixture/page.md", implode("\n", [
        '---', 'title: Fixture page', 'description: A fixture page.', 'order: 1', '---', '',
        ':::note', 'Read [the guide](/help/fixture).', ':::', '',
        '```text', '[kept](/help/fixture)', '```', '',
        'See [pricing](/pricing) and `[inline](/help)`.', '',
    ]));
    config()->set('documentation.content_path', $root);
    config()->set('documentation.cache.enabled', false);
    app()->forgetInstance(DocsRepository::class);

    $site = DocUrl::root();

    expect($this->get('/help/fixture/page.md')->assertOk()->getContent())->toBe(implode("\n", [
        "> Documentation index: {$site}/help/llms.txt", '',
        '# Fixture page', '',
        'A fixture page.', '',
        "> **Note:** Read [the guide]({$site}/help/fixture).", '',
        '```text', '[kept](/help/fixture)', '```', '',
        "See [pricing]({$site}/pricing) and `[inline](/help)`.", '',
    ]));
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

    expect($markdown)->toStartWith('> Documentation index: '.DocUrl::root()."/help/llms.txt\n\n# {$category->title}\n\n{$category->description}\n");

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

    expect($markdown)->toContain('Quick Start')
        ->and($markdown)->toContain('Reverse Proxy and SSL');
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
