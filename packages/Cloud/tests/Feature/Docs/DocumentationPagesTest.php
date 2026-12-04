<?php

declare(strict_types=1);

use App\Support\Markdown\ClearLetterlessFenceLanguage;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Http;
use Relaticle\Cloud\Docs\Http\Controllers\DocumentationController;
use Relaticle\Cloud\Docs\Support\DocsHub;
use Relaticle\Cloud\Docs\Support\DocsNavigation;
use Relaticle\Cloud\Docs\Support\RenderDocMarkdown;
use Relaticle\Documentation\Support\DocsRepository;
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

it('opens the developers hub with search, the agent block, the categories, then the api reference', function (): void {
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

    expect($sections)->toBe(['search', 'agents', 'categories', 'api-reference'])
        ->and($hrefs('[data-hub-section="search"] a[data-hub-question]'))->toBe(array_column($hub->questions(DocUrl::DOCS), 'url'))
        ->and($hrefs('[data-hub-section="agents"] a'))->toBe([
            url('/help/ai-assistant/connect-claude-or-chatgpt'),
            url('/help/ai-assistant/connect-claude-or-chatgpt'),
            url('/developers/mcp'),
        ])
        ->and($hrefs('[data-hub-section="categories"] [data-hub-category]'))->toBe(array_column(app(DocsNavigation::class)->forArea(DocUrl::DOCS), 'url'))
        ->and($hrefs('[data-hub-section="api-reference"] a'))->toBe([app(DocsNavigation::class)->apiReference()['url']]);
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

it('trails a developer page through its category in the breadcrumbs and eyebrow', function (string $path, array $trail, ?array $eyebrowRoute): void {
    $html = $this->get($path)->assertOk()->getContent();

    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $scripts);
    $breadcrumbs = collect($scripts[1])
        ->flatMap(fn (string $json): array => json_decode($json, true)['@graph'] ?? [])
        ->firstWhere('@type', 'BreadcrumbList');
    $eyebrow = HTMLDocument::createFromString($html, LIBXML_NOERROR)->querySelector('h1')?->previousElementSibling;
    $category = app(DocsRepository::class)->findCategory('docs/'.$trail['documentation.show']['category']);

    expect(array_column($breadcrumbs['itemListElement'], 'item'))->toBe(array_map(route(...), array_keys($trail), $trail))
        ->and(trim((string) $eyebrow?->textContent))->toBe($category?->title)
        ->and($eyebrow?->querySelector('a')?->getAttribute('href'))->toBe($eyebrowRoute === null ? null : route(...$eyebrowRoute));
})->with([
    'a page' => ['/developers/mcp/laravel-agent-kit', [
        'documentation.index' => [],
        'documentation.show' => ['category' => 'mcp'],
        'documentation.page' => ['category' => 'mcp', 'slug' => 'laravel-agent-kit'],
    ], ['documentation.show', ['category' => 'mcp']]],
    'an overview' => ['/developers/rest-api', [
        'documentation.index' => [],
        'documentation.show' => ['category' => 'rest-api'],
    ], null],
]);
