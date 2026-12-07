<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Relaticle\Cloud\Docs\Http\Controllers\ApiReferenceController;
use Relaticle\Documentation\Http\Controllers\OpenApiSpecController;
use Relaticle\Documentation\Support\DocUrl;
use Symfony\Component\DomCrawler\Crawler;

mutates(ApiReferenceController::class, OpenApiSpecController::class);

beforeEach(function (): void {
    Storage::fake('local');
});

function storeApiSpec(): void
{
    Storage::disk('local')->put('scribe/openapi.yaml', "openapi: 3.0.3\ninfo:\n  title: Fixture\n  version: 1.0.0\npaths: {}\n");
}

it('serves the api reference inside the docs shell', function (): void {
    storeApiSpec();

    $this->get('/developers/api')
        ->assertOk()
        ->assertSee('id="api-reference"', escape: false)
        ->assertSee('data-spec-url="'.route('openapi.json').'"', escape: false)
        ->assertSee('data-docs-tab="api"', escape: false)
        ->assertSee('aria-current="page"', escape: false)
        ->assertDontSee('data-api-reference-pending', escape: false)
        ->assertDontSee('cdn.jsdelivr.net', escape: false);
});

it('renders its heading and intro without javascript, above the script-loaded reference', function (): void {
    storeApiSpec();

    $crawler = new Crawler($this->get('/developers/api')->assertOk()->getContent());
    $heading = $crawler->filter('h1');

    expect($heading)->toHaveCount(1)
        ->and($heading->text())->toBe(__('API Reference'))
        ->and($heading->closest('noscript'))->toBeNull()
        ->and($heading->closest('#api-reference'))->toBeNull()
        ->and($crawler->filter('header p')->text())->toBe(__('cloud::docs.api_reference.markdown_intro'));
});

it('renders no docs drawer on the api reference, which brings its own navigation', function (): void {
    storeApiSpec();

    $this->get('/developers/api')
        ->assertOk()
        ->assertDontSee('aria-label="'.__('Open navigation').'"', escape: false)
        ->assertDontSee('id="docs-drawer"', escape: false);
});

it('keeps the cdn and its fonts out of the api reference page policy', function (): void {
    storeApiSpec();
    config()->set('app.csp.mode', 'enforce');

    expect($this->get('/developers/api')->assertOk()->headers->get('Content-Security-Policy'))
        ->toContain("script-src 'self'")
        ->not->toContain('cdn.jsdelivr.net')
        ->not->toContain('fonts.scalar.com');
});

it('resolves the scribe route name to the docs shell page', function (): void {
    expect(route('scribe'))->toEndWith('/developers/api')
        ->and(Route::getRoutes()->getByName('scribe')?->getActionName())->toBe(ApiReferenceController::class);
});

it('shows a notice instead of a 404 before the spec exists', function (): void {
    $this->get('/developers/api')
        ->assertOk()
        ->assertSee('data-api-reference-pending', escape: false)
        ->assertSee('href="'.DocUrl::docsPage('rest-api').'"', escape: false)
        ->assertDontSee('id="api-reference"', escape: false);
});

it('answers an agent with links to the spec', function (): void {
    storeApiSpec();

    $markdown = $this->get('/developers/api', ['Accept' => 'text/markdown'])
        ->assertOk()
        ->assertHeader('content-type', 'text/markdown; charset=UTF-8')
        ->getContent();

    expect($markdown)->toContain('('.route('openapi.json').')')
        ->and($markdown)->toContain('('.route('openapi.yaml').')')
        ->and($markdown)->toContain('('.DocUrl::docsPage('rest-api').')');
});
