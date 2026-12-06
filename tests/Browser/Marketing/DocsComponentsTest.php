<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Pest\Browser\Enums\BrowserType;
use Pest\Browser\Playwright\Playwright;
use Relaticle\Cloud\Docs\Models\DocFeedback;
use Relaticle\Documentation\Support\DocsRepository;

pest()->group('webkit');

beforeEach(function (): void {
    $this->withVite();
    $this->contentRoot = storage_path('framework/testing/docs-components-'.Str::random(8));
    $category = "{$this->contentRoot}/help/components";

    File::ensureDirectoryExists($category);
    File::put("{$category}/_index.md", "---\ntitle: Components\ndescription: Every directive.\norder: 1\n---\n\nBody.\n");
    File::put("{$category}/other.md", "---\ntitle: Other page\ndescription: A related page.\norder: 2\n---\n\nOther body.\n");
    File::put("{$category}/repeated.md", <<<'MD'
        ---
        title: Repeated tab titles
        description: Two tabs share one title.
        order: 3
        ---

        ::::tabs
        :::tab{title="Option"}
        First option body.
        :::

        :::tab{title="Option"}
        ### Second option heading

        Second option body.
        :::
        ::::
        MD);
    File::put("{$category}/directives.md", <<<'MD'
        ---
        title: Every directive
        description: A page that uses every directive.
        order: 1
        updated: "2026-12-04"
        related: [help/components/other]
        ---

        A lead that answers the title.

        :::who
        {{ fact:roles.can.members.manage }}
        :::

        :::note
        A note with a [link](/help/components/other) and `code`.
        :::

        :::tip
        A tip.
        :::

        :::warning
        A warning.
        :::

        ## Steps

        ::::steps
        1. Open **Settings**.
        2. Choose a role.
        3. Save.
        ::::

        ## Install

        :::::tabs
        ::::tab{title="Cloud"}
        Cloud body.
        ::::

        ::::tab{title="Self-hosted"}
        Self-hosted body.
        ::::
        :::::

        :::code-group
        ```bash title="Install"
        composer install
        ```

        ```php title="Configure"
        config('app.name');
        ```
        :::

        :::card{title="Quickstart" href="/help/components/other"}
        Set up a workspace.
        :::

        ## Limits

        An import reads the first sheet of the file and skips any row that has no value in the column you mapped to the record name. It keeps every other row, even one with an empty email or phone, and it tells you how many rows it skipped once the file is done. You can run the same file again after you fix it, and the rows that already exist are matched and updated instead of added twice.

        | Limit | Detail | Applies to | Where to change it |
        |---|---|---|---|
        | File size | 10 MB for each upload, measured before compression | Every record type | Split the file into smaller files |
        | Rows | 5,000 rows for each file, not counting the header row | Every record type | Run one import per file |

        ```bash
        curl https://api.relaticle.com/v1/companies/query -H "Authorization: Bearer YOUR_TOKEN" -H "Content-Type: application/json" -d '{"filter": {"name": {"$contains": "North"}}}'
        ```
        MD);

    Config::set('documentation.content_path', $this->contentRoot);
    Config::set('documentation.cache.enabled', false);
    Config::set('documentation.public_url', '');
    app()->forgetInstance(DocsRepository::class);
});

afterEach(function (): void {
    File::deleteDirectory($this->contentRoot);
});

