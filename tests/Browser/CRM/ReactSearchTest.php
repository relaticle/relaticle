<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\User;
use App\Web\Records\Controllers\RecordTypesController;
use App\Web\Search\Controllers\SearchPageController;

mutates(SearchPageController::class, RecordTypesController::class);
pest()->group('webkit');

it('searches while a member types on a phone, and leads to records and to Rela without a new document', function (): void {
    $this->withVite();
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$workspace->getKey()]);
    $home = "/app/{$workspace->slug}";
    $company = Company::factory()->recycle([$user, $workspace])->create(['name' => 'Halden Solar']);
    Company::factory()->recycle([$user, $workspace])->create(['name' => 'Kovra Systems']);
    $field = byRole('searchbox', 'Search records');

    $page = visitAs($user, "{$home}/records", 320, 568)->assertNoJavaScriptErrors();
    $page->script('window.isSameDocument = true');

    $page->click(byRole('link', 'Search'))
        ->assertPathIs("{$home}/search")
        ->assertScript('document.activeElement.type', 'search')
        ->type($field, 'halden')
        ->assertSee('Halden Solar')
        ->assertDontSee('Kovra Systems')
        ->assertScript('location.search', '?q=halden')
        ->assertScript('document.documentElement.scrollWidth', 320)
        ->click('main a:has-text("Halden Solar")')
        ->assertPathIs("{$home}/companies/{$company->getKey()}")
        ->back()
        ->assertPathIs("{$home}/search")
        ->assertValue($field, 'halden')
        ->assertSee('Halden Solar')
        ->click('main a:has-text("Ask Rela")')
        ->assertPathIs("{$home}/chats")
        ->assertSeeIn('[data-chat-context="conversation"] [contenteditable="true"]', 'halden')
        ->click(byRole('link', 'Records'))
        ->assertSee('Recently opened')
        ->click(byRole('button', 'Create'))
        ->click(byRole('menuitem', 'Company'))
        ->assertPresent(byRole('dialog', 'Create Company'))
        ->assertScript('window.isSameDocument', true)
        ->assertNoJavaScriptErrors();
});
