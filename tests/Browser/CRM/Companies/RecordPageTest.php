<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Filament\Concerns\HasRecordPageLayout;
use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Models\Company;
use App\Models\Favorite;
use App\Models\User;

mutates(ViewCompany::class, HasRecordPageLayout::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->owner = companiesOwner();
    $this->company = seedCompanies($this->owner, ['Northwind Traders'])['Northwind Traders'];
    $this->slug = $this->owner->currentWorkspace->slug;
});

it('heads the page with a link to the list and the name, and lines up the name row and its menu', function (): void {
    $page = openCompanyRecord($this->owner, $this->company)
        ->assertVisible(inRole('navigation', 'Topbar', byRole('heading', 'Northwind Traders')))
        ->assertAttribute(inRole('navigation', 'Topbar', byRole('link', 'Companies')), 'href', url("/app/{$this->slug}/companies"))
        ->assertScript(termValues('Name'), ['Northwind Traders']);

    $star = boxOf($page, byRole('button', 'Add to favorites'));
    $edit = boxOf($page, byRole('button', 'Edit'));
    $more = boxOf($page, byRole('button', 'Actions'));

    expect($star['x'])->toBeLessThan($edit['x'])
        ->and($edit['x'])->toBeLessThan($more['x'])
        ->and(abs(($star['y'] + $star['height'] / 2) - ($more['y'] + $more['height'] / 2)))->toBeLessThan(8.0);

    $page->script("Object.defineProperty(navigator, 'clipboard', { configurable: true, value: { writeText: () => Promise.resolve() } })");

    $page->click(byRole('button', 'Actions'))
        ->assertScript(visibleMenus(), [['Add to favorites', 'Copy page URL', 'Copy record ID', 'Delete record']])
        ->click(byRole('menuitem', 'Copy page URL'))
        ->assertSee('URL copied to clipboard')
        ->click(inRole('navigation', 'Topbar', byRole('link', 'Companies')))
        ->assertPathIs("/app/{$this->slug}/companies")
        ->assertNoJavaScriptErrors();
});

it('saves the edit form and shows the new values in the rail and the overview without a reload', function (): void {
    $dialog = 'Edit Northwind Traders';

    openCompanyRecord($this->owner, $this->company)
        ->assertScript(termValues('ICP'), ['No', 'No'])
        ->click(byRole('button', 'Edit'))
        ->assertVisible(inRole('dialog', $dialog, byRole('heading', $dialog)))
        ->type(inRole('dialog', $dialog, 'internal:role=textbox >> nth=0'), 'Northwind Holdings')
        ->click(inRole('dialog', $dialog, 'internal:role=switch'))
        ->click(inRole('dialog', $dialog, byRole('button', 'Save changes')))
        ->assertSee('Saved')
        ->assertMissing(inRole('dialog', $dialog, byRole('heading', $dialog)))
        ->assertVisible(inRole('navigation', 'Topbar', byRole('heading', 'Northwind Holdings')))
        ->assertScript(termValues('Name'), ['Northwind Holdings'])
        ->assertScript(termValues('ICP'), ['Yes', 'Yes'])
        ->assertScript('performance.getEntriesByType("navigation").length', 1)
        ->assertNoJavaScriptErrors();

    expect($this->company->refresh()->name)->toBe('Northwind Holdings');
});

it('asks before it deletes the company and lands on the list', function (): void {
    openCompanyRecord($this->owner, $this->company)
        ->click(byRole('button', 'Actions'))
        ->click(byRole('menuitem', 'Delete record'))
        ->click(inRole('alertdialog', 'Delete Northwind Traders', byRole('button', 'Delete')))
        ->assertSee('Deleted')
        ->assertPathIs("/app/{$this->slug}/companies")
        ->assertNoJavaScriptErrors();

    expect(Company::query()->withoutGlobalScopes()->withTrashed()->find($this->company->getKey())->trashed())->toBeTrue();
});

it('answers 404 for a company of another workspace', function (): void {
    $stranger = companiesMember($this->owner, WorkspaceRole::Member, 'Sam Stranger', 'sam.stranger@example.com');
    $foreign = Company::factory()->for(User::factory()->withWorkspace()->create(['name' => 'Olga Other', 'email' => 'olga.other@example.com'])->currentWorkspace)->create(['name' => 'Foreign Corp']);

    if (companiesUiIsReact()) {
        config()->set('relaticle.features.react_pages', [$stranger->currentWorkspace->getKey()]);
    }

    visitAs($stranger, "/app/{$this->slug}/companies/{$foreign->getKey()}", 1440, 900)
        ->assertSee('Page not found')
        ->assertDontSee('Foreign Corp');
});

it('shows a viewer the page without edit, create or delete', function (): void {
    $viewer = companiesMember($this->owner, WorkspaceRole::Viewer, 'Vera Viewer', 'vera.viewer@example.com');

    openCompanyRecord($viewer, $this->company)
        ->assertVisible(byRole('button', 'Add to favorites'))
        ->assertMissing(byRole('button', 'Edit'))
        ->assertMissing(byRole('button', 'New note'))
        ->assertMissing(byRole('button', 'New task'))
        ->click(byRole('button', 'Actions'))
        ->assertScript(visibleMenus(), [['Add to favorites', 'Copy page URL', 'Copy record ID']])
        ->assertNoJavaScriptErrors();
});

it('stars the company, shows it in the sidebar, takes it away from the menu and offers folders', function (): void {
    $favorites = fn (): array => Favorite::query()->withoutGlobalScopes()->whereBelongsTo($this->owner)->whereNotNull('record_id')->get(['record_id', 'parent_id'])->toArray();
    $sidebarLink = inRole('navigation', 'Sidebar navigation', byRole('link', 'Northwind Traders, Company'));

    $page = openCompanyRecord($this->owner, $this->company)
        ->assertMissing($sidebarLink)
        ->click(byRole('button', 'Add to favorites'))
        ->assertAttribute(byRole('button', 'Remove from favorites'), 'aria-pressed', 'true')
        ->assertVisible($sidebarLink)
        ->click(byRole('button', 'Actions'))
        ->click(byRole('menuitem', 'Remove from favorites'))
        ->assertAttribute(byRole('button', 'Add to favorites'), 'aria-pressed', 'false')
        ->assertMissing($sidebarLink);

    expect($favorites())->toBe([]);

    favoriteFolderFor($this->owner, $this->owner->currentWorkspace, 'Key accounts', 0);

    $page->navigate("/app/{$this->slug}/companies/{$this->company->getKey()}")
        ->click(byRole('button', 'Actions'))
        ->click(byRole('menuitem', 'Add to favorites'))
        ->assertScript('(() => { const menus = '.visibleMenus().'; return menus[menus.length - 1]; })()', ['No folder', 'Key accounts'])
        ->click(byRole('menuitem', 'Key accounts'))
        ->assertAttribute(byRole('button', 'Remove from favorites'), 'aria-pressed', 'true')
        ->assertNoJavaScriptErrors();

    $folder = Favorite::query()->withoutGlobalScopes()->where('name', 'Key accounts')->sole();

    expect($favorites())->toBe([['record_id' => $this->company->getKey(), 'parent_id' => $folder->getKey()]]);
});
