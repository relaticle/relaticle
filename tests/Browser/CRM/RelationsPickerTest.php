<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Note;
use App\Models\People;
use App\Web\Records\Controllers\RecordFormController;
use Pest\Browser\Api\AwaitableWebpage;

mutates(RecordFormController::class);

const RELATIONS = '#field-relations';

const RELATION_SEARCH = 'input[role=combobox]:focus';

const LINKED_RELATIONS = "[...document.querySelectorAll('".RELATIONS." ~ div li a')].map((chip) => chip.innerText.trim())";

beforeEach(function (): void {
    $this->withVite();
    $this->owner = companiesOwner();
    $this->workspace = $this->owner->currentWorkspace;
    $this->note = Note::factory()->recycle([$this->owner, $this->workspace])->create(['title' => 'Kickoff call']);
});

function editNote(Note $note, int $width = 1440, int $height = 900): AwaitableWebpage
{
    return visitAs(test()->owner, '/app/'.test()->workspace->slug."/notes?note={$note->getKey()}", $width, $height)
        ->assertVisible(byRole('dialog', "Edit {$note->title}"))
        ->assertVisible(RELATIONS);
}

it('links, unlinks and saves records from the keyboard without leaving the search box', function (): void {
    $company = seedCompanies($this->owner, ['Northwind Traders'])['Northwind Traders'];
    People::factory()->recycle([$this->owner, $this->workspace])->create(['name' => 'Nora Hale', 'company_id' => $company->id]);
    $options = visibleNamesOf('option', 'Relations');

    editNote($this->note)
        ->click(RELATIONS)
        ->assertVisible(RELATION_SEARCH)
        ->assertScript($options, ['Northwind Traders', 'Nora Hale Northwind Traders'])
        ->typeSlowly(RELATION_SEARCH, 'north', 10)
        ->assertScript($options, ['Northwind Traders'])
        ->keys(RELATION_SEARCH, 'Enter')
        ->assertScript(LINKED_RELATIONS, ['Northwind Traders'])
        ->assertValue(RELATION_SEARCH, '')
        ->typeSlowly(RELATION_SEARCH, 'nora', 10)
        ->assertScript($options, ['Nora Hale Northwind Traders'])
        ->keys(RELATION_SEARCH, 'Enter')
        ->assertScript(LINKED_RELATIONS, ['Northwind Traders', 'Nora Hale'])
        ->keys(RELATION_SEARCH, 'Backspace')
        ->assertScript(LINKED_RELATIONS, ['Northwind Traders'])
        ->keys(RELATION_SEARCH, 'Escape')
        ->assertScript($options, [])
        ->assertVisible(RELATIONS.':focus')
        ->assertVisible(byRole('dialog', 'Edit Kickoff call'))
        ->click(byRole('button', 'Save changes'))
        ->assertSee('Saved')
        ->assertMissing(byRole('dialog', 'Edit Kickoff call'))
        ->assertNoJavaScriptErrors();

    expect($this->note->companies()->pluck('companies.id')->all())->toBe([$company->id])
        ->and($this->note->people()->count())->toBe(0);

    editNote($this->note)->assertScript(LINKED_RELATIONS, ['Northwind Traders']);
});

it('keeps the list open and the search box focused while records are linked and unlinked with the mouse', function (): void {
    seedCompanies($this->owner, ['Northwind Traders', 'Harbor Freight', 'Copperline Studio']);
    $option = fn (string $name): string => inRole('listbox', 'Relations', byRole('option', $name));
    $options = visibleNamesOf('option', 'Relations').'.length';

    editNote($this->note)
        ->click(RELATIONS)
        ->click($option('Northwind Traders'))
        ->assertScript(LINKED_RELATIONS, ['Northwind Traders'])
        ->assertVisible(RELATION_SEARCH)
        ->click($option('Harbor Freight'))
        ->assertScript(LINKED_RELATIONS, ['Northwind Traders', 'Harbor Freight'])
        ->assertVisible(RELATION_SEARCH)
        ->click(inRole('listbox', 'Relations', 'text="Companies"'))
        ->assertVisible(RELATION_SEARCH)
        ->keys(RELATION_SEARCH, 'Tab')
        ->assertScript($options, 0)
        ->assertMissing(RELATION_SEARCH)
        ->click(RELATIONS)
        ->assertVisible(RELATION_SEARCH)
        ->click(RELATIONS)
        ->assertScript($options, 0)
        ->click(byRole('button', 'Remove Harbor Freight'))
        ->assertScript(LINKED_RELATIONS, ['Northwind Traders'])
        ->assertVisible(RELATIONS.':focus')
        ->assertScript($options, 0)
        ->assertNoJavaScriptErrors();
});

