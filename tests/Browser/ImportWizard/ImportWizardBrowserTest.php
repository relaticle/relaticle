<?php

declare(strict_types=1);

use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Http\Controllers\ImportController;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Store\ImportStore;
use Tests\Helpers\ImportExecutionFixture;

mutates(ImportController::class);

beforeEach(function (): void {
    $this->withVite();
    $this->owner = companiesOwner();
    $this->importPage = "/app/{$this->owner->currentWorkspace->slug}/companies/import";
});

it('heads the import page with a link to its list and asks for a CSV file', function (): void {
    visitAs($this->owner, $this->importPage)
        ->assertVisible(inRole('navigation', 'Topbar', byRole('link', 'Companies')))
        ->assertVisible(inRole('navigation', 'Topbar', byRole('heading', 'Import')))
        ->assertSee('Drop your .CSV file onto this area to upload')
        ->assertNoJavaScriptErrors();
});

it('lays the column mapping out one block per CSV column on a phone', function (): void {
    $import = Import::factory()->create([
        'workspace_id' => $this->owner->currentWorkspace->getKey(),
        'user_id' => $this->owner->getKey(),
        'entity_type' => ImportEntityType::Company,
        'status' => ImportStatus::Mapping,
        'total_rows' => 1,
        'headers' => ['name', 'domain', 'notes'],
    ]);

    $store = ImportStore::create($import->id);
    $store->query()->insert([
        'row_number' => 2,
        'raw_data' => json_encode(['name' => 'Northwind Traders', 'domain' => 'northwind.example.test', 'notes' => str_repeat('Met at the spring fair ', 6)]),
    ]);
    ImportExecutionFixture::publish($store);

    $columns = "[...document.querySelectorAll('[data-slot=import-column]')]";

    visitAs($this->owner, "{$this->importPage}?import={$import->id}", 390, 664)
        ->assertSee('Northwind Traders')
        ->assertScript("{$columns}.length", 3)
        ->assertScript("{$columns}.every((column) => { const [text, target] = [column.querySelector('p').parentElement, column.querySelector('button[aria-haspopup=dialog]')].map((part) => part.getBoundingClientRect()); return text.width >= 280 && target.width >= 280 && text.bottom <= target.top && column.scrollWidth <= column.clientWidth; })", true)
        ->assertScript('document.documentElement.scrollWidth <= innerWidth', true)
        ->assertNoJavaScriptErrors();

    ImportStore::delete($store->id());
});
