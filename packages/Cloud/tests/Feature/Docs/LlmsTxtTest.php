<?php

declare(strict_types=1);

use App\Enums\WorkspaceCapability;
use App\Features\EmailIntegration;
use GuzzleHttp\HandlerStack;
use Illuminate\Support\Facades\Storage;
use Laravel\Pennant\Feature;
use Relaticle\Cloud\Docs\Http\Controllers\LlmsTxtController;
use Relaticle\Cloud\Docs\Support\LlmsTxt;
use Relaticle\Documentation\Facts\DocFacts;
use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;
use Relaticle\Ink\Models\Post;
use Spatie\Crawler\Faking\FakeHandler;

mutates(LlmsTxt::class, LlmsTxtController::class);

it('serves an llms.txt indexing the product, comparisons and company', function (): void {
    $response = $this->get('/llms.txt')
        ->assertOk()
        ->assertHeader('content-type', 'text/plain; charset=UTF-8');

    $body = $response->getContent();

    expect($body)->toContain('Help center')
        ->and($body)->toContain('Documentation')
        ->and($body)->toContain('/compare/relaticle-vs-twenty')
        ->and($body)->toContain('/compare/relaticle-vs-espocrm')
        ->and($body)->toContain('/alternatives/attio')
        ->and($body)->toContain('/alternatives/hubspot')
        ->and($body)->toContain('/press');
});

it('tells agents when to use Relaticle and where the machine-readable surfaces are', function (): void {
    $body = $this->get('/llms.txt')->assertOk()->getContent();
    $developers = $this->get('/developers/llms.txt')->assertOk()->getContent();

    expect($body)->toContain('## When to use Relaticle')
        ->and($body)->toContain('Not a fit:')
        ->and($body)->toContain(url()->getApiUrl('v1'))
        ->and($body)->toContain(url()->getMcpUrl())
        ->and($developers)->toContain(route('openapi.json'))
        ->and($developers)->toContain(url()->getMcpUrl());

    foreach (WorkspaceCapability::tokenPermissions(WorkspaceCapability::forOwner()) as $ability) {
        expect($body)->toMatch('/\(abilities: [^)]*\b'.preg_quote($ability, '/').'\b[^)]*\)/');
    }
});

it('lists the product pages in llms.txt', function (): void {
    $body = $this->get('/llms.txt')->assertOk()->getContent();

    expect($body)->toContain(route('ai'))
        ->and($body)->toContain(route('selfHosted'))
        ->and($body)->toContain(route('assistants.claude'))
        ->and($body)->toContain(route('assistants.chatgpt'))
        ->and($body)->toContain(route('security'))
        ->and($body)->toContain(config('chat.assistant_name'));
});

it('caps the blog section of llms.txt instead of listing every post ever published', function (): void {
    Post::factory()->count(55)->published()->create();

    $body = $this->get('/llms.txt')->assertOk()->getContent();

    $blogLinks = preg_match_all('#\- \[[^\]]*\]\('.preg_quote(route('blog.index'), '#').'/[^)]+\)#', (string) $body);

    expect($blogLinks)->toBeLessThanOrEqual(50)
        ->and($blogLinks)->toBeGreaterThan(0);
});

it('names each assistant in llms.txt with its own summary', function (): void {
    $body = $this->get('/llms.txt')->assertOk()->getContent();

    expect($body)->toContain('- [Relaticle for Claude]('.route('assistants.claude').'): Connect Claude to the CRM with OAuth')
        ->and($body)->toContain('- [Relaticle for ChatGPT]('.route('assistants.chatgpt').'): Install the Relaticle plugin in ChatGPT');
});

it('no longer calls email a poor fit while the email integration is on', function (): void {
    Feature::define(EmailIntegration::class, true);
    Feature::purge(EmailIntegration::class);

    $body = $this->get('/llms.txt')->assertOk()->getContent();

    expect($body)->not->toContain('Not a fit: sending email')
        ->and($body)->not->toContain('{{ fact:')
        ->and($body)->toContain('- '.app(DocFacts::class)->expand('{{ fact:mcp.email }}')."\n");
});

