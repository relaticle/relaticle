<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\People;
use App\Web\Records\Controllers\RecordFormController;
use Illuminate\Support\Facades\DB;

mutates(RecordFormController::class);

it('makes a company from the form of a person and saves neither before its own button', function (): void {
    $owner = companiesOwner();
    $workspace = $owner->currentWorkspace;
    $company = seedCompanies($owner, ['Globex'])['Globex'];
    $person = People::factory()->recycle([$owner, $workspace])->for($company)->create(['name' => 'Maya Patel']);

    $this->withVite();
    config()->set('relaticle.features.react_pages', [$workspace->getKey()]);

    $page = visitAs($owner, "/app/{$workspace->slug}/people/{$person->getKey()}", 1440, 900)
        ->click(byRole('button', 'Edit'))
        ->click(inRole('dialog', 'Edit Maya Patel', byRole('button', 'Create Company')))
        ->assertVisible(byRole('heading', 'Create Company'))
        ->keys(inRole('dialog', 'Create Company', 'internal:role=textbox >> nth=0'), 'Escape')
        ->assertMissing(byRole('heading', 'Create Company'))
        ->assertVisible(byRole('heading', 'Edit Maya Patel'));

    expect(Company::query()->withoutGlobalScopes()->whereBelongsTo($workspace)->count())->toBe(1);

    $page->click(inRole('dialog', 'Edit Maya Patel', byRole('button', 'Create Company')))
        ->type(inRole('dialog', 'Create Company', 'internal:role=textbox >> nth=0'), 'Meridian Labs')
        ->click(inRole('dialog', 'Create Company', byRole('button', 'Create')))
        ->assertMissing(byRole('heading', 'Create Company'))
        ->assertSeeIn(byRole('dialog', 'Edit Maya Patel'), 'Meridian Labs');

    expect($person->refresh()->company_id)->toBe($company->getKey());

    $page->click(inRole('dialog', 'Edit Maya Patel', byRole('button', 'Save changes')))
        ->assertMissing(byRole('heading', 'Edit Maya Patel'))
        ->assertScript(termValues('Company'), ['Meridian Labs', 'Meridian Labs'])
        ->assertNoJavaScriptErrors();

    expect($person->refresh()->company()->withoutGlobalScopes()->value('name'))->toBe('Meridian Labs');
});

it('takes a tag at its comma when the keyboard names no key, as on an Android phone', function (): void {
    $owner = companiesOwner();
    $workspace = $owner->currentWorkspace;
    $segments = companyAttribute($owner, 'segments', 'Segments', 'tags-input');
    $company = seedCompanies($owner, ['Globex'])['Globex'];

    $this->withVite();
    config()->set('relaticle.features.react_pages', [$workspace->getKey()]);

    visitAs($owner, "/app/{$workspace->slug}/companies/{$company->getKey()}", 1440, 900)
        ->click(byRole('button', 'Edit'))
        ->fill(inRole('dialog', 'Edit Globex', 'input[list]'), 'Retail,')
        ->assertScript('document.querySelector("[role=dialog] input[list]").value', '')
        ->click(inRole('dialog', 'Edit Globex', byRole('button', 'Save changes')))
        ->assertMissing(byRole('heading', 'Edit Globex'))
        ->assertNoJavaScriptErrors();

    expect(json_decode((string) DB::table('custom_attribute_values')->where('entity_id', $company->getKey())->where('custom_attribute_id', $segments->getKey())->value('json_value')))->toBe(['Retail']);
});