it('turns tabs into a tab list that arrow keys switch and remembers the choice', function (): void {
    $page = $this->visit('/help/components/directives')->resize(1280, 900);
    $tabs = '.doc-tabs [role="tablist"] [role="tab"]';

    $page->assertVisible('.doc-tabs [role="tablist"]')
        ->assertVisible('.doc-code-group [role="tablist"]')
        ->assertCount($tabs, 2)
        ->assertAttribute("{$tabs} >> nth=0", 'aria-selected', 'true')
        ->assertVisible('.doc-tabs [role="tabpanel"] >> nth=0')
        ->assertMissing('.doc-tabs [role="tabpanel"] >> nth=1')
        ->assertScript('[...document.querySelectorAll(".doc-tabs .doc-tab-title")].every((title) => title.hidden)')
        ->keys("{$tabs} >> nth=0", 'ArrowRight')
        ->assertAttribute("{$tabs} >> nth=1", 'aria-selected', 'true')
        ->assertAttribute("{$tabs} >> nth=0", 'tabindex', '-1')
        ->assertScript('document.activeElement.textContent.trim()', 'Self-hosted')
        ->assertVisible('.doc-tabs [role="tabpanel"] >> nth=1')
        ->assertMissing('.doc-tabs [role="tabpanel"] >> nth=0')
        ->keys("{$tabs} >> nth=1", 'ArrowRight')
        ->assertAttribute("{$tabs} >> nth=0", 'aria-selected', 'true')
        ->keys("{$tabs} >> nth=0", 'End')
        ->assertAttribute("{$tabs} >> nth=1", 'aria-selected', 'true')
        ->assertNoJavaScriptErrors();

    $page->refresh()
        ->assertAttribute("{$tabs} >> nth=1", 'aria-selected', 'true')
        ->assertVisible('.doc-tabs [role="tabpanel"] >> nth=1');
});

it('restores the chosen tab when two tabs share a title', function (): void {
    $page = $this->visit('/help/components/repeated')->resize(1280, 900);
    $tabs = '.doc-tabs [role="tablist"] [role="tab"]';

    $page->assertAttribute("{$tabs} >> nth=0", 'aria-selected', 'true')
        ->click("{$tabs} >> nth=1")
        ->assertAttribute("{$tabs} >> nth=1", 'aria-selected', 'true');

    $page->refresh()
        ->assertAttribute("{$tabs} >> nth=1", 'aria-selected', 'true')
        ->assertAttribute("{$tabs} >> nth=0", 'aria-selected', 'false')
        ->assertNoJavaScriptErrors();
});

it('opens the tab that holds the heading a link points to', function (): void {
    $tabs = '.doc-tabs [role="tablist"] [role="tab"]';
    $panels = '.doc-tabs [role="tabpanel"]';

    $url = $this->visit('/help/components/repeated')->script('location.origin + location.pathname');
    $page = $this->visit("{$url}#second-option-heading")->resize(1280, 900);

    $page->assertAttribute("{$tabs} >> nth=1", 'aria-selected', 'true')
        ->assertVisible("{$panels} >> nth=1")
        ->click("{$tabs} >> nth=0")
        ->assertMissing("{$panels} >> nth=1")
        ->script("location.hash = 'top'; location.hash = 'second-option-heading';");

    $page->wait(0.2)
        ->assertAttribute("{$tabs} >> nth=1", 'aria-selected', 'true')
        ->assertVisible("{$panels} >> nth=1")
        ->assertNoJavaScriptErrors();
});

it('draws the page menu with the shared row, icon and corner spec', function (): void {
    $page = $this->visit('/help/components/directives')->resize(1280, 900);

    $page->click('button[aria-label="More page actions"]')->assertVisible('[data-page-menu]');

    expect($page->script(<<<'JS'
        (() => {
            const menu = document.querySelector('[data-page-menu]');
            const rows = [...menu.querySelectorAll('[data-page-action]')];
            const unique = (values) => [...new Set(values)];

            return {
                actions: rows.map((row) => row.dataset.pageAction),
                rows: unique(rows.map((row) => Math.round(row.getBoundingClientRect().height))),
                icons: unique(rows.map((row) => Math.round(row.querySelector('svg').getBoundingClientRect().width))),
                panelRadius: getComputedStyle(menu).borderRadius,
                rowRadius: unique(rows.map((row) => getComputedStyle(row).borderRadius)),
            };
        })()
        JS))->toBe([
        'actions' => ['markdown', 'chatgpt', 'claude'],
        'rows' => [32],
        'icons' => [16],
        'panelRadius' => '10px',
        'rowRadius' => ['6px'],
    ]);

    $page->assertAttribute('[data-page-action="chatgpt"]', 'target', '_blank')
        ->keys('button[aria-label="More page actions"]', 'Escape')
        ->assertMissing('[data-page-menu]')
        ->assertNoJavaScriptErrors();
});

