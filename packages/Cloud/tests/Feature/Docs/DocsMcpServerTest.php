<?php

declare(strict_types=1);

use App\Features\Billing;
use App\Support\Locales;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider;
use Illuminate\Foundation\Testing\CachedState;
use Laravel\Pennant\Feature;
use Relaticle\Cloud\Docs\Mcp\DocsServer;
use Relaticle\Cloud\Docs\Mcp\Resources\DocPageResource;
use Relaticle\Cloud\Docs\Mcp\Tools\ListPagesTool;
use Relaticle\Cloud\Docs\Mcp\Tools\ReadPageTool;
use Relaticle\Cloud\Docs\Mcp\Tools\SearchDocsTool;
use Relaticle\Cloud\Docs\Queries\DocMarkdownQuery;
use Relaticle\Documentation\Queries\DocsSearchQuery;
use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;

mutates(DocsServer::class, SearchDocsTool::class, ReadPageTool::class, ListPagesTool::class, DocPageResource::class, DocMarkdownQuery::class);

/** @return list<array{title: string, description: string, url: string, path: string}> */
function docsMcpListing(string $locale, ?string $area = null): array
{
    return Locales::within($locale, fn (): array => resolve(DocsRepository::class)->pages($locale)
        ->filter(fn (DocPage $page): bool => $area === null || $page->area === $area)
        ->map(fn (DocPage $page): array => [
            'title' => $page->title,
            'description' => $page->description,
            'url' => DocUrl::page($page),
            'path' => $page->path,
        ])
        ->values()
        ->all());
}

/** @return array{jsonrpc: string, id: int, method: string, params?: array<string, mixed>} */
function docsMcpMessage(string $method, ?array $params = null): array
{
    return array_filter(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], fn (mixed $value): bool => $value !== null);
}

it('searches the docs', function (): void {
    $results = resolve(DocsSearchQuery::class)->search('rate limits', 2, 'de');

    expect($results)->not->toBeEmpty();

    DocsServer::tool(SearchDocsTool::class, ['query' => 'rate limits', 'limit' => 2, 'locale' => 'de'])
        ->assertOk()
        ->assertStructuredContent(['results' => $results]);

    DocsServer::tool(SearchDocsTool::class, ['query' => 'rate limits', 'locale' => 'xx'])
        ->assertHasErrors(['locale']);
});

it('reads a page by content path and by url in a locale', function (string $path, string $locale, string $markdownUrl): void {
    $markdown = (string) $this->get($markdownUrl, ['Accept' => '*/*'])->assertOk()->getContent();

    DocsServer::tool(ReadPageTool::class, ['path' => $path, 'locale' => $locale])
        ->assertOk()
        ->assertSee($markdown);
})->with([
    'content path' => ['help/import/prepare-your-csv', 'en', '/help/import/prepare-your-csv.md'],
    'content path in a locale' => ['help/import/prepare-your-csv', 'de', '/de/help/import/prepare-your-csv.md'],
    'url in a locale' => ['/de/help/import/prepare-your-csv', 'en', '/de/help/import/prepare-your-csv.md'],
    'absolute url' => [fn (): string => url('/es/help/import/prepare-your-csv'), 'en', '/es/help/import/prepare-your-csv.md'],
    'markdown url' => ['/fr/help/import/prepare-your-csv.md', 'en', '/fr/help/import/prepare-your-csv.md'],
    'developer overview url' => ['/fr/developers/mcp', 'en', '/fr/developers/mcp.md'],
    'developer overview content path' => ['docs/mcp/overview', 'de', '/de/developers/mcp.md'],
    'developer page url' => ['/developers/mcp/laravel-agent-kit', 'en', '/developers/mcp/laravel-agent-kit.md'],
    'help category url' => ['/help/import', 'en', '/help/import.md'],
]);

it('names list_pages for a path that is not a page', function (string $path): void {
    DocsServer::tool(ReadPageTool::class, ['path' => $path])
        ->assertHasErrors(['list_pages']);
})->with([
    'missing page' => 'help/import/no-such-page',
    'missing url' => '/de/help/import/no-such-page',
    'api reference' => '/developers/api',
    'page url on another host' => 'https://docs.example.org/help/import/prepare-your-csv',
    'markdown url on another host' => 'http://relaticle.test.example.org/de/help/import/prepare-your-csv.md',
]);

it('lists every page of an area', function (?string $area, string $locale): void {
    $listing = docsMcpListing($locale, $area);

    expect($listing)->not->toBeEmpty();

    DocsServer::tool(ListPagesTool::class, array_filter(['area' => $area, 'locale' => $locale]))
        ->assertOk()
        ->assertStructuredContent(['pages' => $listing]);
})->with([
    'help' => [DocUrl::HELP, 'en'],
    'developers' => [DocUrl::DOCS, 'en'],
    'every area in german' => [null, 'de'],
]);

