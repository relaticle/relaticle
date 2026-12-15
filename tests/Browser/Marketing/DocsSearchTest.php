<?php

declare(strict_types=1);

use Relaticle\Cloud\Docs\Models\DocSearchGap;

pest()->group('webkit');

beforeEach(function (): void {
    throw_unless(
        is_file(public_path('pagefind/pagefind.js')),
        RuntimeException::class,
        'Build the docs search index with the test feature flags first: RELATICLE_FEATURE_BILLING=false RELATICLE_FEATURE_EMAIL_INTEGRATION=true php artisan docs:search-records && node packages/Cloud/bin/build-docs-search.mjs public/pagefind',
    );
});

it('opens the visible selected result from the documentation search box', function (): void {
    $this->withVite();
    config()->set('documentation.public_url', '');
    $page = $this->visit('/help')->resize(393, 851);
    $trigger = 'button[aria-label="Search the docs"]';
    $input = '[role="combobox"]';
    $selected = '[role="option"][aria-selected="true"]';
    $settled = '(() => { const nav = document.querySelector("[x-ref=searchDialog] > nav"); return getComputedStyle(nav).opacity === "1" && nav.getAnimations({ subtree: true }).length === 0; })()';

    $page->click($trigger)
        ->fill($input, 'workspace')
        ->assertPresent($selected)
        ->assertScript($settled, true)
        ->assertNoAccessibilityIssues()
        ->keys($input, 'ArrowUp');

    expect($page->script(<<<'JS'
        (() => {
            const input = document.activeElement;
            const result = document.getElementById(input.getAttribute('aria-activedescendant'));
            const list = document.getElementById(input.getAttribute('aria-controls'));
            const last = [...list.querySelectorAll('[role="option"]')].at(-1);
            return result === last && result.getBoundingClientRect().bottom <= list.getBoundingClientRect().bottom + 1;
        })()
    JS))->toBeTrue();

    $destination = $page->attribute($selected, 'href');
    $page->keys($input, 'Enter')
        ->assertPathIs(parse_url($destination, PHP_URL_PATH))
        ->assertFragmentIs((string) parse_url($destination, PHP_URL_FRAGMENT));

    $page->click($trigger)
        ->fill($input, 'workspace')
        ->click("[role=\"option\"][href=\"{$destination}\"]")
        ->assertMissing('dialog:modal');

    $page->click($trigger)
        ->fill($input, 'workspace')
        ->assertPresent($selected)
        ->keys($input, 'ArrowUp')
        ->keys($input, 'Enter')
        ->assertMissing('dialog:modal')
        ->assertNoJavaScriptErrors();
});

it('opens the search with the words of a hub question and lists its page first', function (string $path): void {
    $this->withVite();
    config()->set('documentation.public_url', '');
    $page = $this->visit($path)->resize(1280, 900);
    $question = '[data-hub-question] >> nth=0';
    $search = $page->attribute($question, 'data-search');
    $answer = parse_url((string) $page->attribute($question, 'href'), PHP_URL_PATH);

    $page->click($question)
        ->assertPresent('dialog:modal')
        ->assertValue('[role="combobox"]', $search)
        ->assertPresent('[role="option"][aria-selected="true"]')
        ->assertPathIs($path)
        ->assertNoJavaScriptErrors();

    expect(parse_url((string) $page->attribute('[role="option"][aria-selected="true"]', 'href'), PHP_URL_PATH))->toBe($answer);
})->with(['/help', '/developers']);

it('narrows the results to the developer docs with the Developers filter', function (): void {
    $this->withVite();
    config()->set('documentation.public_url', '');
    $page = $this->visit('/help')->resize(393, 851);
    $input = '[role="combobox"]';
    $paths = 'JSON.stringify([...document.querySelectorAll(\'[role="option"]\')].map((option) => new URL(option.href).pathname.split("/")[1]))';

    $page->click('button[aria-label="Search the docs"]')
        ->fill($input, 'claude')
        ->assertPresent('[role="option"]');

    $all = json_decode((string) $page->wait(0.5)->script($paths), true);

    $page->click('[data-search-area="docs"]')
        ->assertAttribute('[data-search-area="docs"]', 'aria-pressed', 'true')
        ->assertAttribute('[data-search-area=""]', 'aria-pressed', 'false')
        ->assertScript('document.activeElement.getAttribute("role")', 'combobox');

    $developers = json_decode((string) $page->wait(0.5)->script($paths), true);

    expect($all)->toContain('help')
        ->and($all)->toContain('developers')
        ->and($developers)->not->toBeEmpty()
        ->and(array_unique($developers))->toBe(['developers']);

    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues();
});

it('keeps one gap for an unfiltered search that found nothing and none for a search with results or under an area filter', function (): void {
    $this->withVite();
    config()->set('documentation.public_url', '');
    $page = $this->visit('/help')->resize(393, 851);
    $input = '[role="combobox"]';

    $page->click('button[aria-label="Search the docs"]')
        ->fill($input, 'workspace')
        ->assertPresent('[role="option"]')
        ->wait(1.2)
        ->fill($input, 'Qxjv Wibblefrotz')
        ->assertMissing('[role="option"]')
        ->wait(1.2)
        ->fill($input, 'workspace')
        ->assertPresent('[role="option"]')
        ->fill($input, 'qxjv  wibblefrotz')
        ->assertMissing('[role="option"]')
        ->wait(1.2)
        ->click('[data-search-area="docs"]')
        ->assertAttribute('[data-search-area="docs"]', 'aria-pressed', 'true')
        ->fill($input, 'plorvik snazzlewump')
        ->assertMissing('[role="option"]')
        ->wait(1.2)
        ->assertNoJavaScriptErrors();

    expect(DocSearchGap::query()->get(['query', 'source', 'locale'])->toArray())
        ->toBe([['query' => 'qxjv wibblefrotz', 'source' => 'site', 'locale' => 'en']]);
});