it('links both area indexes from the root', function (): void {
    $body = $this->get('/llms.txt')->assertOk()->getContent();
    $anyHelpPage = app(DocsRepository::class)->pages('en')->first(fn (DocPage $page): bool => $page->area === DocUrl::HELP);

    expect($body)->toContain('('.DocUrl::area(DocUrl::HELP).'/llms.txt)')
        ->and($body)->toContain('('.DocUrl::area(DocUrl::DOCS).'/llms.txt)')
        ->and($body)->not->toContain('('.DocUrl::page($anyHelpPage).')');

    foreach (['/help/llms.txt', '/developers/llms.txt'] as $path) {
        $lines = explode("\n", (string) $this->get($path)
            ->assertOk()
            ->assertHeader('content-type', 'text/plain; charset=UTF-8')
            ->getContent());

        expect($lines[0])->toStartWith('# ')
            ->and($lines[2])->toStartWith('> ');
    }
});

it('lists the docs mcp server in the developer llms.txt', function (): void {
    $link = '('.url('/docs-mcp').')';

    expect($this->get('/developers/llms.txt')->assertOk()->getContent())->toContain($link)
        ->and($this->get('/llms.txt')->assertOk()->getContent())->toContain($link)
        ->and($this->get('/help/llms.txt')->assertOk()->getContent())->not->toContain($link);
});

it('lists every help page in /help/llms.txt and every developer page in /developers/llms.txt', function (): void {
    withHostedBilling();
    app()->forgetInstance(DocsRepository::class);

    $pages = app(DocsRepository::class)->pages('en');
    $help = (string) $this->get('/help/llms.txt')->assertOk()->getContent();
    $developers = (string) $this->get('/developers/llms.txt')->assertOk()->getContent();

    expect($pages->keys())->toContain('help/workspace/billing-and-plans');

    foreach ($pages as $page) {
        $link = '('.DocUrl::markdown($page).')';

        expect($page->area === DocUrl::HELP ? $help : $developers)->toContain($link)
            ->and($page->area === DocUrl::HELP ? $developers : $help)->not->toContain($link);
    }
});

it('covers every docs url in the sitemap', function (): void {
    config([
        'sitemap.guzzle_options.handler' => HandlerStack::create(new FakeHandler([config('app.url') => '<html><body></body></html>'])),
        'documentation.public_url' => url('/'),
    ]);
    Storage::fake('public');

    $this->artisan('app:generate-sitemap')->assertSuccessful();

    preg_match_all('#<loc>([^<]+)</loc>#', (string) Storage::disk('public')->get('sitemap.xml'), $locations);

    $docsUrls = collect($locations[1])
        ->map(fn (string $url): string => html_entity_decode($url))
        ->filter(fn (string $url): bool => preg_match('#^/(help|developers)(/|$)#', (string) parse_url($url, PHP_URL_PATH)) === 1)
        ->values();

    $indexes = $this->get('/help/llms.txt')->getContent().$this->get('/developers/llms.txt')->getContent();

    expect($docsUrls)->not->toBeEmpty();

    foreach ($docsUrls as $url) {
        expect($indexes)->toContain('('.$url.'.md)');
    }
});

it('groups the developer index by category and lists each page at its two-level url', function (): void {
    $developers = (string) $this->get('/developers/llms.txt')->assertOk()->getContent();
    $repository = app(DocsRepository::class);

    foreach (['docs/self-hosting', 'docs/rest-api', 'docs/mcp', 'docs/contributing'] as $path) {
        expect($developers)->toContain("\n## ".$repository->findCategory($path, 'en')->title."\n");
    }

    expect($developers)->toContain('('.DocUrl::area(DocUrl::DOCS).'/mcp/laravel-agent-kit.md)')
        ->and($developers)->toContain('('.DocUrl::area(DocUrl::DOCS).'/mcp.md)')
        ->and($developers)->not->toContain('/developers/laravel-agent-kit.md)')
        ->and($developers)->not->toContain('/overview.md)');
});
