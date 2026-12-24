<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Pest\Browser\Api\AwaitableWebpage;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RelationshipPicker\RelationshipPickerComponent;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Tests\Helpers\RecordFieldFixture;

mutates(RelationshipPickerComponent::class);

pest()->group('webkit');

const PICKER = '[data-surface="record-picker"]';

const PICKER_TRIGGER = '[data-surface="record-picker"] [role="combobox"]';

const PICKER_SEARCH = '[data-surface="record-picker"] input[type="text"]';

const PICKER_CHIPS = "[...document.querySelectorAll('[data-surface=\"record-picker\"] .fi-cf-record-chip')].map((chip) => chip.querySelector('[x-text=\"record.label\"]').innerText.trim()).join('|')";

beforeEach(function (): void {
    $this->withVite();

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->ownedWorkspaces()->first();

    [$this->contacts, $this->employer] = RecordFieldFixture::paired($this->workspace, 'company', 'people', 'contacts', 'employer', RelationshipCardinality::OneToMany);

    $this->acme = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Logistics']);
    $this->globex = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Globex Freight']);
    $this->nora = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Hale']);

    $this->actingAs($this->user);
    TenantContextService::setTenantId($this->workspace->getKey());
    $this->globex->update(['custom_attributes' => ['contacts' => [$this->nora->getKey()]]]);
});

function openCompanyEditForm(User $user, string $slug, Company $company): AwaitableWebpage
{
    return visitAs($user, "/app/{$slug}/companies/{$company->getKey()}", 1440, 900)
        ->click('.fi-record-rail .fi-ac-btn-action:has-text("Edit")')
        ->assertVisible(PICKER_TRIGGER);
}

function employerOf(People $person, CustomAttribute $employer): mixed
{
    return People::query()->whereKey($person->getKey())->sole()->getCustomAttributeValue($employer);
}

it('moves a record from its holder after the steal is confirmed from the keyboard', function (): void {
    $page = openCompanyEditForm($this->user, $this->workspace->slug, $this->acme)
        ->keys(PICKER_TRIGGER, 'Enter')
        ->assertScript("document.activeElement === document.querySelector('".PICKER_SEARCH."')", true)
        ->type(PICKER_SEARCH, 'Nora')
        ->assertScript("document.querySelectorAll('".PICKER." [role=option]').length", 1)
        ->assertScript("document.getElementById(document.querySelector('".PICKER_TRIGGER."').getAttribute('aria-controls'))?.getAttribute('role')", 'listbox')
        ->assertScript("document.getElementById(document.querySelector('".PICKER_SEARCH."').getAttribute('aria-activedescendant'))?.innerText.includes('Nora Hale')", true)
        ->keys(PICKER_SEARCH, 'Enter')
        ->assertSeeIn(PICKER, 'Move this record?')
        ->assertScript("document.querySelector('".PICKER." [role=alert]') !== null", true)
        ->assertScript('document.activeElement?.innerText.trim()', 'Move it here')
        ->keys('button:focus', 'Enter')
        ->assertScript(PICKER_CHIPS, 'Nora Hale')
        ->assertNoJavaScriptErrors();

    $page->click('Save changes')->assertScript('document.querySelector(\''.PICKER.'\') === null', true);

    expect(employerOf($this->nora, $this->employer))->toBe([$this->acme->getKey()]);
});

it('moves a record from its holder after the steal is confirmed with the mouse', function (): void {
    $page = openCompanyEditForm($this->user, $this->workspace->slug, $this->acme)
        ->click(PICKER_TRIGGER)
        ->click(PICKER.' [role=option]:has-text("Nora Hale")')
        ->assertSeeIn(PICKER.' [role=alert]', 'Nora Hale is already linked to Globex Freight.')
        ->assertScript(PICKER_CHIPS, '')
        ->click('Move it here')
        ->assertScript(PICKER_CHIPS, 'Nora Hale')
        ->assertScript("document.activeElement === document.querySelector('".PICKER_SEARCH."')", true)
        ->assertNoJavaScriptErrors();

    $page->click('Save changes')->assertScript('document.querySelector(\''.PICKER.'\') === null', true);

    expect(employerOf($this->nora, $this->employer))->toBe([$this->acme->getKey()]);
});

