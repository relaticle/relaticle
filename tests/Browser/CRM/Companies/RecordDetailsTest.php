<?php

declare(strict_types=1);

use App\Enums\CreationSource;
use App\Filament\Components\Infolists\RecordDetails;
use App\Filament\Concerns\HasRecordPageLayout;
use App\Models\Company;
use App\Models\People;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Livewire\ValueMenu;
use Tests\Helpers\RecordFieldFixture;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(HasRecordPageLayout::class, RecordDetails::class, ValueMenu::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->owner = companiesOwner();
    $this->company = Company::factory()->recycle([$this->owner, $this->owner->currentWorkspace])->create([
        'name' => 'Northwind Traders',
        'creator_id' => $this->owner->getKey(),
    ]);
    $this->slug = $this->owner->currentWorkspace->slug;
});

it('shows the first eight details, the rest behind View all, and remembers a closed section', function (): void {
    foreach (range(1, 6) as $position) {
        companyAttribute($this->owner, "extra_{$position}", "Extra detail {$position}", 'text')->update(['sort_order' => 100 + $position]);
    }

    $lines = termsBetween('Details', 'Communication Intelligence');

    $page = openCompanyRecord($this->owner, $this->company)
        ->assertScript("{$lines}.length", 8)
        ->assertScript("{$lines}[0]", 'Account Owner')
        ->click('internal:role=button[name="View all"s][expanded=false]')
        ->assertScript("{$lines}.length", 10)
        ->assertScript("{$lines}.filter((term) => term.startsWith('Extra detail')).join()", 'Extra detail 1,Extra detail 2,Extra detail 3,Extra detail 4,Extra detail 5,Extra detail 6')
        ->click('internal:role=button[name="Show less"s][expanded=true]')
        ->assertScript("{$lines}.length", 8)
        ->assertVisible('internal:role=button[name="View all"s][expanded=false]')
        ->assertScript(termValues('Account Owner'), ['Avery Owner', 'Avery Owner'])
        ->click(byRole('heading', 'Details'))
        ->assertScript(termValues('Account Owner'), ['Avery Owner']);

    $page->navigate("/app/{$this->slug}/companies/{$this->company->getKey()}")
        ->assertVisible(byRole('heading', 'Details'))
        ->assertScript(termValues('Account Owner'), ['Avery Owner'])
        ->click(byRole('heading', 'Details'))
        ->assertScript(termValues('Account Owner'), ['Avery Owner', 'Avery Owner'])
        ->assertNoJavaScriptErrors();
});

it('shows each kind of value in full and clears one from its value menu without a reload', function (): void {
    $workspace = $this->owner->currentWorkspace;
    setCompanyAttribute($this->owner, $this->company, WorkspaceCustomAttribute::byCode($workspace->getKey(), 'company', 'domains'), ['northwind.com']);
    $stage = companyAttribute($this->owner, 'stage', 'Stage', 'select', ['Lead', 'Customer']);
    setCompanyAttribute($this->owner, $this->company, $stage, companyAttributeOption($stage, 'Customer'));
    $markets = companyAttribute($this->owner, 'markets', 'Markets', 'multi-select', ['Retail', 'Energy']);
    setCompanyAttribute($this->owner, $this->company, $markets, [companyAttributeOption($markets, 'Retail'), companyAttributeOption($markets, 'Energy')]);
    setCompanyAttribute($this->owner, $this->company, companyAttribute($this->owner, 'founded', 'Founded', 'date'), '2020-03-15');
    RecordFieldFixture::record($workspace, 'company', 'people', 'partners', RelationshipCardinality::ManyToMany);
    $nora = People::factory()->recycle([$this->owner, $workspace])->create(['name' => 'Nora Hale']);
    setCompanyAttribute($this->owner, $this->company, WorkspaceCustomAttribute::byCode($workspace->getKey(), 'company', 'partners'), [$nora->getKey()]);

    openCompanyRecord($this->owner, $this->company)
        ->assertScript(termValues('Domains'), ['northwind.com', 'northwind.com'])
        ->assertAttribute('internal:role=link[name="northwind.com"s] >> nth=0', 'href', 'https://northwind.com')
        ->assertPresent(byRole('button', 'Copy northwind.com to clipboard'))
        ->assertScript(termValues('Stage'), ['Customer'])
        ->assertScript(termValues('Markets'), ['Retail Energy'])
        ->assertScript(termValues('Founded'), ['Mar 15, 2020'])
        ->assertScript(termValues('LinkedIn'), [emptyValue(), emptyValue()])
        ->assertScript(termValues('Partners'), ['Nora Hale'])
        ->assertAttribute(byRole('link', 'Nora Hale'), 'href', url("/app/{$this->slug}/people/{$nora->getKey()}"))
        ->rightClick('internal:role=definition >> internal:text="Customer"s')
        ->assertScript(visibleMenus(), [['Copy', 'Paste', 'View edit history', 'Clear value']])
        ->click(byRole('menuitem', 'Clear value'))
        ->assertScript(termValues('Stage'), [emptyValue()])
        ->assertScript('performance.getEntriesByType("navigation").length', 1)
        ->assertNoJavaScriptErrors();

    expect(DB::table('custom_attribute_values')->where('entity_id', $this->company->getKey())->where('custom_attribute_id', $stage->getKey())->whereNotNull('string_value')->exists())->toBeFalse();
});

