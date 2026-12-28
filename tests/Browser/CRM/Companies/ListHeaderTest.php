<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Filament\Exports\CompanyExporter;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use Filament\Actions\Exports\Models\Export;

mutates(ListCompanies::class, CompanyExporter::class);

beforeEach(function (): void {
    $this->owner = companiesOwner('Asia/Tokyo');
    seedCompanies($this->owner, ['Acme Robotics', 'Globex', 'Initech']);
});

it('heads the list, lines up the switcher and the header buttons, and opens create and import', function (): void {
    $slug = $this->owner->currentWorkspace->slug;

    $page = openCompaniesList($this->owner)
        ->assertVisible(byRole('heading', 'Companies'))
        ->assertVisible(byRole('button', 'All companies, switch view'));

    $switcher = boxOf($page, byRole('button', 'All companies, switch view'));
    $importExport = boxOf($page, byRole('button', 'Import / Export'));
    $create = boxOf($page, byRole('button', 'New company'));

    expect($switcher['x'])->toBeLessThan($importExport['x'])
        ->and($importExport['x'])->toBeLessThan($create['x'])
        ->and(abs(($switcher['y'] + $switcher['height'] / 2) - ($create['y'] + $create['height'] / 2)))->toBeLessThan(8.0)
        ->and(abs(($importExport['y'] + $importExport['height'] / 2) - ($create['y'] + $create['height'] / 2)))->toBeLessThan(8.0);

    $page->click(byRole('button', 'New company'))
        ->assertVisible(byRole('heading', 'Create Company'));

    expect(boxOf($page, byRole('heading', 'Create Company'))['x'])->toBeGreaterThan(560.0);

    $page->click(inRole('dialog', 'Create Company', byRole('button', 'Cancel')))
        ->assertMissing(byRole('heading', 'Create Company'))
        ->click(byRole('button', 'Import / Export'))
        ->assertScript(visibleNamesOf('menuitem'), ['Import companies', 'Export companies'])
        ->click(byRole('menuitem', 'Import companies'))
        ->assertPathIs("/app/{$slug}/companies/import")
        ->assertAttribute(inRole('navigation', 'Sidebar navigation', byRole('link', 'Companies')), 'aria-current', 'page')
        ->assertNoJavaScriptErrors();
});

it('hides import, export and create from a viewer but keeps the view switcher', function (): void {
    $viewer = companiesMember($this->owner, WorkspaceRole::Viewer, 'Vera Viewer', 'vera.viewer@example.com');

    openCompaniesList($viewer)
        ->assertVisible(byRole('button', 'All companies, switch view'))
        ->assertSee('Globex')
        ->assertMissing(byRole('button', 'Import / Export'))
        ->assertMissing(byRole('button', 'New company'))
        ->assertNoJavaScriptErrors();
});

it('offers every column ticked with zone named labels and exports only the filtered rows', function (): void {
    $query = companiesFilterQuery(companiesRules([['field' => 'name', 'condition' => 'contains', 'value' => 'glo']]));

    $page = openCompaniesList($this->owner, $query)
        ->assertScript(companiesShownIn(['Acme Robotics', 'Globex', 'Initech']), ['Globex'])
        ->click(byRole('button', 'Import / Export'))
        ->click(byRole('menuitem', 'Export companies'))
        ->assertVisible(byRole('heading', 'Export Companies'));

    $dialog = "[...document.querySelectorAll('[role=dialog]')].find((dialog) => dialog.checkVisibility() && dialog.innerText.includes('Export Companies'))";

    $page->assertScript("(() => [...{$dialog}.querySelectorAll('input[type=checkbox]')].map((box) => box.checked))()", array_fill(0, 13, true))
        ->assertScript("(() => [...{$dialog}.querySelectorAll('input[type=text]')].map((input) => input.value || input.placeholder))()", [
            'ID',
            'Company Name',
            'Workspace',
            'Account Owner',
            'Created By',
            'Number of People',
            'Number of Opportunities',
            'Created At (Asia/Tokyo)',
            'Updated At (Asia/Tokyo)',
            'Creation Source',
            'ICP',
            'Domains',
            'LinkedIn',
        ])
        ->click(inRole('dialog', 'Export Companies', byRole('button', 'Export')))
        ->assertVisible(byRole('link', 'Download .csv'))
        ->assertVisible(byRole('link', 'Download .xlsx'))
        ->assertNoJavaScriptErrors();

    waitForDatabase($page, fn (): bool => Export::query()->exists());

    expect(Export::query()->sole())
        ->exporter->toBe(CompanyExporter::class)
        ->total_rows->toBe(1)
        ->user_id->toBe($this->owner->getKey());
});
