<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\Opportunity;
use App\Web\Records\Controllers\RecordFieldController;
use App\Web\Records\Presenters\RecordPageDetails;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(RecordFieldController::class, RecordPageDetails::class);

beforeEach(function (): void {
    $this->owner = companiesOwner();
    $this->workspace = $this->owner->currentWorkspace;
    $this->actingAs($this->owner);
});

it('shows the current value and says why when someone else changed the field first', function (): void {
    $motto = inlineAttribute($this->workspace, 'motto');
    $company = Company::factory()->for($this->workspace)->create(['custom_attributes' => ['motto' => 'Ship it']]);
    $row = inlineRow('custom_attributes.motto');

    $page = openCompanyRecord($this->owner, $company)->click($row)->assertVisible("{$row} >> input");
    $company->fresh()->saveCustomAttributeValue($motto, 'Theirs');

    $page->fill("{$row} >> input", 'Mine')
        ->keys("{$row} >> input", 'Enter')
        ->assertSee('Someone else changed this field. Review the current value and try again.')
        ->assertSeeIn($row, 'Theirs')
        ->assertMissing("{$row} >> input")
        ->assertNoJavaScriptErrors();

    expect(inlineValue($company, $motto))->toBe('Theirs');
});

it('locks the details of a viewer, of a deleted record and of one automatic value, each with its reason', function (): void {
    inlineAttribute($this->workspace, 'synced', settings: ['read_only' => true]);
    $company = Company::factory()->for($this->workspace)->create(['custom_attributes' => ['synced' => 'ERP-9']]);
    $viewer = companiesMember($this->owner, WorkspaceRole::Viewer, 'Vera Viewer', 'vera.viewer@example.com');

    openCompanyRecord($this->owner, $company)
        ->assertVisible(byRole('button', "Filled in automatically, so it can't be edited here."))
        ->assertMissing(inlineRow('custom_attributes.synced'))
        ->assertVisible(inlineRow('account_owner_id'));

    openCompanyRecord($viewer, $company)
        ->assertSee('Your role can view records but not edit them.')
        ->assertMissing('[data-editable]')
        ->assertNoJavaScriptErrors();

    $company->delete();

    openCompanyRecord($this->owner, $company)
        ->assertSee('This record is deleted. Restore it to edit it.')
        ->assertMissing('[data-editable]')
        ->assertMissing(byRole('button', 'Edit'))
        ->click(byRole('button', 'Actions'))
        ->click(byRole('menuitem', 'Restore'))
        ->click(inRole('alertdialog', "Restore {$company->name}", byRole('button', 'Restore')))
        ->assertVisible(inlineRow('account_owner_id'))
        ->assertNoJavaScriptErrors();

    expect($company->refresh()->trashed())->toBeFalse();
});

it('moves an opportunity with one click on its stage bar, except on a phone and in the preview', function (): void {
    $stage = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'opportunity', 'stage')->load('options');
    [$first, $second] = $stage->options->take(2)->all();
    $opportunity = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind renewal', 'custom_attributes' => ['stage' => $first->getKey()]]);
    $held = fn (): string => (string) $opportunity->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($stage);
    $bar = byRole('button', $second->name);
    $url = "/app/{$this->workspace->slug}/opportunities";
    $this->withVite();

    visitAs($this->owner, "{$url}/{$opportunity->getKey()}", 393, 852)
        ->assertVisible(byRole('button', 'Move to'))
        ->assertMissing($bar);

    $page = visitAs($this->owner, "{$url}/{$opportunity->getKey()}", 1440, 900)->click($bar)
        ->assertAttribute($bar, 'aria-current', 'step');
    waitForDatabase($page, fn (): bool => $held() === (string) $second->getKey());
    expect($held())->toBe((string) $second->getKey());

    visitAs($this->owner, $url, 1440, 900)
        ->hover('main >> internal:text="Northwind renewal"s')
        ->click('main [data-preview-trigger]')
        ->assertSeeIn('[data-slot="record-preview"]', $second->name)
        ->assertMissing("[data-slot=\"record-preview\"] >> {$bar}")
        ->assertMissing('[data-slot="record-preview"] [data-editable]')
        ->assertNoJavaScriptErrors();
});

it('folds a list and a long text to one line, and shows the rest on a click', function (): void {
    $regions = inlineAttribute($this->workspace, 'regions', 'multi-select', ['North America', 'Latin America', 'Western Europe', 'Southeast Asia']);
    inlineAttribute($this->workspace, 'story', 'textarea');
    $company = Company::factory()->for($this->workspace)->create(['custom_attributes' => ['regions' => $regions->options->modelKeys(), 'story' => str_repeat('A long story about procurement. ', 8)]]);
    [$regionsRow, $storyRow] = [inlineRow('custom_attributes.regions'), inlineRow('custom_attributes.story')];

    $page = openCompanyRecord($this->owner, $company);
    $folded = boxOf($page, $storyRow)['height'];

    $page->assertVisible("{$regionsRow} >> ".byRole('button', '+3 more'))
        ->hover("{$regionsRow} >> ".byRole('button', '+3 more'))
        ->assertSeeIn('[data-slot=tooltip-content]', 'Southeast Asia')
        ->click("{$storyRow} >> ".byRole('button', 'Show all'))
        ->assertVisible("{$storyRow} >> ".byRole('button', 'Show less'));
    expect(boxOf($page, $storyRow)['height'])->toBeGreaterThan($folded * 2);

    $page->click("{$regionsRow} >> ".byRole('button', '+3 more'))
        ->assertMissing("{$regionsRow} >> input")
        ->assertVisible("{$regionsRow} >> internal:text=\"Southeast Asia\"s")
        ->assertNoJavaScriptErrors();
});

it('reads only in the details sheet of a phone', function (): void {
    inlineAttribute($this->workspace, 'motto');
    $company = Company::factory()->for($this->workspace)->create(['custom_attributes' => ['motto' => 'Ship it']]);

    openCompanyRecord($this->owner, $company, '', 393, 852)
        ->click(byRole('button', 'See and edit all details'))
        ->assertSeeIn(byRole('dialog', 'Details'), 'Ship it')
        ->assertMissing('[data-editable]')
        ->assertNoJavaScriptErrors();
});
