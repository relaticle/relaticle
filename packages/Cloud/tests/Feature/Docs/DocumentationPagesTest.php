<?php

declare(strict_types=1);

use App\Support\Locales;
use App\Support\Markdown\ClearLetterlessFenceLanguage;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Http;
use Relaticle\Cloud\Docs\Http\Controllers\DocumentationController;
use Relaticle\Cloud\Docs\Support\DocsHub;
use Relaticle\Cloud\Docs\Support\DocsMcpLinks;
use Relaticle\Cloud\Docs\Support\DocsNavigation;
use Relaticle\Cloud\Docs\Support\RenderDocMarkdown;
use Relaticle\Documentation\Support\DocUrl;

mutates(DocumentationController::class, ClearLetterlessFenceLanguage::class);

beforeEach(function (): void {
    Http::fake([
        'api.github.com/*' => Http::response(['stargazers_count' => 42], 200),
    ]);
});

it('displays the developers index', function (): void {
    $this->get('/developers')
        ->assertOk()
        ->assertSee('Documentation');
});

it('opens the developers hub with search, the agent prompt, three paths, one agent block, then the api reference', function (): void {
    $document = HTMLDocument::createFromString($this->get('/developers')->assertOk()->getContent(), LIBXML_NOERROR);
    $hub = app(DocsHub::class);
    $hrefs = fn (string $selector): array => array_map(
        fn (Element $link): string => (string) $link->getAttribute('href'),
        iterator_to_array($document->querySelectorAll($selector)),
    );
    $sections = array_map(
        fn (Element $section): string => (string) $section->getAttribute('data-hub-section'),
        iterator_to_array($document->querySelectorAll('[data-hub-section]')),
    );
    $mcpUrl = url('/docs-mcp');
    $prompt = (string) $document->querySelector('[data-hub-section="agent-prompt"] [data-agent-prompt]')?->textContent;

    expect($sections)->toBe(['search', 'agent-prompt', 'paths', 'agents', 'api-reference'])
        ->and($hrefs('[data-hub-section="search"] a[data-hub-question]'))->toBe(array_column($hub->questions(DocUrl::DOCS), 'url'))
        ->and($prompt)->toContain(DocUrl::llmsTxt(DocUrl::DOCS))
        ->and($document->querySelector('[data-hub-section="agent-prompt"] button[data-copy-prompt]'))->not->toBeNull()
        ->and($hrefs('[data-hub-section="paths"] [data-hub-category]'))->toBe([url('/developers/mcp'), url('/developers/rest-api'), url('/developers/self-hosting')])
        ->and($hrefs('[data-hub-section="paths"] [data-hub-more] a'))->toBe([url('/developers/contributing')])
        ->and($hrefs('[data-hub-section="agents"] a'))->toBe([
            url('/help/ai-assistant/connect-claude-or-chatgpt'),
            DocsMcpLinks::cursor($mcpUrl),
        ])
        ->and($document->querySelector('[data-hub-section="agents"] [data-hub-action="mcp-url"]')?->getAttribute('data-copy'))->toBe($mcpUrl)
        ->and($document->querySelector('[data-hub-section="agents"] [data-hub-action="mcp-claude-code"]')?->getAttribute('data-copy'))->toBe(DocsMcpLinks::claudeCode($mcpUrl))
        ->and($hrefs('[data-hub-section="api-reference"] a'))->toBe([app(DocsNavigation::class)->apiReference()['url']]);

    config()->set('documentation.mcp_url', null);
    $withoutMcp = HTMLDocument::createFromString($this->get('/developers')->assertOk()->getContent(), LIBXML_NOERROR);

    expect($withoutMcp->querySelectorAll('[data-hub-section="agents"] a')->length)->toBe(1)
        ->and($withoutMcp->querySelector('[data-hub-action]'))->toBeNull();
});

it('names the API reference in the page language', function (string $path, string $title, string $description): void {
    $this->get($path)->assertOk()->assertSee($title, false)->assertSee($description, false);
})->with([
    ['/developers', 'API Reference', 'REST API documentation for managing CRM entities.'],
    ['/de/developers', 'API-Referenz', 'REST-API-Dokumentation zur Verwaltung von CRM-Einträgen.'],
    ['/es/developers', 'Referencia de la API', 'Documentación de la REST API para administrar registros del CRM.'],
    ['/fr/developers', 'Référence de l&#039;API', 'Documentation de la REST API pour gérer les enregistrements du CRM.'],
]);

