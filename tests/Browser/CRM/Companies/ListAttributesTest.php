<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Web\Attributes\Controllers\AttributeController;
use App\Web\Records\Controllers\RecordAutofillController;
use App\Web\Records\Controllers\RecordPageController;
use App\Web\Records\Controllers\RecordValueController;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\Enrichment\Agents\AutofillAgent;

mutates(
    RecordPageController::class,
    AttributeController::class,
    RecordAutofillController::class,
    RecordValueController::class,
);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->owner = companiesOwner();
    $this->companies = seedCompanies($this->owner, ['Acme Robotics', 'Globex']);
});

function newsAutofill(User $owner): void
{
    companyAttribute($owner, 'news', 'News', 'text')->update(['settings' => new CustomAttributeSettingsData(additional: ['autofill' => [
        'enabled' => true, 'type' => 'web_agent', 'prompt' => 'Find the latest news.', 'confidence' => true, 'new_options' => false,
    ]])]);
    AutofillAgent::fake(array_fill(0, 2, ['value' => 'Opened a second office.', 'confidence' => 0.9, 'reasoning' => 'The blog says so.', 'sources' => []]));
}

it('creates an attribute from the end of the header row and shows its column', function (): void {
    openCompaniesList($this->owner)
        ->click(byRole('button', 'Add column'))
        ->click(byRole('button', 'Create new attribute'))
        ->click(byRole('button', 'Create Number attribute'))
        ->type(inRole('dialog', 'Create new attribute', 'internal:role=textbox >> nth=0'), 'Seats')
        ->click(inRole('dialog', 'Create new attribute', byRole('button', 'Create attribute')))
        ->assertMissing(inRole('dialog', 'Create new attribute', byRole('button', 'Create attribute')))
        ->assertVisible('internal:role=columnheader[name="Seats"i]')
        ->assertNoJavaScriptErrors();

    expect(CustomAttribute::query()->withoutGlobalScopes()->where('entity_type', 'company')->where('name', 'Seats')->sole()->type)->toBe('number');
});

it('offers a member who may not manage fields no way to create an attribute', function (): void {
    $member = companiesMember($this->owner, WorkspaceRole::Member, 'Mia Member', 'mia.member@example.com');

    openCompaniesList($member)
        ->assertSee('Globex')
        ->assertScript("[...document.querySelectorAll('button')].some((button) => button.checkVisibility() && button.innerText.includes('Create new attribute'))", false)
        ->assertNoJavaScriptErrors();
});

it('asks before it fills a column with AI, then shows the values without a reload', function (): void {
    newsAutofill($this->owner);

    openCompaniesList($this->owner)
        ->click('internal:role=columnheader[name="News"i]')
        ->assertVisible(byRole('menuitem', 'AI autofill settings'))
        ->click(byRole('menuitem', 'Run AI autofill'))
        ->assertSee('By confirming the recalculation, 2 records will be updated.')
        ->click(byRole('button', 'Confirm'))
        ->assertSee('2 values are being recalculated')
        ->assertScript("[...document.querySelectorAll('table tbody tr')].filter((row) => row.innerText.includes('Opened a second office.')).length", 2)
        ->assertNoJavaScriptErrors();
});

it('opens the AI settings of a column at its header', function (): void {
    newsAutofill($this->owner);

    openCompaniesList($this->owner)
        ->click('internal:role=columnheader[name="News"i]')
        ->click(byRole('menuitem', 'AI autofill settings'))
        ->assertSee('Find the latest news.')
        ->assertNoJavaScriptErrors();
});

it('fills one cell with AI from the button that shows on hover', function (): void {
    newsAutofill($this->owner);

    openCompaniesList($this->owner)
        ->hover(companyListRow('Globex', 'internal:role=cell >> nth=6'))
        ->click(byRole('button', 'Run AI autofill'))
        ->assertSee('1 value is being recalculated')
        ->assertSee('Opened a second office.')
        ->rightClick('internal:text="Opened a second office."s')
        ->assertVisible(byRole('menuitem', 'Recalculate with AI'))
        ->assertVisible(byRole('menuitem', 'View confidence'))
        ->assertNoJavaScriptErrors();
});