it('keeps the list open and the search box focused while a linked record is removed from its chip', function (): void {
    seedCompanies($this->owner, ['Northwind Traders', 'Harbor Freight']);

    editNote($this->note)
        ->click(RELATIONS)
        ->click(inRole('listbox', 'Relations', byRole('option', 'Northwind Traders')))
        ->assertScript(LINKED_RELATIONS, ['Northwind Traders'])
        ->click(byRole('button', 'Remove Northwind Traders'))
        ->assertScript(LINKED_RELATIONS, [])
        ->assertAttribute(RELATIONS, 'aria-expanded', 'true')
        ->assertVisible(RELATION_SEARCH)
        ->assertNoJavaScriptErrors();
});

it('offers only the records that are not linked yet', function (): void {
    $company = seedCompanies($this->owner, ['Northwind Traders'])['Northwind Traders'];
    People::factory()->recycle([$this->owner, $this->workspace])->create(['name' => 'Nora Hale', 'company_id' => $company->id]);

    editNote($this->note)
        ->click(RELATIONS)
        ->click(inRole('listbox', 'Relations', byRole('option', 'Northwind Traders')))
        ->assertScript(LINKED_RELATIONS, ['Northwind Traders'])
        ->assertScript(visibleNamesOf('option', 'Relations'), ['Nora Hale Northwind Traders'])
        ->keys(RELATION_SEARCH, ['ArrowDown', 'Enter'])
        ->assertScript(LINKED_RELATIONS, ['Northwind Traders', 'Nora Hale'])
        ->assertSee('Search to link another record.')
        ->typeSlowly(RELATION_SEARCH, 'nora', 10)
        ->assertSee('Everything here is already chosen.')
        ->assertNoJavaScriptErrors();
});

it('links nothing from the old list when Enter comes before the search answers', function (): void {
    $company = seedCompanies($this->owner, ['Northwind Traders'])['Northwind Traders'];
    People::factory()->recycle([$this->owner, $this->workspace])->create(['name' => 'Nora Hale', 'company_id' => $company->id]);

    $page = editNote($this->note)
        ->click(RELATIONS)
        ->assertScript(visibleNamesOf('option', 'Relations'), ['Northwind Traders', 'Nora Hale Northwind Traders'])
        ->typeSlowly(RELATION_SEARCH, 'nora', 10)
        ->keys(RELATION_SEARCH, 'Enter')
        ->wait(0.7)
        ->assertNoJavaScriptErrors();

    expect($page->script(LINKED_RELATIONS))->not->toContain('Northwind Traders');
});

it('keeps the closed field on one row, counts what does not fit and links each chip to its record', function (): void {
    $companies = seedCompanies($this->owner, array_map(fn (int $number): string => "Consolidated Holdings Group {$number}", range(1, 14)));
    $this->note->companies()->attach($companies);
    $addresses = json_encode(array_map(fn (Company $company): string => url("/app/{$this->workspace->slug}/companies/{$company->getKey()}"), $companies));

    $layout = "(() => {
        const field = document.querySelector('".RELATIONS."');
        const list = field.parentElement.querySelector('ul').getBoundingClientRect();
        const chips = [...field.parentElement.querySelectorAll('li')];
        const shown = chips.filter((chip) => chip.checkVisibility({ visibilityProperty: true })).map((chip) => chip.getBoundingClientRect());

        return {
            matchesInputs: field.offsetHeight === document.querySelector('#field-title').offsetHeight,
            total: chips.length,
            oneRow: new Set(shown.map(({ top }) => Math.round(top))).size === 1,
            insideField: shown.every(({ right, width }) => right <= list.right + 1 && width > 40),
            opensRecord: chips.every((chip) => { const link = chip.querySelector('a'); return link.href === {$addresses}[link.textContent.trim()] && link.target === '_blank'; }),
            shown: shown.length,
            counted: Number([...field.parentElement.querySelectorAll('button')].find((button) => button.innerText.startsWith('+')).innerText.slice(1)),
        };
    })()";

    $page = editNote($this->note)->assertVisible('internal:role=button[name=/^Show \d+ more$/]');
    $desktop = $page->script($layout);

    $page->resize(390, 844)->wait(0.5);
    $phone = $page->script($layout);

    foreach ([$desktop, $phone] as $size) {
        expect($size)->toMatchArray(['matchesInputs' => true, 'total' => 14, 'oneRow' => true, 'insideField' => true, 'opensRecord' => true])
            ->and($size['counted'])->toBe(14 - $size['shown']);
    }

    expect($desktop['shown'])->toBeGreaterThan(1)->toBeLessThan(14)
        ->and($phone['shown'])->toBeGreaterThan(0)->toBeLessThan($desktop['shown']);
    $page->assertNoJavaScriptErrors();
});
