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

it('opens the docs drawer on a phone as a modal that keeps focus and returns it on escape', function (): void {
    $this->withVite();
    config()->set('documentation.public_url', '');

    $page = $this->visit('/help/getting-started/create-your-first-company')->resize(390, 844);

    $page->assertVisible('#documentation-content')
        ->assertMissing('aside nav[aria-label="Documentation navigation"]')
        ->click('button[aria-label="Open navigation"]')
        ->assertVisible('dialog#docs-drawer[open] nav[aria-label="Documentation navigation"]')
        ->assertVisible('dialog#docs-drawer [data-language-switcher]')
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Close navigation')
        ->assertScript(<<<'JS'
            (() => {
                const outside = document.querySelector('footer a');
                outside.focus();

                return document.activeElement !== outside;
            })()
        JS, true)
        ->keys('dialog#docs-drawer [data-language-switcher] button', 'Tab')
        ->assertScript('document.activeElement === document.body || document.activeElement.closest("dialog#docs-drawer") !== null', true)
        ->keys('button[aria-label="Close navigation"]', 'Escape')
        ->assertMissing('dialog#docs-drawer nav[aria-label="Documentation navigation"]')
        ->assertScript('document.querySelector("dialog#docs-drawer").open', false)
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Open navigation');
});

it('keeps the Spanish docs header on one row without sideways scrolling', function (): void {
    $this->withVite();
    config()->set('documentation.public_url', '');

    $fits = <<<'JS'
        (() => {
            const boxes = [...document.querySelectorAll('header a, header button')]
                .filter((control) => control.getClientRects().length > 0)
                .map((control) => ({ control, box: control.getBoundingClientRect() }));

            return document.documentElement.scrollWidth <= window.innerWidth
                && boxes.every(({ control, box }) => box.left >= 0 && box.right <= window.innerWidth && control.scrollHeight <= control.clientHeight + 1)
                && boxes.every((one, index) => boxes.slice(index + 1).every((other) => one.box.right <= other.box.left + 0.5 || other.box.right <= one.box.left + 0.5));
        })()
    JS;

    $page = $this->visit('/es/help');

    foreach ([[390, 844], [768, 1024]] as [$width, $height]) {
        $page->resize($width, $height)->assertScript($fits, true);
    }

    $page->assertNoJavaScriptErrors();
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
