<?php

declare(strict_types=1);

it('draws the docs sidebar left of the article on desktop', function (): void {
    $this->withVite();
    config()->set('documentation.public_url', '');

    $page = $this->visit('/help/getting-started/create-your-first-company')->resize(1280, 900);

    $page->assertVisible('#documentation-content')
        ->assertVisible('aside nav[aria-label="Documentation navigation"]')
        ->assertNoJavaScriptErrors();

    expect($page->script(<<<'JS'
        (() => {
            const sidebar = document.querySelector('aside nav[aria-label="Documentation navigation"]').getBoundingClientRect();
            const article = document.querySelector('#documentation-content').getBoundingClientRect();
            return sidebar.left === 0 && sidebar.right <= article.left && sidebar.top < article.top;
        })()
    JS))->toBeTrue();
});

it('opens the docs drawer on a phone with focus inside it and returns focus on close', function (): void {
    $this->withVite();
    config()->set('documentation.public_url', '');

    $page = $this->visit('/help/getting-started/create-your-first-company')->resize(390, 844);

    $page->assertVisible('#documentation-content')
        ->assertMissing('aside nav[aria-label="Documentation navigation"]')
        ->click('button[aria-label="Open navigation"]')
        ->assertVisible('[role="dialog"] nav[aria-label="Documentation navigation"]')
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Close navigation')
        ->keys('button[aria-label="Close navigation"]', 'Escape')
        ->assertMissing('[role="dialog"] nav[aria-label="Documentation navigation"]')
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Open navigation');
});

it('marks the clicked table of contents entry and passes the accessibility check on a developer page', function (): void {
    $this->withVite();
    config()->set('documentation.public_url', '');

    $page = $this->visit('/developers/mcp')->resize(1280, 900);

    $page->assertVisible('nav[aria-label="Article pagination"]')
        ->click('#docs-toc a >> nth=2')
        ->wait(1)
        ->assertScript('document.querySelector("#docs-toc a[data-active]")?.getAttribute("href") === document.querySelectorAll("#docs-toc a")[2].getAttribute("href")', true)
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
});

it('fits both hubs on a phone without sideways scrolling or accessibility issues', function (string $path): void {
    $this->withVite();
    config()->set('documentation.public_url', '');

    $this->visit($path)->resize(390, 844)
        ->assertVisible('[data-hub-section="search"]')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
})->with(['/help', '/developers']);