it('loads the communication numbers only when opened and names who made the record', function (): void {
    $sample = Company::factory()->recycle([$this->owner, $this->owner->currentWorkspace])->create([
        'name' => 'Sample Freight',
        'creation_source' => CreationSource::SAMPLE,
    ]);

    $page = openCompanyRecord($this->owner, $this->company)
        ->assertVisible(byRole('heading', 'Communication Intelligence'))
        ->assertScript(termValues('Strength'), [])
        ->click(byRole('heading', 'Communication Intelligence'))
        ->assertScript(termValues('First interaction'), ['Never'])
        ->assertScript(termValues('Strength'), ['No connection'])
        ->assertScript(termValues('Closest teammate'), ['Nobody'])
        ->assertScript(termValues('Next meeting'), ['None'])
        ->assertScript(termValues('Created by'), [])
        ->click(byRole('heading', 'Record info'))
        ->assertScript(termValues('Created by'), ['Avery Owner'])
        ->assertScript(termValues('Created'), ['Nov 13, 2026 10:00'])
        ->assertScript(termValues('Last updated'), ['Nov 13, 2026 10:00']);

    $page->navigate("/app/{$this->slug}/companies/{$sample->getKey()}")
        ->assertScript(termValues('Created by'), [])
        ->click(byRole('heading', 'Record info'))
        ->assertScript(termValues('Created by'), ['⊙ Sample Data'])
        ->assertNoJavaScriptErrors();
});

it('resizes the rail from its handle with the keyboard and keeps the width after a reload', function (): void {
    $handle = byRole('separator', 'Resize details panel');

    $page = openCompanyRecord($this->owner, $this->company)
        ->assertAttribute($handle, 'aria-valuenow', '384');

    $paneStart = boxOf($page, byRole('tab', 'Overview'))['x'];

    $page->keys($handle, ['ArrowRight', 'ArrowRight'])
        ->assertAttribute($handle, 'aria-valuenow', '416');

    expect(boxOf($page, byRole('tab', 'Overview'))['x'] - $paneStart)->toEqualWithDelta(32, 1);

    $page->keys($handle, ['Home'])
        ->assertAttribute($handle, 'aria-valuenow', '320')
        ->navigate("/app/{$this->slug}/companies/{$this->company->getKey()}")
        ->assertAttribute($handle, 'aria-valuenow', '320')
        ->keys($handle, ['ArrowLeft', 'End'])
        ->assertAttribute($handle, 'aria-valuenow', '560')
        ->assertNoJavaScriptErrors();
});
