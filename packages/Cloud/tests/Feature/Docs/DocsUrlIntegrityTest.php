<?php

declare(strict_types=1);

use Relaticle\Cloud\Docs\Http\Controllers\DocumentationController;
use Relaticle\Documentation\Support\DocUrl;

mutates(DocumentationController::class, DocUrl::class);

it('serves every current developer docs url', function (string $path): void {
    $this->get($path)->assertOk();
})->with([
    '/developers',
    '/developers/self-hosting',
    '/developers/mcp',
    '/developers/rest-api',
    '/developers/contributing',
    '/developers/api',
    '/developers/mcp/laravel-agent-kit',
    '/de/developers/self-hosting',
    '/fr/developers/rest-api',
]);

it('serves the markdown form of every current developer docs url', function (string $path): void {
    $this->get("{$path}.md")
        ->assertOk()
        ->assertHeader('content-type', 'text/markdown; charset=UTF-8');
})->with([
    '/developers',
    '/developers/self-hosting',
    '/developers/mcp',
    '/developers/rest-api',
    '/developers/contributing',
    '/developers/mcp/laravel-agent-kit',
    '/de/developers/self-hosting',
    '/fr/developers/rest-api',
]);

it('keeps every guide url that resolved before the categories in every locale', function (string $prefix, string $slug): void {
    $this->get("{$prefix}/developers/{$slug}")->assertOk();
    $this->get("{$prefix}/developers/{$slug}.md")->assertOk();
})->with(['', '/de', '/es', '/fr'])->with(['self-hosting', 'rest-api', 'mcp', 'contributing']);

it('redirects the old agent kit url once in every locale', function (string $prefix): void {
    $this->get("{$prefix}/developers/laravel-agent-kit")
        ->assertStatus(301)
        ->assertRedirect("{$prefix}/developers/mcp/laravel-agent-kit");

    $this->get("{$prefix}/developers/mcp/laravel-agent-kit")->assertOk();
})->with(['', '/de', '/es', '/fr']);

it('redirects the markdown form of the old agent kit url to the markdown form of its new url', function (string $prefix): void {
    $this->get("{$prefix}/developers/laravel-agent-kit.md")
        ->assertStatus(301)
        ->assertRedirect("{$prefix}/developers/mcp/laravel-agent-kit.md");

    $this->get("{$prefix}/developers/mcp/laravel-agent-kit.md")
        ->assertOk()
        ->assertHeader('content-type', 'text/markdown; charset=UTF-8');
})->with(['', '/de']);

it('serves a category url with its overview page and 404s the overview slug', function (): void {
    $this->get('/developers/mcp')
        ->assertOk()
        ->assertSee('<title>Connect an AI agent to the MCP server - '.config('app.name').'</title>', false);

    $this->get('/developers/mcp/overview')->assertNotFound();
    $this->get('/developers/guides')->assertNotFound();
    $this->get('/developers/guides/mcp')->assertNotFound();
});

it('permanently redirects every url google indexed before the /developers rename', function (string $indexed): void {
    $response = $this->get($indexed);

    $response->assertStatus(301);

    $target = $response->headers->get('Location');

    $this->get($target)->assertOk();
})->with([
    '/docs',
    '/docs/getting-started',
    '/docs/import',
    '/docs/developer',
    '/docs/self-hosting',
    '/docs/mcp',
    '/docs/api',
    '/docs/laravel-agent-kit',
]);