it('displays the contributing guide', function (): void {
    $this->get('/developers/contributing')
        ->assertOk()
        ->assertSee('Contribute code to Relaticle');
});

it('displays the self-hosting guide', function (): void {
    $this->get('/developers/self-hosting')
        ->assertOk()
        ->assertSee('Self-host Relaticle with Docker Compose');
});

it('displays the MCP guide', function (): void {
    $this->get('/developers/mcp')
        ->assertOk()
        ->assertSee('Connect an AI agent to the MCP server');
});

it('shows edit on GitHub link on documentation pages', function (): void {
    $this->get('/developers/self-hosting')
        ->assertOk()
        ->assertSee('Edit this page on GitHub');
});

it('highlights code blocks in PHP without a node process', function (): void {
    $html = $this->get('/developers/rest-api')->assertOk()->getContent();

    preg_match('/<pre[^>]* class="phiki language-shellscript .*?<\/pre>/s', $html, $block);

    expect($block[0] ?? '')->toMatch('/<span class="token" style="color: #[0-9a-f]+;--phiki-dark-color: #[0-9a-f]+;">/')
        ->and($html)->not->toContain('class="shiki');
});

it('wraps a table in a named scroll box in the language of its text', function (string $locale, bool $stale, string $labelLocale): void {
    $html = Locales::within($locale, fn (): string => app(RenderDocMarkdown::class)("| Limit | Detail |\n|---|---|\n| Rows | 5,000 |\n", $stale));
    $box = HTMLDocument::createFromString($html, LIBXML_NOERROR)->querySelector('div.doc-table');

    expect($box?->getAttribute('role'))->toBe('region')
        ->and($box?->getAttribute('tabindex'))->toBe('0')
        ->and($box?->getAttribute('aria-label'))->toBe(__('cloud::docs.table_scrolls', [], $labelLocale))
        ->and($box?->firstElementChild?->tagName)->toBe('TABLE');
})->with([
    'english' => ['en', false, 'en'],
    'german' => ['de', false, 'de'],
    'stale german' => ['de', true, 'en'],
]);

it('renders a code fence whose language has no letter as plain code', function (): void {
    $html = app(RenderDocMarkdown::class)(<<<'MD'
        :::code-group
        ```- title="Output"
        echo 1
        ```
        :::
        MD);

    expect($html)->toContain('<h4 class="doc-tab-title">Output</h4>')
        ->toContain('<pre class="phiki github-light')
        ->toContain('echo 1');
});

it('returns 404 for non-existent documentation page', function (): void {
    $this->get('/developers/non-existent-page')->assertNotFound();
    $this->get('/developers/mcp/non-existent-page')->assertNotFound();
});

it('trails a developer page through its category in the breadcrumbs', function (string $path, array $trail): void {
    $html = $this->get($path)->assertOk()->getContent();

    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $scripts);
    $breadcrumbs = collect($scripts[1])
        ->flatMap(fn (string $json): array => json_decode($json, true)['@graph'] ?? [])
        ->firstWhere('@type', 'BreadcrumbList');
    $links = HTMLDocument::createFromString($html, LIBXML_NOERROR)->querySelectorAll('nav[aria-label="Breadcrumb"] a');
    $urls = array_map(route(...), array_keys($trail), $trail);

    expect(array_column($breadcrumbs['itemListElement'], 'item'))->toBe($urls)
        ->and(array_map(fn (Element $link): string => (string) $link->getAttribute('href'), iterator_to_array($links)))->toBe(array_slice($urls, 0, -1));
})->with([
    'a page' => ['/developers/mcp/laravel-agent-kit', [
        'documentation.index' => [],
        'documentation.show' => ['category' => 'mcp'],
        'documentation.page' => ['category' => 'mcp', 'slug' => 'laravel-agent-kit'],
    ]],
    'an overview' => ['/developers/rest-api', [
        'documentation.index' => [],
        'documentation.show' => ['category' => 'rest-api'],
    ]],
]);
