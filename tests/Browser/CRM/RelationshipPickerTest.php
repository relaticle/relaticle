<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Web\Records\Controllers\RecordFormController;
use Pest\Browser\Api\AwaitableWebpage;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Tests\Helpers\RecordFieldFixture;

mutates(RecordFormController::class);

pest()->group('webkit');

const CONTACTS = '#field-custom_attributes-contacts';

const RECORD_SEARCH = 'input[role=combobox]:focus';

beforeEach(function (): void {
    $this->withVite();

    $this->owner = companiesOwner();
    $this->workspace = $this->owner->currentWorkspace;

    [$this->contacts, $this->employer] = RecordFieldFixture::paired($this->workspace, 'company', 'people', 'contacts', 'employer', RelationshipCardinality::OneToMany);

    ['Acme Logistics' => $this->acme, 'Globex Freight' => $this->globex] = seedCompanies($this->owner, ['Acme Logistics', 'Globex Freight']);
    $this->nora = People::factory()->recycle([$this->owner, $this->workspace])->create(['name' => 'Nora Hale']);

    $this->actingAs($this->owner);
    TenantContextService::setTenantId($this->workspace->getKey());
    $this->globex->update(['custom_attributes' => ['contacts' => [$this->nora->getKey()]]]);
});

function openCompanyEditForm(Company $company): AwaitableWebpage
{
    return openCompanyRecord(test()->owner, $company)
        ->click(byRole('button', 'Edit'))
        ->assertVisible(CONTACTS);
}

function saveCompany(AwaitableWebpage $page, Company $company): void
{
    $page->click(byRole('button', 'Save changes'))
        ->assertMissing(byRole('dialog', "Edit {$company->name}"))
        ->assertNoJavaScriptErrors();
}

function linkedIn(string $field): string
{
    return "[...document.querySelectorAll('{$field} ~ div li')].map((chip) => chip.textContent.trim())";
}

function employerOf(People $person): mixed
{
    return People::query()->whereKey($person->getKey())->sole()->getCustomAttributeValue(test()->employer);
}

it('moves a record from its holder after the steal is confirmed from the keyboard', function (): void {
    $page = openCompanyEditForm($this->acme)
        ->keys(CONTACTS, 'Enter')
        ->assertVisible(RECORD_SEARCH)
        ->typeSlowly(RECORD_SEARCH, 'Nora', 10)
        ->assertScript(visibleNamesOf('option', 'Contacts'), ['Nora Hale'])
        ->assertScript("document.getElementById(document.activeElement.getAttribute('aria-controls'))?.getAttribute('role')", 'listbox')
        ->assertScript("document.getElementById(document.activeElement.getAttribute('aria-activedescendant'))?.innerText.trim()", 'Nora Hale')
        ->keys(RECORD_SEARCH, 'Enter')
        ->assertVisible(byRole('alertdialog', 'Move this record?'))
        ->keys(byRole('button', 'Move it here'), 'Enter')
        ->assertMissing(byRole('alertdialog', 'Move this record?'))
        ->assertScript(linkedIn(CONTACTS), ['Nora Hale'])
        ->assertVisible(RECORD_SEARCH)
        ->keys(RECORD_SEARCH, 'Escape');

    saveCompany($page, $this->acme);

    expect(employerOf($this->nora))->toBe([$this->acme->getKey()]);
});

it('puts the focus on the move button when it asks to move a record', function (): void {
    openCompanyEditForm($this->acme)
        ->keys(CONTACTS, 'Enter')
        ->assertScript(visibleNamesOf('option', 'Contacts'), ['Nora Hale'])
        ->keys(RECORD_SEARCH, ['ArrowDown', 'Enter'])
        ->assertVisible(byRole('alertdialog', 'Move this record?'))
        ->assertScript(focusedName(), 'Move it here')
        ->assertNoJavaScriptErrors();
});

it('moves a record from its holder after the steal is confirmed with the mouse', function (): void {
    $page = openCompanyEditForm($this->acme)
        ->click(CONTACTS)
        ->click(inRole('listbox', 'Contacts', byRole('option', 'Nora Hale')))
        ->assertSeeIn(byRole('alertdialog', 'Move this record?'), 'Nora Hale is already linked to Globex Freight.')
        ->assertScript(linkedIn(CONTACTS), [])
        ->click(byRole('button', 'Move it here'))
        ->assertScript(linkedIn(CONTACTS), ['Nora Hale'])
        ->assertVisible(RECORD_SEARCH);

    $page->keys(RECORD_SEARCH, 'Escape');
    saveCompany($page, $this->acme);

    expect(employerOf($this->nora))->toBe([$this->acme->getKey()]);
});