it('returns focus to the menu trigger when the page menu closes from the keyboard', function (): void {
    $trigger = 'button[aria-label="More page actions"]';
    $page = $this->visit('/help/components/directives')->resize(1280, 900);

    $page->click($trigger)
        ->assertVisible('[data-page-menu]')
        ->script('document.querySelector(\'[data-page-action="markdown"]\').focus()');

    $page->keys('[data-page-action="markdown"]', 'Escape')
        ->assertMissing('[data-page-menu]')
        ->assertScript('document.activeElement.matches(\'button[aria-label="More page actions"]\')');

    $page->click($trigger)
        ->assertVisible('[data-page-menu]')
        ->script('document.querySelector(\'[data-page-action="claude"]\').focus()');

    $page->keys('[data-page-action="claude"]', 'Tab')
        ->assertMissing('[data-page-menu]');

    $page->keys($trigger, 'Enter')
        ->assertVisible('[data-page-menu]')
        ->click($trigger)
        ->wait(0.2)
        ->assertMissing('[data-page-menu]')
        ->assertNoJavaScriptErrors();
});

it('copies the page markdown to the clipboard and says so', function (): void {
    $permissions = Playwright::defaultBrowserType() === BrowserType::SAFARI ? ['clipboard-read'] : ['clipboard-read', 'clipboard-write'];
    $page = $this->visit('/help/components/directives', ['permissions' => $permissions])->resize(1280, 900);

    $page->click('[data-page-action="copy"]')
        ->assertSeeIn('[data-page-action="copy"]', 'Copied')
        ->assertScript('document.querySelector("[data-page-copy-status]").textContent', 'Copied')
        ->assertScript('(async () => (await navigator.clipboard.readText()) === (await (await fetch(location.pathname + ".md")).text()))()')
        ->assertNoJavaScriptErrors();
});

it('takes a no answer with a comment and thanks the reader without a reload', function (): void {
    config(['honeypot.enabled' => true]);

    $page = $this->visit('/help/components/directives')->resize(1280, 900);

    $page->script('window.feedbackPageMarker = true');

    $page->wait(1.2)
        ->assertMissing('#doc-feedback-comment-input')
        ->assertSeeIn('#doc-feedback-question', __('cloud::docs.feedback.question'))
        ->click('[data-feedback-answer="no"]')
        ->assertAttribute('[data-feedback-answer="no"]', 'aria-expanded', 'true')
        ->assertVisible('#doc-feedback-comment-input')
        ->assertScript('document.activeElement.id', 'doc-feedback-comment-input')
        ->click('[data-feedback-answer="no"]')
        ->assertAttribute('[data-feedback-answer="no"]', 'aria-expanded', 'false')
        ->assertMissing('#doc-feedback-comment-input')
        ->click('[data-feedback-answer="no"]')
        ->assertVisible('#doc-feedback-comment-input')
        ->assertScript('document.activeElement.id', 'doc-feedback-comment-input')
        ->type('#doc-feedback-comment-input', 'The role table is missing.')
        ->click('[data-feedback-send]')
        ->assertSeeIn('[data-feedback-thanks]', __('cloud::docs.feedback.thanks'))
        ->assertScript('document.activeElement.matches("[data-feedback-thanks]")')
        ->assertMissing('[data-feedback-answer="no"]')
        ->assertMissing('#doc-feedback-comment-input')
        ->assertScript('window.feedbackPageMarker', true)
        ->assertNoJavaScriptErrors();

    $page->navigate('/help/components/other')->assertSee('Other body.')->wait(0.5);

    $feedback = DocFeedback::query()->sole();

    expect($feedback->path)->toBe('help/components/directives')
        ->and($feedback->locale)->toBe('en')
        ->and($feedback->helpful)->toBeFalse()
        ->and($feedback->comment)->toBe('The role table is missing.');
});

it('takes a yes answer in one click', function (): void {
    config(['honeypot.enabled' => true]);

    $page = $this->visit('/help/components/directives')->resize(1280, 900);

    $page->wait(1.2)
        ->click('[data-feedback-answer="yes"]')
        ->assertSeeIn('[data-feedback-thanks]', __('cloud::docs.feedback.thanks'))
        ->assertScript('document.activeElement.matches("[data-feedback-thanks]")')
        ->assertMissing('[data-feedback-answer="yes"]')
        ->assertNoJavaScriptErrors();

    $feedback = DocFeedback::query()->sole();

    expect($feedback->helpful)->toBeTrue()
        ->and($feedback->comment)->toBeNull();
});