it('shows each page once with its matching sections under it and no table syntax in a snippet', function (): void {
    $this->withVite();
    config()->set('documentation.public_url', '');
    $page = $this->visit('/help')->resize(393, 851);
    $rows = 'JSON.stringify([...document.querySelectorAll(\'[role="option"]\')].map((option) => ({ kind: option.dataset.searchRow, path: new URL(option.href).pathname, title: option.querySelector("[data-search-title]").textContent, page: option.querySelector("[data-search-page]")?.textContent ?? null, text: option.textContent.replace(/\\s+/g, " ").trim() })))';
    $count = 'document.querySelector("[x-ref=searchDialog] span[aria-live]").textContent';

    $page->click('button[aria-label="Search the docs"]')
        ->fill('[role="combobox"]', 'import csv')
        ->assertPresent('[data-search-row="section"]');

    $results = collect(json_decode((string) $page->wait(0.5)->script($rows), true));
    $pages = $results->where('kind', 'page');

    expect($results->first()['kind'])->toBe('page')
        ->and($pages->pluck('path')->duplicates())->toBeEmpty()
        ->and($results->every(fn (array $row, int $index): bool => $row['kind'] === 'page' || $results->take($index)->last(fn (array $earlier): bool => $earlier['kind'] === 'page')['path'] === $row['path']))->toBeTrue()
        ->and($results->pluck('text')->filter(fn (string $text): bool => str_contains($text, '|') || str_contains($text, ':::') || str_contains($text, '---')))->toBeEmpty()
        ->and($results->every(fn (array $row, int $index): bool => $row['kind'] === 'page' || $row['page'] === $results->take($index)->last(fn (array $earlier): bool => $earlier['kind'] === 'page')['title'].': '))->toBeTrue()
        ->and($page->script($count))->toBe($pages->count().' '.__('results'));

    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues();
});

it('finds the page that answers a typed question', function (string $locale, string $question): void {
    $this->withVite();
    config()->set('documentation.public_url', '');
    $path = ($locale === 'en' ? '' : "/{$locale}").'/help/import/update-existing-records';
    $page = $this->visit($path)->resize(393, 851);

    $page->click('button[aria-label="'.__('Search the docs', [], $locale).'"]')
        ->fill('[role="combobox"]', $question)
        ->assertPresent('[role="option"][data-search-row="page"][href$="'.$path.'"]')
        ->assertNoJavaScriptErrors();
})->with([
    'English' => ['en', 'how do I update records with a csv'],
    'German' => ['de', 'Wie könnte ich Einträge mit einer CSV aktualisieren?'],
    'Spanish' => ['es', '¿Podría usted actualizar registros con un CSV por favor?'],
    'French' => ['fr', "Comment puis-je mettre à jour des enregistrements avec un CSV s'il vous plaît ?"],
]);

it('names the search once and asks to search the docs from every area', function (string $path): void {
    $this->withVite();
    config()->set('documentation.public_url', '');
    $page = $this->visit($path)->resize(393, 851);

    $page->click('button[aria-label="Search the docs"]')
        ->assertAttribute('[role="combobox"]', 'placeholder', __('Search the docs'))
        ->assertScript('document.querySelector("[x-ref=searchDialog] > nav").hasAttribute("aria-label")', false)
        ->assertScript('document.querySelector("[role=listbox]").hasAttribute("aria-label")', false)
        ->assertNoJavaScriptErrors();
})->with(['/help', '/developers', '/developers/api']);

it('offers a signed-out reader one next step below the results', function (): void {
    $this->withVite();
    config()->set('documentation.public_url', '');
    $page = $this->visit('/help')->resize(393, 851);
    $input = '[role="combobox"]';
    $below = '(() => { const row = document.querySelector("[data-docs-assistants]"); const above = document.querySelector(%s); return row.compareDocumentPosition(above) === Node.DOCUMENT_POSITION_PRECEDING; })()';

    $page->click('button[aria-label="Search the docs"]')
        ->fill($input, 'import csv')
        ->assertPresent('[role="option"]')
        ->assertVisible('[data-docs-assistants]')
        ->assertScript(sprintf($below, '"#docs-search-results"'), true)
        ->assertVisible('[data-search-hints]')
        ->fill($input, 'plorvik snazzlewump')
        ->assertVisible('[data-search-empty]')
        ->assertVisible('[data-docs-assistants]')
        ->assertScript(sprintf($below, '"[data-search-empty]"'), true)
        ->assertMissing('[data-search-discord]')
        ->assertMissing('[data-search-hints]')
        ->fill($input, 'qx')
        ->assertVisible('[data-search-empty]')
        ->assertVisible('[data-search-discord]')
        ->assertMissing('[data-docs-assistants]')
        ->assertNoJavaScriptErrors();
});
