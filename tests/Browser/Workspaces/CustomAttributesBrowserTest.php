<?php

declare(strict_types=1);

use App\Models\CustomAttribute;
use App\Models\User;
use App\Web\Attributes\Controllers\AttributeController;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;

mutates(AttributeController::class);

it('picks the record type from a menu above the fields and keeps the name column and row menus on a phone screen', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $menuAboveFields = '(() => { const menu = document.querySelector(".fi-page-content .fi-page-sub-navigation-dropdown").getBoundingClientRect(); const table = document.querySelector(".fi-page-content .fi-ta").getBoundingClientRect(); return menu.bottom <= table.top; })()';
    $nameColumnReadable = '(() => { const header = [...document.querySelectorAll(".fi-page-content .fi-ta *")].find((element) => getComputedStyle(element).display === "grid"); return header.children[1].getBoundingClientRect().width >= 150; })()';
    $rowMenusOnScreen = '(() => { const menus = [...document.querySelectorAll(".fi-page-content .fi-ta .fi-ac-icon-btn-group")]; return menus.length > 0 && menus.every((menu) => menu.getBoundingClientRect().right <= window.innerWidth); })()';
    $pickPeople = '[...document.querySelectorAll(".fi-page-content .fi-page-sub-navigation-dropdown .fi-dropdown-list-item")].find((item) => item.innerText.trim() === "People").click()';
    $menuLabel = 'document.querySelector(".fi-page-content .fi-page-sub-navigation-dropdown .fi-btn").innerText.trim()';

    $page = visitAs($user, "/app/{$workspace->slug}/workspace/custom-attributes?currentEntityType=company", 390, 844)
        ->assertScript($menuAboveFields, true)
        ->assertScript($menuLabel, 'Companies')
        ->assertScript($nameColumnReadable, true)
        ->assertScript($rowMenusOnScreen, true)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);

    $page->script($pickPeople);

    $page->wait(1.2)
        ->assertScript($menuLabel, 'People')
        ->assertScript('new URLSearchParams(location.search).get("currentEntityType")', 'people')
        ->assertNoJavaScriptErrors();
});

it('keeps the color of an option with no color yet on one line', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $field = CustomAttribute::forceCreate([
        'tenant_id' => $workspace->id,
        'code' => 'pipeline_stage',
        'name' => 'Pipeline stage',
        'type' => 'select',
        'entity_type' => 'company',
        'sort_order' => 50,
        'active' => true,
        'system_defined' => false,
        'settings' => new CustomAttributeSettingsData(enable_option_colors: true),
    ]);

    $field->options()->forceCreate([
        'custom_attribute_id' => $field->id,
        'tenant_id' => $workspace->id,
        'name' => 'Qualified',
        'sort_order' => 1,
    ]);

    $openEdit = '[...document.querySelectorAll(".fi-page-content .fi-ta-row")].find((row) => row.innerText.includes("Pipeline stage")).querySelector("button[wire\\\\:click*=editField]").click()';
    $colorCell = 'document.querySelector(".fi-modal table tbody tr .fi-select-input-value-ctn > span")';

    $page = visitAs($user, "/app/{$workspace->slug}/workspace/custom-attributes?currentEntityType=company", 1440, 900);

    $page->script($openEdit);

    $page->wait(1.5)
        ->assertScript("{$colorCell}.innerText.trim()", 'No color')
        ->assertScript("{$colorCell}.getBoundingClientRect().height <= parseFloat(getComputedStyle({$colorCell}).lineHeight)", true)
        ->assertNoJavaScriptErrors();
});