it('counts a no the reader never sent when they leave the page', function (): void {
    config(['honeypot.enabled' => true]);

    $page = $this->visit('/help/components/directives')->resize(1280, 900);

    $page->wait(1.2)
        ->click('[data-feedback-answer="no"]')
        ->type('#doc-feedback-comment-input', 'The steps skip the role choice.')
        ->navigate('/help/components/other')
        ->assertSee('Other body.')
        ->wait(0.5);

    $feedback = DocFeedback::query()->sole();

    expect($feedback->path)->toBe('help/components/directives')
        ->and($feedback->helpful)->toBeFalse()
        ->and($feedback->comment)->toBe('The steps skip the role choice.');
});

it('passes the accessibility check on an article with every directive', function (string $theme, int $width, int $height): void {
    $page = $this->visit('/help/components/directives')->{$theme}()->resize($width, $height);

    $page->assertVisible('.doc-callout-who')
        ->assertVisible('.doc-steps')
        ->assertVisible('.doc-tabs [role="tablist"]')
        ->assertVisible('.doc-card')
        ->click('button[aria-label="More page actions"]')
        ->assertVisible('[data-page-menu]')
        ->wait(0.3)
        ->assertScript('(() => { const box = document.querySelector("[data-page-menu]").getBoundingClientRect(); return box.left >= 0 && box.right <= window.innerWidth; })()')
        ->assertNoAccessibilityIssues()
        ->assertNoJavaScriptErrors();
})->with(['inLightMode', 'inDarkMode'])->with([
    'desktop' => [1280, 900],
    'phone' => [393, 851],
]);

it('keeps prose to a readable measure and gives tables and code the whole column', function (): void {
    $page = $this->visit('/help/components/directives')->resize(1440, 900);

    expect($page->script(<<<'JS'
        (() => {
            const article = document.getElementById('documentation-content');
            const paragraph = [...article.querySelectorAll(':scope > p')].find((p) => p.textContent.startsWith('An import reads'));
            const lines = {};
            const text = paragraph.firstChild;

            for (let index = 0; index < text.length; index++) {
                const range = document.createRange();
                range.setStart(text, index);
                range.setEnd(text, index + 1);
                const top = Math.round(range.getClientRects()[0]?.top ?? -1);
                lines[top] = (lines[top] ?? 0) + 1;
            }

            const full = Object.values(lines).slice(0, -1);
            const width = (selector) => Math.round(article.querySelector(selector).getBoundingClientRect().width);
            const leading = (selector) => {
                const style = getComputedStyle(document.querySelector(selector));

                return Math.round(parseFloat(style.lineHeight) / parseFloat(style.fontSize) * 10) / 10;
            };

            return {
                measured: full.every((count) => count >= 60 && count <= 80),
                table: width(':scope > .doc-table') === Math.round(article.getBoundingClientRect().width),
                code: width(':scope > .code-block-wrapper') === Math.round(article.getBoundingClientRect().width),
                wider: width(':scope > .doc-table') > paragraph.getBoundingClientRect().width,
                scrolls: getComputedStyle(article.querySelector(':scope > .doc-table')).overflowX,
                region: [...article.querySelectorAll(':scope > .doc-table')].every((box) => box.role === 'region' && box.tabIndex === 0 && box.ariaLabel === 'Table, scrolls sideways'),
                h1: leading('main h1'),
                h2: leading('#documentation-content h2'),
            };
        })()
        JS))->toBe([
        'measured' => true,
        'table' => true,
        'code' => true,
        'wider' => true,
        'scrolls' => 'auto',
        'region' => true,
        'h1' => 1.2,
        'h2' => 1.3,
    ]);
});