it('leaves the record with its holder when the steal is cancelled', function (): void {
    openCompanyEditForm($this->acme)
        ->click(CONTACTS)
        ->click(inRole('listbox', 'Contacts', byRole('option', 'Nora Hale')))
        ->click(byRole('button', 'Leave it where it is'))
        ->assertMissing(byRole('alertdialog', 'Move this record?'))
        ->assertScript(linkedIn(CONTACTS), [])
        ->assertVisible(RECORD_SEARCH)
        ->assertNoJavaScriptErrors();

    expect(employerOf($this->nora))->toBe([$this->globex->getKey()]);
});

it('removes a chip from the keyboard without opening the list', function (): void {
    $ivan = People::factory()->recycle([$this->owner, $this->workspace])->create(['name' => 'Ivan Petrov']);
    $this->acme->update(['custom_attributes' => ['contacts' => [$ivan->getKey()]]]);

    openCompanyEditForm($this->acme)
        ->assertScript(linkedIn(CONTACTS), ['Ivan Petrov'])
        ->assertScript("document.querySelector('".CONTACTS."').querySelector('button, a') === null", true)
        ->keys(byRole('button', 'Remove Ivan Petrov'), 'Enter')
        ->assertScript(linkedIn(CONTACTS), [])
        ->assertAttribute(CONTACTS, 'aria-expanded', 'false')
        ->assertVisible(CONTACTS.':focus')
        ->assertNoJavaScriptErrors();
});

it('links a one-way record from the keyboard and clears it with its own button', function (): void {
    $partner = RecordFieldFixture::record($this->workspace, 'company', 'people', 'partner', RelationshipCardinality::ManyToOne);
    $field = '#field-custom_attributes-partner';
    $clear = "{$field} ~ ".'[aria-label="Clear selection"]';
    $pick = fn (AwaitableWebpage $page): AwaitableWebpage => $page->keys($field, 'Enter')
        ->typeSlowly(RECORD_SEARCH, 'Nora', 10)
        ->assertScript(visibleNamesOf('option', 'Partner'), ['Nora Hale'])
        ->keys(RECORD_SEARCH, 'Enter')
        ->assertSeeIn($field, 'Nora Hale')
        ->assertVisible("{$field}:focus")
        ->assertVisible(byRole('combobox', 'Partner Nora Hale'));

    $page = $pick(openCompanyEditForm($this->acme)->assertScript("document.querySelector('{$field}').querySelector('button, a') === null", true))
        ->keys($clear, 'Enter')
        ->assertDontSeeIn($field, 'Nora Hale')
        ->assertMissing($clear);

    saveCompany($pick($page), $this->acme);

    expect(Company::query()->whereKey($this->acme->getKey())->sole()->getCustomAttributeValue($partner))->toBe([$this->nora->getKey()]);
});

it('marks a company without a logo with the company icon, never its initial', function (): void {
    $field = '#field-custom_attributes-employer';
    $marks = fn (string $selector): string => "[...document.querySelectorAll('{$selector}')].map((element) => [element.querySelector('[data-record-icon] svg') !== null, element.textContent.trim()].join(':'))";

    visitAs($this->owner, "/app/{$this->workspace->slug}/people/{$this->nora->getKey()}", 1440, 900)
        ->click(byRole('button', 'Edit'))
        ->assertVisible($field)
        ->assertScript($marks($field), ['true:Globex Freight'])
        ->click($field)
        ->assertScript($marks('[role=listbox][aria-label=Employer] [role=option]'), ['true:Globex Freight', 'true:Acme Logistics'])
        ->assertNoJavaScriptErrors();
});

