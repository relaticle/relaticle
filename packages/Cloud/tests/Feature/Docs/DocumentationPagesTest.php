<?php

declare(strict_types=1);

use App\Support\Markdown\ClearLetterlessFenceLanguage;
use Illuminate\Support\Facades\Http;
use Relaticle\Cloud\Docs\Http\Controllers\DocumentationController;
use Relaticle\Cloud\Docs\Support\RenderDocMarkdown;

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

it('names the API reference in the page language', function (string $path, string $title, string $description): void {
    $this->get($path)->assertOk()->assertSee($title, false)->assertSee($description, false);
})->with([
    ['/developers', 'API Reference', 'REST API documentation for managing CRM entities.'],
    ['/de/developers', 'API-Referenz', 'REST-API-Dokumentation zur Verwaltung von CRM-Einträgen.'],
    ['/es/developers', 'Referencia de la API', 'Documentación de la REST API para administrar registros del CRM.'],
    ['/fr/developers', 'Référence de l&#039;API', 'Documentation de la REST API pour gérer les enregistrements du CRM.'],
    ['/de/help', 'API-Referenz', 'REST-API-Dokumentation zur Verwaltung von CRM-Einträgen.'],
]);

it('displays the contributing guide', function (): void {
    $this->get('/developers/contributing')
        ->assertOk()
        ->assertSee('Contributing Guide');
});

it('displays the self-hosting guide', function (): void {
    $this->get('/developers/self-hosting')
        ->assertOk()
        ->assertSee('Self-Hosting Guide');
});

it('displays the MCP guide', function (): void {
    $this->get('/developers/mcp')
        ->assertOk()
        ->assertSee('MCP Server');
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
});
