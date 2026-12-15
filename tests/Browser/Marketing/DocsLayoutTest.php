<?php

declare(strict_types=1);

use App\Models\User;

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

it('moves focus to the content when a wider window closes the drawer', function (): void {
    $this->withVite();
    config()->set('documentation.public_url', '');

    $this->visit('/help/getting-started/create-your-first-company')->resize(390, 844)
        ->click('button[aria-label="Open navigation"]')
        ->assertVisible('dialog#docs-drawer[open]')
        ->resize(1280, 900)
        ->wait(0.3)
        ->assertScript('document.querySelector("dialog#docs-drawer").open', false)
        ->assertScript('document.activeElement.id', 'docs-content');
});

it('closes only the language menu when escape is pressed inside the drawer', function (): void {
    $this->withVite();
    config()->set('documentation.public_url', '');

    $switcher = 'dialog#docs-drawer [data-language-switcher]';

    $this->visit('/help/getting-started/create-your-first-company')->resize(390, 844)
        ->click('button[aria-label="Open navigation"]')
        ->click("{$switcher} button")
        ->assertVisible("{$switcher} nav")
        ->keys("{$switcher} button", 'Escape')
        ->wait(0.3)
        ->assertMissing("{$switcher} nav")
        ->assertScript('document.querySelector("dialog#docs-drawer").open', true)
        ->assertVisible('dialog#docs-drawer nav[aria-label="Documentation navigation"]');
});

it('offers one search field on a missing docs page', function (): void {
    $this->withVite();
    config()->set('documentation.public_url', '');

    $this->visit('/help/import/no-such-article')->resize(1440, 900)
        ->assertVisible('main [data-hub-section="search"] button')
        ->assertScript(<<<'JS'
            [...document.querySelectorAll('button[x-on\\:click="openSearch()"]')].filter((button) => button.getClientRects().length > 0).length
        JS, 1)
        ->assertNoJavaScriptErrors();
});

it('keeps the docs header on one row with no label cut off, signed out and signed in, in every language', function (): void {
    $this->withVite();
    config()->set('documentation.public_url', '');

    $fits = <<<'JS'
        document.fonts.ready.then(() => {
            const header = document.querySelector('header');
            const visible = (element) => element.getClientRects().length > 0;
            const boxes = [...header.querySelectorAll('a, button')]
                .filter(visible)
                .map((control) => ({ control, box: control.getBoundingClientRect() }));

            return document.documentElement.scrollWidth <= window.innerWidth
                && [...header.querySelectorAll('*')].filter(visible).every((element) => element.scrollWidth <= element.clientWidth + 1 || getComputedStyle(element).overflowX === 'visible')
                && boxes.every(({ control, box }) => box.left >= 0 && box.right <= window.innerWidth && control.scrollHeight <= control.clientHeight + 1)
                && boxes.every((one, index) => boxes.slice(index + 1).every((other) => one.box.right <= other.box.left + 0.5 || other.box.right <= one.box.left + 0.5));
        })
    JS;

    $page = $this->visit('/es/help');

    foreach ([[320, 640], [390, 844], [640, 900], [768, 1024]] as [$width, $height]) {
        $page->resize($width, $height)->wait(0.2)->assertScript($fits, true);
    }

    $page->assertNoJavaScriptErrors();

    $user = User::factory()->withPersonalWorkspace()->create();

    foreach (['en', 'de', 'es', 'fr', 'it'] as $locale) {
        $prefix = $locale === 'en' ? '' : "/{$locale}";

        foreach (["{$prefix}/help", "{$prefix}/developers/api", "{$prefix}/help/no-such-category/no-such-article"] as $path) {
            $page = visitAs($user, $path);

            foreach ([[320, 640], [390, 844], [640, 900]] as [$width, $height]) {
                $page->resize($width, $height)->wait(0.2)->assertScript($fits, true);
            }
        }
    }
});

it('draws both hubs with no sidebar, no header search field, a phone drawer and every link target once per landmark', function (string $path): void {
    $this->withVite();
    config()->set('documentation.public_url', '');

    $duplicates = <<<'JS'
        (() => {
            const seen = new Set();
            const duplicates = [];

            document.querySelectorAll('a[href]').forEach((link) => {
                if (link.getClientRects().length === 0 || link.closest('.sr-only') || link.dataset.analyticsIntent) {
                    return;
                }

                const landmark = link.closest('header, nav, main, aside, footer, dialog');
                const key = `${landmark?.tagName ?? 'BODY'} ${landmark?.getAttribute('aria-label') ?? ''} ${link.href}`;

                if (seen.has(key)) {
                    duplicates.push(key);
                }

                seen.add(key);
            });

            return JSON.stringify(duplicates);
        })()
    JS;

    $page = $this->visit($path);

    foreach ([[1440, 900], [390, 844]] as [$width, $height]) {
        $page->resize($width, $height)
            ->assertVisible('main [data-hub-section="search"]')
            ->assertMissing('aside nav[aria-label="Documentation navigation"]')
            ->assertMissing('header [data-docs-search-field]')
            ->assertScript('document.querySelector("dialog#docs-drawer").open', false)
            ->assertScript($duplicates, '[]');
    }

    $page->click('button[aria-controls="docs-drawer"]')
        ->assertVisible('dialog#docs-drawer[open] nav[aria-label="Documentation navigation"] details >> nth=0');

    $page->assertNoJavaScriptErrors();
})->with(['/help', '/developers']);

function currentLinkCentredIn(string $box, string $link): string
{
    return <<<JS
        document.fonts.ready.then(() => {
            const box = document.querySelector('{$box}');
            const link = document.querySelector('{$link}');
            const area = box.getBoundingClientRect();
            const current = link.getBoundingClientRect();
            const bottom = Math.min(area.top + box.clientHeight, window.innerHeight);
            const offset = (current.top + current.height / 2) - (area.top + box.clientHeight / 2);
            const atTop = box.scrollTop <= 0;
            const atEnd = box.scrollTop >= box.scrollHeight - box.clientHeight - 1;

            return current.top >= area.top && current.bottom <= bottom && window.scrollY === 0
                && (Math.abs(offset) <= 2 || (atTop && offset < 0) || (atEnd && offset > 0));
        })
    JS;
}

it('centres the current page in the sidebar after load on a deep article', function (string $path, int $height): void {
    $this->withVite();
    config()->set('documentation.public_url', '');

    $this->visit($path, ['viewport' => ['width' => 1440, 'height' => $height]])->wait(0.3)
        ->assertVisible('aside nav a[aria-current="page"]')
        ->assertScript(currentLinkCentredIn('aside nav[aria-label="Documentation navigation"]', 'aside nav a[aria-current="page"]'), true)
        ->assertNoJavaScriptErrors();
})->with(['/help/workspace/manage-your-profile', '/help/ai-assistant/research-a-company-with-rela', '/developers/mcp/reference', '/help/workspace'])->with([900, 420]);

it('centres the current page in the drawer when it opens on a phone', function (int $height): void {
    $this->withVite();
    config()->set('documentation.public_url', '');

    $this->visit('/help/workspace/manage-your-profile')->resize(390, $height)
        ->click('button[aria-label="Open navigation"]')
        ->assertVisible('dialog#docs-drawer[open] a[aria-current="page"]')
        ->assertScript(currentLinkCentredIn('dialog#docs-drawer [data-drawer-scroll]', 'dialog#docs-drawer a[aria-current="page"]'), true)
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Close navigation')
        ->assertNoJavaScriptErrors();
})->with([844, 480]);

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