it('marks an opportunity with the opportunity icon in the table cell, the chip and the options', function (): void {
    RecordFieldFixture::record($this->workspace, 'company', 'opportunity', 'renewals', RelationshipCardinality::ManyToMany, 'Renewals');
    $renewal = Opportunity::factory()->recycle([$this->owner, $this->workspace])->create(['name' => 'Fleet renewal']);
    Opportunity::factory()->recycle([$this->owner, $this->workspace])->create(['name' => 'Fleet renewal, second site']);
    $this->acme->update(['custom_attributes' => ['renewals' => [$renewal->getKey()]]]);

    $icon = fn (string $selector): string => "[...document.querySelectorAll('{$selector}')].filter((element) => element.textContent.includes('Fleet renewal')).map((element) => element.querySelector('[data-record-icon] svg') !== null)";
    $field = '#field-custom_attributes-renewals';

    openCompaniesList($this->owner)->assertScript($icon('td[data-column="custom_attributes.renewals"]'), [true]);

    openCompanyEditForm($this->acme)
        ->assertScript($icon("{$field} ~ div li"), [true])
        ->click($field)
        ->assertScript($icon('[role=listbox][aria-label=Renewals] [role=option]'), [true])
        ->assertNoJavaScriptErrors();
});

it('draws the chips of every record field alike', function (): void {
    RecordFieldFixture::record($this->workspace, 'company', 'people', 'partners', RelationshipCardinality::ManyToMany);
    $ivan = People::factory()->recycle([$this->owner, $this->workspace])->create(['name' => 'Ivan Petrov']);
    $this->acme->update(['custom_attributes' => ['contacts' => [$ivan->getKey()], 'partners' => [$ivan->getKey()]]]);

    $look = fn (string $field): string => "(() => { const style = getComputedStyle(document.querySelector('{$field} ~ div li')); return [style.height, style.fontSize, style.borderRadius, style.backgroundColor].join(' '); })()";

    $page = openCompanyEditForm($this->acme)->assertScript(linkedIn(CONTACTS), ['Ivan Petrov']);
    $contact = $page->script($look(CONTACTS));

    expect($contact)->toStartWith('24px 12px ')
        ->and($page->script($look('#field-custom_attributes-partners')))->toBe($contact);
    $page->assertNoJavaScriptErrors();
});

it('draws no chip for a linked record that was deleted and keeps its link through a reorder', function (): void {
    [$ivan, $gone, $lena] = People::factory()->count(3)->recycle([$this->owner, $this->workspace])
        ->sequence(['name' => 'Ivan Petrov'], ['name' => 'Gone Person'], ['name' => 'Lena Ortiz'])
        ->create();
    $this->acme->update(['custom_attributes' => ['contacts' => [$ivan->getKey(), $gone->getKey(), $lena->getKey()]]]);
    $gone->delete();

    $page = openCompanyEditForm($this->acme)
        ->assertScript(linkedIn(CONTACTS), ['Ivan Petrov', 'Lena Ortiz'])
        ->assertScript("document.querySelector('".CONTACTS."').parentElement.textContent.includes('{$gone->getKey()}')", false)
        ->click(byRole('button', 'Move Lena Ortiz earlier'))
        ->assertScript(linkedIn(CONTACTS), ['Lena Ortiz', 'Ivan Petrov']);

    saveCompany($page, $this->acme);

    expect(Company::query()->whereKey($this->acme->getKey())->sole()->getCustomAttributeValue($this->contacts))
        ->toEqualCanonicalizing([$lena->getKey(), $ivan->getKey(), $gone->getKey()])
        ->and(Company::query()->whereKey($this->acme->getKey())->sole()->getCustomAttributeValue($this->contacts)[0])->toBe($lena->getKey());
});

it('asks before it moves a record when the link is edited where it stands, and saves only after the answer', function (string $answer, string $holder): void {
    $row = inlineRow('custom_attributes.contacts');

    $page = openCompanyRecord($this->owner, $this->acme)
        ->click("{$row} >> ".byRole('button', 'Add Contacts'))
        ->click(byRole('option', 'Nora Hale'))
        ->click(inRole('alertdialog', 'Move this record?', byRole('button', $answer)))
        ->assertMissing(byRole('alertdialog', 'Move this record?'))
        ->click('main h2 >> internal:text="Highlights"s')
        ->assertMissing("{$row} >> [data-slot=combobox-trigger]")
        ->assertNoJavaScriptErrors();

    expect(collect(employerOf($this->nora))->first())->toBe($this->{$holder}->getKey());
})->with([
    'moved' => ['Move it here', 'acme'],
    'kept' => ['Leave it where it is', 'globex'],
]);