it('reads a page through the docs resource template', function (): void {
    $markdown = (string) $this->get('/de/help/import/prepare-your-csv.md', ['Accept' => '*/*'])->assertOk()->getContent();

    DocsServer::resource(DocPageResource::class, ['locale' => 'de', 'path' => rawurlencode('help/import/prepare-your-csv')])
        ->assertOk()
        ->assertSee($markdown);

    DocsServer::resource(DocPageResource::class, ['locale' => 'de', 'path' => 'no-such-page'])
        ->assertHasErrors(['list_pages']);

    $this->postJson('/docs-mcp', docsMcpMessage('resources/templates/list'))
        ->assertOk()
        ->assertJsonPath('result.resourceTemplates.0.uriTemplate', 'docs://{locale}/{path}')
        ->assertJsonPath('result.resourceTemplates.0.mimeType', 'text/markdown');
});

it('registers read-only tools only', function (): void {
    $tools = $this->postJson('/docs-mcp', docsMcpMessage('tools/list'))->assertOk()->json('result.tools');

    expect(array_column($tools, 'name'))->toBe(['search_docs', 'read_page', 'list_pages'])
        ->and(array_column($tools, 'annotations'))->each->toMatchArray(['readOnlyHint' => true, 'idempotentHint' => true]);
});

it('rejects a write tool name', function (): void {
    $response = $this->postJson('/docs-mcp', docsMcpMessage('tools/call', ['name' => 'create_company', 'arguments' => ['name' => 'Acme Robotics']]))
        ->assertBadRequest()
        ->assertJsonPath('error.code', -32602);

    expect($response->json('error.message'))->toContain('create_company')
        ->and($response->json('result'))->toBeNull();
});

it('answers without authentication and throttles per ip', function (): void {
    foreach (range(1, 60) as $attempt) {
        $response = $this->postJson('/docs-mcp', docsMcpMessage('ping'), ['Origin' => config('app.url')])
            ->assertOk()
            ->assertJsonPath('result', [])
            ->assertHeaderMissing('Access-Control-Allow-Origin');

        expect($response->headers->getCookies())->toBe([]);
    }

    $this->postJson('/docs-mcp', docsMcpMessage('ping'))->assertTooManyRequests();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->postJson('/docs-mcp', docsMcpMessage('ping'))
        ->assertOk();
});

it('is not served when documentation is off', function (): void {
    putenv('RELATICLE_FEATURE_DOCUMENTATION=false');
    CachedState::$cachedRoutes = null;
    CachedState::$cachedConfig = null;
    RouteServiceProvider::loadCachedRoutesUsing(null);
    LoadConfiguration::alwaysUse(null);
    $this->refreshApplication();

    $this->postJson('/docs-mcp', docsMcpMessage('tools/list'))->assertNotFound();

    putenv('RELATICLE_FEATURE_DOCUMENTATION');
    CachedState::$cachedRoutes = null;
    CachedState::$cachedConfig = null;
});

it('never lists, reads or searches a page whose feature is off', function (): void {
    $gated = 'help/workspace/billing-and-plans';
    $gatedUrl = DocUrl::helpPage('workspace', 'billing-and-plans');

    expect(Feature::active(Billing::class))->toBeFalse();

    $results = resolve(DocsSearchQuery::class)->search('billing plans', 5, 'en');

    expect(array_column($results, 'url'))->not->toContain($gatedUrl);

    DocsServer::tool(SearchDocsTool::class, ['query' => 'billing plans', 'limit' => 5])->assertStructuredContent(['results' => $results]);
    DocsServer::tool(ListPagesTool::class)->assertOk()->assertDontSee('billing-and-plans');
    DocsServer::tool(ReadPageTool::class, ['path' => $gated])->assertHasErrors(['list_pages']);
    DocsServer::tool(ReadPageTool::class, ['path' => $gatedUrl])->assertHasErrors(['list_pages']);
    DocsServer::resource(DocPageResource::class, ['locale' => 'en', 'path' => rawurlencode($gated)])->assertHasErrors(['list_pages']);

    Feature::activate(Billing::class);
    app()->forgetInstance(DocsRepository::class);

    expect(array_column(resolve(DocsSearchQuery::class)->search('billing plans', 5, 'en'), 'url'))->toContain($gatedUrl);

    $markdown = (string) $this->get('/help/workspace/billing-and-plans.md', ['Accept' => '*/*'])->assertOk()->getContent();

    DocsServer::tool(ReadPageTool::class, ['path' => $gated])->assertOk()->assertSee($markdown);
    DocsServer::tool(ListPagesTool::class)->assertSee('billing-and-plans');
});
