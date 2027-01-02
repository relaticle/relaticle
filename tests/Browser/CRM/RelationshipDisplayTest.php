<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\People;
use App\Models\User;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\RecordColumnView;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Tests\Helpers\RecordFieldFixture;

mutates(RecordColumnView::class);

const CONTACTS_CELL = '[class~="fi-ta-cell-custom-attributes.contacts"]';

beforeEach(function (): void {
    $this->withVite();

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->ownedWorkspaces()->first();

    RecordFieldFixture::paired($this->workspace, 'company', 'people', 'contacts', 'employer', RelationshipCardinality::OneToMany);

    $this->acme = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Logistics']);
    $this->globex = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Globex Freight']);
    $this->people = People::factory()->count(3)->recycle([$this->user, $this->workspace])
        ->sequence(['name' => 'Nora Hale'], ['name' => 'Ivan Petrov'], ['name' => 'Lena Ortiz'])
        ->create();

    $this->actingAs($this->user);
    TenantContextService::setTenantId($this->workspace->getKey());
    $this->globex->update(['custom_attributes' => ['contacts' => $this->people->modelKeys()]]);
});

it('draws a relationship cell like the other text cells, empty ones included, and hides the empty one on a phone', function (): void {
    hideListColumns($this->user, $this->workspace, CrmEntity::Company, 'accountOwner.name', 'custom_attributes.icp', 'custom_attributes.domains', 'custom_attributes.linkedin');

    $cell = fn (string $company): string => "[...document.querySelectorAll('tr')].find((row) => row.innerText.includes('{$company}')).querySelector('".CONTACTS_CELL."')";

    $page = visitAs($this->user, "/app/{$this->workspace->slug}/companies", 1440, 900)
        ->waitForText('Globex Freight')
        ->assertScript("{$cell('Globex Freight')}.querySelector('.fi-ta-text') !== null", true)
        ->assertScript("{$cell('Acme Logistics')}.querySelector('.fi-ta-text') !== null", true)
        ->assertScript("{$cell('Acme Logistics')}.innerText.trim()", '')
        ->assertScript("{$cell('Globex Freight')}.querySelector('a[title^=\"Linked by\"]') !== null", true)
        ->assertNoJavaScriptErrors();

    $page->resize(390, 844)
        ->assertScript("getComputedStyle({$cell('Acme Logistics')}).display", 'none')
        ->assertScript("getComputedStyle({$cell('Globex Freight')}).display !== 'none'", true);
});

it('lists linked records on the record page like a one-way record attribute, with where each link came from', function (): void {
    RecordFieldFixture::record($this->workspace, 'company', 'people', 'partners', RelationshipCardinality::ManyToMany);
    $this->globex->update(['custom_attributes' => ['partners' => [$this->people->first()->getKey()]]]);

    $link = fn (string $entry): string => "[...document.querySelectorAll('.fi-record-rail .fi-in-entry')].find((element) => element.innerText.startsWith('{$entry}')).querySelector('a')";

    visitAs($this->user, "/app/{$this->workspace->slug}/companies/{$this->globex->getKey()}", 1440, 900)
        ->waitForText('Nora Hale')
        ->assertScript("{$link('Contacts')}.className === {$link('Partners')}.className", true)
        ->assertScript("Alpine.\$data({$link('Contacts')}).tip.includes('Linked by')", true)
        ->assertNoJavaScriptErrors();
});

it('shows a long linked record on one line with its full name in the tooltip', function (): void {
    $long = 'Bartholomew Maximilian Worthington-Smythe of Enterprise Holdings';
    $this->people->first()->update(['name' => $long]);
    $this->globex->update(['custom_attributes' => ['contacts' => [$this->people->first()->getKey()]]]);

    $pill = "[...document.querySelectorAll('.fi-record-rail .fi-in-entry')].find((element) => element.innerText.startsWith('Contacts')).querySelector('.fi-record-pill')";

    visitAs($this->user, "/app/{$this->workspace->slug}/companies/{$this->globex->getKey()}", 1440, 900)
        ->waitForText('Bartholomew')
        ->assertScript("{$pill}.getBoundingClientRect().height <= 24", true)
        ->assertScript("Alpine.\$data({$pill}).tip.startsWith('{$long}')", true)
        ->assertNoJavaScriptErrors();
});

it('shows an empty relationship on the record page with the placeholder every other attribute shows', function (): void {
    $entry = fn (string $label): string => "[...document.querySelectorAll('.fi-record-rail .fi-in-entry')].find((element) => element.innerText.startsWith('{$label}')).innerText.replace('{$label}', '').trim()";

    visitAs($this->user, "/app/{$this->workspace->slug}/companies/{$this->acme->getKey()}", 1440, 900)
        ->waitForText('Acme Logistics')
        ->assertScript($entry('Contacts'), __('filament/record-page.inline_edit.add', ['field' => 'Contacts']))
        ->assertScript($entry('LinkedIn'), __('filament/record-page.inline_edit.add', ['field' => 'LinkedIn']))
        ->assertNoJavaScriptErrors();
});

it('draws a linked record in a relationship cell like the native company link, in light and dark', function (): void {
    $this->people->each(fn (People $person) => $person->forceFill(['company_id' => $this->globex->getKey()])->save());

    $name = fn (string $cell): string => "[...document.querySelectorAll('tr')].find((row) => row.innerText.includes('Nora Hale')).querySelector('[class~=\"fi-ta-cell-{$cell}\"] .fi-record-chip .truncate')";
    $look = fn (string $cell): string => "(() => { const style = getComputedStyle({$name($cell)}); return [style.color, style.textDecorationLine, style.fontSize].join('|'); })()";

    $page = visitAs($this->user, "/app/{$this->workspace->slug}/people", 1440, 900)
        ->waitForText('Nora Hale')
        ->assertScript("{$look('custom-attributes.employer')} === {$look('company.name')}", true);

    $page->script("document.documentElement.classList.add('dark')");

    $page->assertScript("{$look('custom-attributes.employer')} === {$look('company.name')}", true)
        ->assertNoJavaScriptErrors();
});

it('ships only the visible chip of a capped relationship cell and loads the rest when the count opens', function (): void {
    $cell = "[...document.querySelectorAll('tr')].find((row) => row.innerText.includes('Globex Freight')).querySelector('".CONTACTS_CELL."')";

    $page = visitAs($this->user, "/app/{$this->workspace->slug}/companies", 1440, 900)
        ->waitForText('Globex Freight')
        ->assertScript("{$cell}.innerText.includes('Nora Hale')", true)
        ->assertScript("document.documentElement.outerHTML.includes('Ivan Petrov')", false)
        ->assertScript("document.documentElement.outerHTML.includes('Lena Ortiz')", false)
        ->click(CONTACTS_CELL.' [aria-haspopup=menu] span[aria-hidden=true]');

    $page->assertScript("[...document.querySelectorAll('[data-menu-panel][role=menu]:not([data-chat-actions-menu]) [role=menuitem]')].map((item) => item.innerText.trim()).join('|')", 'Nora Hale|Ivan Petrov|Lena Ortiz')
        ->assertNoJavaScriptErrors();
});
