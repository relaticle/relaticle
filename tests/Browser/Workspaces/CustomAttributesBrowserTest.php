<?php

declare(strict_types=1);

use App\Web\Attributes\Controllers\AttributeController;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;

mutates(AttributeController::class);

beforeEach(function (): void {
    $this->withVite();
    $this->owner = companiesOwner();
    $this->settings = "/app/{$this->owner->currentWorkspace->slug}/workspace/custom-attributes?currentEntityType=company";
});

it('picks the record type from a menu above the fields and keeps the name column and row menus on a phone screen', function (): void {
    $list = 'main ul[aria-label="Custom attributes"]';
    $rows = "[...document.querySelectorAll('{$list} > li')]";

    $page = visitAs($this->owner, $this->settings, 390, 844)
        ->assertVisible(byRole('button', 'Companies'))
        ->assertScript("{$rows}.length > 0", true)
        ->assertScript("{$rows}.every((row) => { const box = row.getBoundingClientRect(); const menu = row.querySelector('button[aria-haspopup=menu]').getBoundingClientRect(); const name = row.children[1].getBoundingClientRect(); return name.width >= 150 && name.right <= menu.left && menu.right <= innerWidth && box.right <= innerWidth; })", true)
        ->assertScript('document.documentElement.scrollWidth <= innerWidth', true);

    $menu = boxOf($page, byRole('button', 'Companies'));

    expect($menu['y'] + $menu['height'])->toBeLessThanOrEqual(boxOf($page, $list)['y']);

    $page->click(byRole('button', 'Companies'))
        ->click(byRole('menuitem', 'People'))
        ->assertVisible(byRole('button', 'People'))
        ->assertSeeIn($list, 'Job Title')
        ->assertScript(queryValue('currentEntityType'), 'people')
        ->assertNoJavaScriptErrors();
});

it('keeps the color of an option with no color yet on one line', function (): void {
    companyAttribute($this->owner, 'pipeline_stage', 'Pipeline stage', 'select', ['Qualified'])
        ->update(['settings' => new CustomAttributeSettingsData(enable_option_colors: true)]);
    $color = "[...document.querySelectorAll('[role=dialog] [role=combobox]')].find((choice) => choice.innerText.trim() === 'No color')?.querySelector('span')";

    visitAs($this->owner, $this->settings, 1440, 900)
        ->click(byRole('button', 'Actions Pipeline stage'))
        ->click(byRole('menuitem', 'Edit'))
        ->assertValue(inRole('dialog', 'Edit attribute', byRole('textbox', 'Option')), 'Qualified')
        ->assertScript("{$color} !== undefined", true)
        ->assertScript("(() => { const text = {$color}; return text.getBoundingClientRect().height <= parseFloat(getComputedStyle(text).lineHeight) + 1; })()", true)
        ->assertNoJavaScriptErrors();
});