it('leaves the record with its holder when the steal is cancelled', function (): void {
    openCompanyEditForm($this->user, $this->workspace->slug, $this->acme)
        ->click(PICKER_TRIGGER)
        ->click(PICKER.' [role=option]:has-text("Nora Hale")')
        ->click('Leave it where it is')
        ->assertScript("document.querySelector('".PICKER." [role=alert]') === null", true)
        ->assertScript(PICKER_CHIPS, '')
        ->assertScript("document.activeElement === document.querySelector('".PICKER_SEARCH."')", true)
        ->assertNoJavaScriptErrors();

    expect(employerOf($this->nora, $this->employer))->toBe([$this->globex->getKey()]);
});

it('removes a chip from the keyboard without opening the panel', function (): void {
    $ivan = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ivan Petrov']);
    $this->acme->update(['custom_attributes' => ['contacts' => [$ivan->getKey()]]]);

    openCompanyEditForm($this->user, $this->workspace->slug, $this->acme)
        ->assertScript(PICKER_CHIPS, 'Ivan Petrov')
        ->assertScript("document.querySelector('".PICKER_TRIGGER."').querySelector('button, a') === null", true)
        ->keys(PICKER.' [aria-label="Remove Ivan Petrov"]', 'Enter')
        ->assertScript(PICKER_CHIPS, '')
        ->assertScript("Alpine.\$data(document.querySelector('".PICKER."')).open", false)
        ->assertNoJavaScriptErrors();
});

it('links a one-way record from the keyboard and clears it with its own button', function (): void {
    $partner = RecordFieldFixture::record($this->workspace, 'company', 'people', 'partner', RelationshipCardinality::ManyToOne);
    $trigger = '[role="combobox"][aria-label="Partner"]';
    $field = "document.querySelector('{$trigger}').closest('.fi-linked-records-field')";
    $options = "document.getElementById(document.querySelector('{$trigger}').getAttribute('aria-controls')).querySelectorAll('[role=option]').length";

    $page = openCompanyEditForm($this->user, $this->workspace->slug, $this->acme)
        ->assertScript("document.querySelector('{$trigger}').querySelector('button, a') === null", true)
        ->keys($trigger, 'Enter')
        ->type('input:focus', 'Nora')
        ->assertScript($options, 1)
        ->keys('input:focus', 'Enter')
        ->assertScript("{$field}.innerText.trim()", 'Nora Hale')
        ->assertScript("document.querySelector('{$trigger}').closest('[x-id]').querySelector('[aria-live]').textContent", 'Nora Hale selected')
        ->assertScript("document.activeElement === document.querySelector('{$trigger}')", true)
        ->keys(".fi-linked-records-field:has({$trigger}) [aria-label=\"Clear selection\"]", 'Enter')
        ->assertScript("{$field}.innerText.includes('Nora Hale')", false)
        ->keys($trigger, 'Enter')
        ->type('input:focus', 'Nora')
        ->assertScript($options, 1)
        ->keys('input:focus', 'Enter')
        ->assertNoJavaScriptErrors();

    $page->click('Save changes')->assertScript('document.querySelector(\''.PICKER.'\') === null', true);

    expect(Company::query()->whereKey($this->acme->getKey())->sole()->getCustomAttributeValue($partner))->toBe([$this->nora->getKey()]);
});

