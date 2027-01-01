<?php

declare(strict_types=1);

use App\Models\Opportunity;

beforeEach(function (): void {
    $this->withVite();
    $this->owner = companiesOwner();
    $this->home = "/app/{$this->owner->currentWorkspace->slug}";
});

it('drops the previous page heading when the next page has none', function (): void {
    openCompaniesList($this->owner)
        ->assertVisible(inRole('navigation', 'Topbar', byRole('heading', 'Companies')))
        ->click(inRole('navigation', 'Sidebar navigation', byRole('link', 'Home')))
        ->assertPathIs($this->home)
        ->assertMissing(inRole('navigation', 'Topbar', 'internal:role=heading'))
        ->assertScript('performance.getEntriesByType("navigation").length', 1)
        ->assertNoJavaScriptErrors();
});

it('names the kind of record in the top bar of a phone while the full name shows below it', function (): void {
    $opportunity = Opportunity::factory()->recycle([$this->owner, $this->owner->currentWorkspace])->create(['name' => 'Apple Developer Program']);
    $name = "[...document.querySelectorAll('main *')].find((element) => element.checkVisibility() && element.children.length === 0 && element.innerText?.trim() === 'Apple Developer Program')";
    $topbar = "[...document.querySelectorAll('nav[aria-label=Topbar] :is(h1, h1 ~ *, :has(~ h1))')].filter((element) => element.checkVisibility() && element.getBoundingClientRect().width > 1).map((element) => element.innerText.trim())";

    $page = visitAs($this->owner, "{$this->home}/opportunities/{$opportunity->getKey()}", 393, 852)
        ->assertScript("{$name} !== undefined", true)
        ->assertScript("{$topbar}.includes('Opportunity')", true)
        ->assertScript("{$topbar}.includes('Apple Developer Program')", false)
        ->assertScript("(() => { const name = {$name}; return name.scrollWidth <= name.clientWidth && name.scrollHeight <= name.clientHeight; })()", true);

    $page->script("(() => { document.querySelector('main').style.paddingBottom = '60rem'; window.scrollTo(0, 400); })()");

    $page->assertScript("{$topbar}.includes('Opportunity')", false)
        ->assertScript("{$topbar}.includes('Apple Developer Program')", true)
        ->resize(1440, 900)
        ->assertVisible(inRole('navigation', 'Topbar', byRole('link', 'Opportunities')))
        ->assertNoJavaScriptErrors();

    expect(boxOf($page, inRole('navigation', 'Topbar', byRole('link', 'Opportunities')))['width'])->toBeGreaterThan(28.0);
});
