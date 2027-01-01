<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Note;
use App\Models\People;

it('lists every linked record from the count in the relations column and closes without opening the row', function (): void {
    $this->withVite();

    $owner = companiesOwner();
    $workspace = $owner->currentWorkspace;
    $note = Note::factory()->recycle([$owner, $workspace])->create(['title' => 'Quarterly review']);
    $company = Company::factory()->recycle([$owner, $workspace])->create(['name' => 'Northwind Traders']);
    $note->companies()->attach($company);
    $note->people()->attach(People::factory()->count(3)->recycle([$owner, $workspace])->create());

    $row = companyListRow('Quarterly review');
    $count = byRole('button', 'Show all 4 linked records');
    $menu = '[role=menu]';
    $links = "[...document.querySelectorAll('[role=menu] [role=menuitem] a')].filter((link) => link.checkVisibility()).length";

    visitAs($owner, "/app/{$workspace->slug}/notes/list", 1440, 900)
        ->assertSeeIn($row, 'Northwind Traders')
        ->assertSeeIn($count, '+3')
        ->assertAttributeContains("{$row} >> ".byRole('link', 'Northwind Traders'), 'href', "/companies/{$company->getKey()}")
        ->click($count)
        ->assertVisible($menu)
        ->assertScript($links, 4)
        ->assertAttribute($count, 'aria-expanded', 'true')
        ->keys(':focus', 'Escape')
        ->assertMissing($menu)
        ->assertScript(focusedName(), 'Show all 4 linked records')
        ->click($count)
        ->assertVisible($menu)
        ->click(byRole('heading', 'Notes'))
        ->assertMissing($menu)
        ->assertMissing('[role=dialog]')
        ->assertNoJavaScriptErrors();
});
