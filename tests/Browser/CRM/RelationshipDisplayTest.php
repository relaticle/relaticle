<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Models\People;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Tests\Helpers\RecordFieldFixture;

const CONTACTS_CELL = 'td[data-column="custom_attributes.contacts"]';

beforeEach(function (): void {
    $this->withVite();

    $this->owner = companiesOwner();
    $this->workspace = $this->owner->currentWorkspace;

    RecordFieldFixture::paired($this->workspace, 'company', 'people', 'contacts', 'employer', RelationshipCardinality::OneToMany);

    ['Acme Logistics' => $this->acme, 'Globex Freight' => $this->globex] = seedCompanies($this->owner, ['Acme Logistics', 'Globex Freight']);
    $this->people = People::factory()->count(3)->recycle([$this->owner, $this->workspace])
        ->sequence(['name' => 'Nora Hale'], ['name' => 'Ivan Petrov'], ['name' => 'Lena Ortiz'])
        ->create();

    $this->actingAs($this->owner);
    TenantContextService::setTenantId($this->workspace->getKey());
    $this->globex->update(['custom_attributes' => ['contacts' => $this->people->modelKeys()]]);
});

it('draws a relationship cell like the other text cells, empty ones included, and leaves the empty one out on a phone', function (): void {
    hideListColumns($this->owner, $this->workspace, CrmEntity::Company, 'accountOwner.name', 'custom_attributes.icp', 'custom_attributes.domains', 'custom_attributes.linkedin');

    $cell = fn (string $company): string => companyListRow($company, CONTACTS_CELL);
    $place = fn (string $column): string => "(() => { const cell = [...document.querySelectorAll('tr')].find((row) => row.innerText.includes('Globex')).querySelector('td[data-column=\"{$column}\"]'); const value = cell.querySelector('a[title]') ?? [...cell.querySelectorAll('*')].find((element) => element.children.length === 0 && element.innerText.trim() !== ''); const range = document.createRange(); range.selectNodeContents(value); const box = range.getBoundingClientRect(); const around = cell.getBoundingClientRect(); return { left: Math.round(box.left - around.left), middle: (box.top + box.bottom) / 2 - around.top, fontSize: getComputedStyle(value).fontSize }; })()";
    $rowHeights = "[...document.querySelectorAll('tbody tr')].map((row) => row.offsetHeight)";
    $line = fn (string $company): string => "[...document.querySelectorAll('main li')].find((row) => row.checkVisibility() && row.innerText.includes('{$company}')).innerText.trim().split('\\n')";

    $page = openCompaniesList($this->owner)
        ->assertSeeIn($cell('Globex Freight'), 'Nora Hale')
        ->assertScript("(() => { const [first, second] = {$rowHeights}; return Math.abs(first - second) <= 1; })()", true)
        ->assertAttributeContains($cell('Globex Freight').' >> a', 'title', 'Linked by')
        ->assertNoJavaScriptErrors();

    $linked = $page->script($place('custom_attributes.contacts'));
    $written = $page->script($place('created_at'));

    expect(trim($page->text($cell('Acme Logistics'))))->toBe('')
        ->and($linked['left'])->toBe($written['left'])
        ->and($linked['fontSize'])->toBe($written['fontSize'])
        ->and(abs($linked['middle'] - $written['middle']))->toBeLessThan(2.0);

    $page->resize(390, 844)
        ->assertScript($line('Acme Logistics').'.length', 2)
        ->assertScript($line('Globex Freight').'.slice(0, 2)', ['Globex Freight', 'Nora Hale'])
        ->assertNoJavaScriptErrors();
});

it('lists linked records on the record page like a one-way record attribute, with where each link came from', function (): void {
    RecordFieldFixture::record($this->workspace, 'company', 'people', 'partners', RelationshipCardinality::ManyToMany);
    $this->globex->update(['custom_attributes' => ['partners' => [$this->people->first()->getKey()]]]);

    $look = fn (string $attribute): string => "(() => { const link = [...document.querySelectorAll('dt')].find((term) => term.checkVisibility() && term.innerText.trim() === '{$attribute}').nextElementSibling.querySelector('a'); const style = getComputedStyle(link); return [link.innerText.trim(), style.color, style.fontSize, style.textDecorationLine].join(' '); })()";

    $page = openCompanyRecord($this->owner, $this->globex)
        ->assertScript(termValues('Contacts'), ['Nora Hale Ivan Petrov Lena Ortiz'])
        ->assertPresent('dd a[title^="Linked by"]:has-text("Ivan Petrov")')
        ->assertNoJavaScriptErrors();

    expect($page->script($look('Contacts')))->toBe($page->script($look('Partners')));
});

it('shows an empty relationship on the record page with the placeholder every other attribute shows', function (): void {
    $page = openCompanyRecord($this->owner, $this->acme)
        ->assertScript(termValues('Contacts'), [__('filament/record-page.empty')])
        ->assertNoJavaScriptErrors();

    expect($page->script(termValues('LinkedIn')))->each->toBe(__('filament/record-page.empty'));
});

it('draws a linked record in a relationship cell like the native company link, in light and dark', function (): void {
    $this->people->each(fn (People $person) => $person->forceFill(['company_id' => $this->globex->getKey()])->save());

    $look = fn (string $column): string => "(() => { const link = [...document.querySelectorAll('tr')].find((row) => row.innerText.includes('Nora Hale')).querySelector('td[data-column=\"{$column}\"] a'); const style = getComputedStyle(link); return [link.innerText.trim(), style.color, style.textDecorationLine, style.fontSize].join('|'); })()";

    $page = visitAs($this->owner, "/app/{$this->workspace->slug}/people", 1440, 900)
        ->assertSeeIn(companyListRow('Nora Hale', 'td[data-column="custom_attributes.employer"]'), 'Globex Freight')
        ->assertScript("{$look('custom_attributes.employer')} === {$look('company.name')}", true);

    $page->script("document.documentElement.classList.add('dark')");

    $page->assertScript("{$look('custom_attributes.employer')} === {$look('company.name')}", true)
        ->assertNoJavaScriptErrors();
});

it('sends only the visible record of a capped relationship cell and loads the rest when the count opens', function (): void {
    $sent = fn (string $name): string => "document.documentElement.outerHTML.includes('{$name}')";

    openCompaniesList($this->owner)
        ->assertSeeIn(companyListRow('Globex Freight', CONTACTS_CELL), 'Nora Hale')
        ->assertScript($sent('Ivan Petrov'), false)
        ->assertScript($sent('Lena Ortiz'), false)
        ->click(companyListRow('Globex Freight', CONTACTS_CELL.' >> text=+2'))
        ->assertScript(visibleMenus(), [['Nora Hale', 'Ivan Petrov', 'Lena Ortiz']])
        ->assertNoJavaScriptErrors();
});