it('opens the table of contents from a sticky bar anywhere on a phone and lands headings below it', function (): void {
    $page = $this->visit('/help/components/directives')->resize(390, 844);

    $page->assertScript('[...document.querySelectorAll(\'nav[aria-label="Breadcrumb"] a, nav[aria-label="Breadcrumb"] [aria-current]\')].filter((crumb) => crumb.checkVisibility()).map((crumb) => crumb.textContent.trim()).join("|")', 'Components')
        ->script('window.scrollTo(0, document.documentElement.scrollHeight)');

    $page->wait(0.3)
        ->assertScript('(() => { const bar = document.querySelector("[data-docs-toc-bar] summary").getBoundingClientRect(); return bar.top >= document.querySelector("header").getBoundingClientRect().bottom && bar.bottom < 140; })()')
        ->click('[data-docs-toc-bar] summary')
        ->assertVisible('[data-docs-toc-bar] ul');

    expect($page->script('[...document.querySelectorAll("[data-docs-toc-bar] ul a")].map((link) => link.getAttribute("href"))'))
        ->toBe($page->script('[...document.querySelectorAll("#docs-toc a")].map((link) => link.getAttribute("href"))'))
        ->toHaveCount(3);

    $page->click('[data-docs-toc-bar] ul a >> nth=1')
        ->wait(1)
        ->assertMissing('[data-docs-toc-bar] ul')
        ->assertScript('(() => { const heading = document.getElementById(document.querySelectorAll("#docs-toc a")[1].getAttribute("href").slice(1)).closest("h2").getBoundingClientRect(); return heading.top >= document.querySelector("[data-docs-toc-bar]").getBoundingClientRect().bottom && heading.top < 400; })()')
        ->assertNoJavaScriptErrors();
});

it('links each target once per landmark of the article frame, sets no text under 11px and gives every control a 24px target', function (int $width, int $height): void {
    $page = $this->visit('/help/components/directives')->resize($width, $height);

    expect($page->script(<<<'JS'
        (() => {
            const shown = (element) => element.checkVisibility() && !element.closest('.sr-only');
            const main = document.querySelector('main');
            const seen = new Set();
            const duplicates = [];

            main.querySelectorAll('a[href]').forEach((link) => {
                if (!shown(link) || link.closest('#documentation-content')) {
                    return;
                }

                const landmark = link.closest('nav, aside, form, main');
                const key = `${landmark.tagName} ${landmark.getAttribute('aria-label') ?? ''} ${link.href}`;

                if (seen.has(key)) {
                    duplicates.push(key);
                }

                seen.add(key);
            });

            const small = [...main.querySelectorAll('*')]
                .filter((element) => shown(element) && [...element.childNodes].some((node) => node.nodeType === Node.TEXT_NODE && node.textContent.trim() !== ''))
                .filter((element) => parseFloat(getComputedStyle(element).fontSize) < 11)
                .map((element) => element.textContent.trim().slice(0, 30));

            const tight = [...main.querySelectorAll('a[href], button, summary')]
                .filter((control) => shown(control) && !control.closest('.prose-docs'))
                .filter((control) => control.getBoundingClientRect().height < 24 || control.getBoundingClientRect().width < 24)
                .map((control) => control.textContent.trim().slice(0, 30));

            return { duplicates, small, tight };
        })()
        JS))->toBe(['duplicates' => [], 'small' => [], 'tight' => []]);
})->with([
    'desktop' => [1440, 900],
    'phone' => [390, 844],
]);

it('closes the phone contents when focus tabs out of it, so the next control is not covered', function (): void {
    $page = $this->visit('/help/components/directives')->resize(390, 844);

    $page->click('[data-docs-toc-bar] summary')
        ->assertVisible('[data-docs-toc-bar] ul')
        ->script('document.querySelector("[data-docs-toc-bar] ul li:last-child a").focus()');

    $page->keys('[data-docs-toc-bar] ul li:last-child a', 'Tab')
        ->wait(0.5)
        ->assertScript('document.querySelector("[data-docs-toc-bar] details").open', false)
        ->assertScript(<<<'JS'
            (() => {
                const focused = document.activeElement;
                const box = focused.getBoundingClientRect();
                const top = document.elementFromPoint(box.left + box.width / 2, box.top + Math.min(box.height, 20) / 2);

                return !focused.closest('[data-docs-toc-bar]') && focused !== document.body && focused.contains(top);
            })()
        JS, true)
        ->assertNoJavaScriptErrors();
});
