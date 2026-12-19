<?php

declare(strict_types=1);

use App\Support\Locales;
use Relaticle\Documentation\Support\DocsRepository;

mutates(DocsRepository::class);

it('redirects both legacy documentation generations straight to their final urls', function (string $legacy, string $target): void {
    // /documentation/* is the oldest generation; /docs/* was retired 2026-08-13
    // when the developer area moved to /developers and its two end-user guides
    // moved into /help. Every hop must be single -- a chain would leak PageRank
    // and slow agents.
    $this->get($legacy)
        ->assertRedirect($target)
        ->assertStatus(301);
})->with([
    ['/documentation/quickstart', '/help/getting-started'],
    ['/documentation/getting-started', '/help/getting-started'],
    ['/documentation/import', '/help/import'],
    ['/documentation/developer', '/developers/contributing'],
    ['/documentation/self-hosting', '/developers/self-hosting'],
    ['/documentation/mcp', '/developers/mcp'],
    ['/documentation/api', '/developers/api'],
    ['/docs/getting-started', '/help/getting-started'],
    ['/docs/import', '/help/import'],
    ['/docs/developer', '/developers/contributing'],
    ['/docs/self-hosting', '/developers/self-hosting'],
    ['/docs/mcp', '/developers/mcp'],
    ['/docs/api', '/developers/api'],
    ['/documentation/laravel-agent-kit', '/developers/mcp/laravel-agent-kit'],
    ['/docs/laravel-agent-kit', '/developers/mcp/laravel-agent-kit'],
    ['/documentation/rest-api', '/developers/rest-api'],
    ['/docs/contributing', '/developers/contributing'],
]);

it('redirects unknown legacy doc slugs to the developers index', function (string $legacy): void {
    $this->get($legacy)
        ->assertRedirect('/developers')
        ->assertStatus(301);
})->with([
    '/documentation/some-removed-page',
    '/docs/some-removed-page',
    '/docs/guides',
    '/docs/overview',
]);

it('redirects the bare legacy documentation urls to the developers index', function (string $legacy): void {
    $this->get($legacy)
        ->assertRedirect('/developers')
        ->assertStatus(301);
})->with([
    '/documentation',
    '/docs',
]);

it('redirects a legacy doc slug by the English guides whatever the visitor language', function (): void {
    $this->withUnencryptedCookie(Locales::COOKIE, 'de')
        ->get('/docs/mcp')
        ->assertRedirect('/developers/mcp')
        ->assertStatus(301);
});

it('redirects the help pages that named custom fields to their custom attribute urls', function (string $legacy, string $target): void {
    $this->get($legacy)
        ->assertRedirect($target)
        ->assertStatus(301);

    $this->get($target)->assertOk();
})->with([
    ['/help/custom-fields', '/help/custom-attributes'],
    ['/help/custom-fields/add-and-manage-fields', '/help/custom-attributes/add-and-manage-fields'],
    ['/help/getting-started/use-custom-fields', '/help/getting-started/use-custom-attributes'],
    ['/de/help/custom-fields/field-types-you-can-add', '/de/help/custom-attributes/field-types-you-can-add'],
    ['/help/custom-fields/add-and-manage-fields?utm_source=newsletter', '/help/custom-attributes/add-and-manage-fields?utm_source=newsletter'],
]);