it('marks a company without a logo with the company icon, never its initial', function (): void {
    $mark = fn (string $selector): string => "[...document.querySelectorAll('{$selector}')].map((element) => [element.querySelector('[data-record-icon] svg') !== null, element.innerText.trim()].join(':')).join('|')";

    visitAs($this->user, "/app/{$this->workspace->slug}/people/{$this->nora->getKey()}", 1440, 900)
        ->click('.fi-record-rail .fi-ac-btn-action:has-text("Edit")')
        ->assertVisible(PICKER_TRIGGER)
        ->assertScript($mark(PICKER.' .fi-cf-record-chip'), 'true:Globex Freight')
        ->click(PICKER_TRIGGER)
        ->assertScript($mark(PICKER.' [role=option]'), 'true:Globex Freight|true:Acme Logistics')
        ->assertNoJavaScriptErrors();
});

it('marks an opportunity with the opportunity icon in the table cell, the chip and the options', function (): void {
    RecordFieldFixture::record($this->workspace, 'company', 'opportunity', 'deals', RelationshipCardinality::ManyToMany, 'Deals');
    $deal = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Fleet renewal']);
    $this->acme->update(['custom_attributes' => ['deals' => [$deal->getKey()]]]);

    $icon = fn (string $selector): string => "[...document.querySelectorAll('{$selector}')].filter((element) => element.innerText.includes('Fleet renewal')).map((element) => element.querySelector('[data-record-icon] svg') !== null).join('|')";

    visitAs($this->user, "/app/{$this->workspace->slug}/companies", 1440, 900)
        ->waitForText('Acme Logistics')
        ->assertScript($icon('[class~="fi-ta-cell-custom-attributes.deals"]'), 'true');

    openCompanyEditForm($this->user, $this->workspace->slug, $this->acme)
        ->assertScript($icon('.fi-modal .fi-cf-record-chip'), 'true')
        ->click('.fi-modal [role="combobox"][aria-label="Deals"]')
        ->assertScript($icon('.fi-modal [role=option]'), 'true')
        ->assertNoJavaScriptErrors();
});

it('draws the chips of every record input with the relations field chip', function (): void {
    RecordFieldFixture::record($this->workspace, 'company', 'people', 'partners', RelationshipCardinality::ManyToMany);
    $ivan = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ivan Petrov']);
    $this->acme->update(['custom_attributes' => ['contacts' => [$ivan->getKey()], 'partners' => [$ivan->getKey()]]]);

    $chips = <<<'JS'
        [...document.querySelectorAll('.fi-modal .fi-linked-records-field .fi-cf-record-chip')].map((chip) => {
            const style = getComputedStyle(chip);

            return [chip.matches('.fi-linked-records-chip'), style.height, style.fontSize, style.borderRadius, style.backgroundColor].join(' ');
        })
        JS;

    $page = openCompanyEditForm($this->user, $this->workspace->slug, $this->acme);
    $styles = $page->script($chips);

    expect($styles)->toHaveCount(2)
        ->and(array_unique($styles))->toHaveCount(1)
        ->and($styles[0])->toStartWith('true 24px 12px 6px ');
    $page->assertNoJavaScriptErrors();
});

it('draws no chip for a linked record that was deleted and keeps its link through a reorder', function (): void {
    $ivan = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ivan Petrov']);
    $lena = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Lena Ortiz']);
    $gone = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Gone Person']);
    $this->acme->update(['custom_attributes' => ['contacts' => [$ivan->getKey(), $gone->getKey(), $lena->getKey()]]]);
    $gone->delete();

    $page = openCompanyEditForm($this->user, $this->workspace->slug, $this->acme)
        ->assertScript(PICKER_CHIPS, 'Ivan Petrov|Lena Ortiz')
        ->assertScript("document.querySelector('".PICKER." .fi-linked-records-field').innerText.includes('".$gone->getKey()."')", false)
        ->click(PICKER.' [aria-label="Move Lena Ortiz earlier"]')
        ->assertScript(PICKER_CHIPS, 'Lena Ortiz|Ivan Petrov')
        ->assertNoJavaScriptErrors();

    $page->click('Save changes')->assertScript('document.querySelector(\''.PICKER.'\') === null', true);

    expect(Company::query()->whereKey($this->acme->getKey())->sole()->getCustomAttributeValue($this->contacts))
        ->toContain($gone->getKey())
        ->toContain($lena->getKey());
});
