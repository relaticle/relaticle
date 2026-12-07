<?php

declare(strict_types=1);

pest()->group('webkit');

it('switches to the developer tab from the phone drawer and shows its sidebar', function (): void {
    $this->withVite();
    config()->set('documentation.public_url', '');

    $page = $this->visit('/help/getting-started/create-your-first-company')->resize(393, 851);
    $drawer = 'dialog#docs-drawer';

    $page->click('button[aria-label="Open navigation"]')
        ->assertVisible("{$drawer} [data-docs-tab=\"help\"][aria-current]")
        ->assertVisible("{$drawer} [data-docs-tab=\"docs\"]")
        ->assertVisible("{$drawer} [data-docs-tab=\"api\"]")
        ->assertNoAccessibilityIssues()
        ->click("{$drawer} [data-docs-tab=\"docs\"]")
        ->assertPathIs('/developers')
        ->assertVisible('button[aria-label="Open navigation"]')
        ->click('[data-hub-section="paths"] [data-hub-category] >> nth=0')
        ->assertPathIs('/developers/mcp')
        ->click('button[aria-label="Open navigation"]')
        ->assertVisible("{$drawer} [data-docs-tab=\"docs\"][aria-current]")
        ->assertVisible("{$drawer} nav[aria-label=\"Documentation navigation\"] a[href\$=\"/developers/mcp/laravel-agent-kit\"]")
        ->assertMissing("{$drawer} nav[aria-label=\"Documentation navigation\"] a[href*=\"/help/\"]")
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});
