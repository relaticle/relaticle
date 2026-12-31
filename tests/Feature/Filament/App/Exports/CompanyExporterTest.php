<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\App\Exports;

use App\Enums\CustomAttributes\CompanyField;
use App\Enums\WorkspaceRole;
use App\Events\WorkspaceCreated;
use App\Filament\Exports\CompanyExporter;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Filament\Resources\NoteResource\Pages\ManageNotes;
use App\Filament\Resources\OpportunityResource\Pages\ListOpportunities;
use App\Filament\Resources\PeopleResource\Pages\ListPeople;
use App\Filament\Resources\TaskResource\Pages\ManageTasks;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Export;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\Locales;
use Filament\Events\TenantSet;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Services\TenantContextService;

mutates(CompanyExporter::class);

beforeEach(function (): void {
    Event::fake()->except([
        WorkspaceCreated::class,
        Authenticated::class,
        TenantSet::class,
        'eloquent.creating: App\\Models\\Workspace',
    ]);

    $this->workspace = Workspace::factory()->create();
    $this->user = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->user->workspaces()->attach($this->workspace, ['role' => WorkspaceRole::Member->value]);

    $this->actingAs($this->user);
    resolve(CurrentWorkspace::class)->set($this->workspace);
});

test('exports company records', function (): void {
    Livewire::test(ListCompanies::class)
        ->assertActionExists('export')
        ->callAction('export')
        ->assertHasNoFormErrors();

    $export = Export::latest()->first();

    expect($export)->not->toBeNull()
        ->and($export->exporter)->toBe(CompanyExporter::class)
        ->and($export->file_disk)->toBe('local')
        ->and($export->workspace_id)->toBe($this->workspace->id);
});

test('exports respect workspace scoping', function (): void {
    $otherWorkspace = Workspace::factory()->create(['personal_workspace' => false]);
    $this->user->workspaces()->attach($otherWorkspace);

    Livewire::test(ListCompanies::class)
        ->callAction('export')
        ->assertHasNoFormErrors();

    $export = Export::latest()->first();

    expect($export->workspace_id)->toBe($this->workspace->id);
});

test('export columns include system-seeded custom attributes', function (): void {
    TenantContextService::setTenantId($this->workspace->id);

    $columns = CompanyExporter::getColumns();
    $columnLabels = collect($columns)->map(fn ($column) => $column->getLabel())->all();

    foreach (CompanyField::cases() as $field) {
        expect($columnLabels)->toContain($field->getDisplayName());
    }
});

test('export columns include user-created custom attributes', function (): void {
    TenantContextService::setTenantId($this->workspace->id);

    CustomAttribute::forceCreate([
        'name' => 'Company Size',
        'code' => 'company_size',
        'type' => 'text',
        'entity_type' => 'company',
        'tenant_id' => $this->workspace->id,
        'sort_order' => 99,
        'active' => true,
        'system_defined' => false,
        'settings' => new CustomAttributeSettingsData,
    ]);

    $columns = CompanyExporter::getColumns();
    $columnLabels = collect($columns)->map(fn ($column) => $column->getLabel())->all();

    expect($columnLabels)->toContain('Company Size');
});

test('lists and exports a company whose multi-select attribute was cleared', function (): void {
    TenantContextService::setTenantId($this->workspace->id);

    $field = CustomAttribute::forceCreate([
        'name' => 'Segments',
        'code' => 'segments',
        'type' => 'multi-select',
        'entity_type' => 'company',
        'tenant_id' => $this->workspace->id,
        'sort_order' => 99,
        'active' => true,
        'system_defined' => false,
        'settings' => new CustomAttributeSettingsData,
    ]);
    $company = Company::factory()->create(['workspace_id' => $this->workspace->id]);
    $company->saveCustomAttributeValue($field, []);

    Livewire::test(ListCompanies::class)
        ->callAction('export')
        ->assertHasNoFormErrors();

    $exporter = new CompanyExporter(Export::latest()->first(), [$field->getFieldName() => 'Segments'], []);

    expect($exporter($company->fresh())[0])->toBeEmpty();
});

test('export generates CSV with correct data', function (): void {
    Storage::fake('local');

    Company::factory()->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Acme Corp',
    ]);

    Livewire::test(ListCompanies::class)
        ->callAction('export')
        ->assertHasNoFormErrors();

    $export = Export::latest()->first();
    $directory = $export->getFileDirectory();

    $headers = Storage::disk('local')->get("{$directory}/headers.csv");
    $data = Storage::disk('local')->get("{$directory}/0000000000000001.csv");

    expect($headers)->toContain('Company Name')
        ->and($headers)->toContain('ICP')
        ->and($data)->toContain('Acme Corp');
});

test('export headers name the timezone the values are written in', function (): void {
    $this->user->forceFill(['timezone' => 'Asia/Tokyo'])->save();

    $labels = collect(CompanyExporter::getColumns())->map(fn ($column) => $column->getLabel())->all();

    expect($labels)->toContain('Created At (Asia/Tokyo)')
        ->and($labels)->toContain('Updated At (Asia/Tokyo)');
});

test('export headers fall back to the app timezone for a user without one', function (): void {
    $this->user->forceFill(['timezone' => null])->save();

    $labels = collect(CompanyExporter::getColumns())->map(fn ($column) => $column->getLabel())->all();

    expect($labels)->toContain('Created At (UTC)');
});

test('export values are converted out of utc into the requesting user timezone', function (): void {
    $this->user->forceFill(['timezone' => 'Asia/Tokyo'])->save();

    $company = Company::factory()->create([
        'workspace_id' => $this->workspace->id,
        'created_at' => Date::parse('2026-08-18 23:30:00', 'UTC'),
    ]);

    Livewire::test(ListCompanies::class)
        ->callAction('export')
        ->assertHasNoFormErrors();

    $export = Export::latest()->first();

    expect($export->user_id)->toBe($this->user->getKey());

    $exporter = new CompanyExporter($export, ['created_at' => 'Created At'], []);
    $row = $exporter($company->fresh());

    // 23:30 UTC on the 18th is 08:30 the next morning in Tokyo, so the date rolls over.
    expect($row[0])->toBe('2026-08-19 08:30:00');
});

test('export neutralizes a value a spreadsheet would run as a formula', function (): void {
    $company = Company::factory()->create([
        'workspace_id' => $this->workspace->id,
        'name' => '=HYPERLINK("https://evil.example","Open")',
    ]);

    Livewire::test(ListCompanies::class)
        ->callAction('export')
        ->assertHasNoFormErrors();

    $exporter = new CompanyExporter(Export::latest()->first(), ['name' => 'Company Name'], []);

    expect($exporter($company->fresh())[0])->toBe('\'=HYPERLINK("https://evil.example","Open")');
});

test('names the export action for each entity in the user language', function (string $page, string $locale, string $label): void {
    $this->user->forceFill(['locale' => $locale])->save();
    Locales::apply($locale);

    openList($page)
        ->assertSee($label)
        ->mountAction('export')
        ->assertSee($label);
})->with([
    'de companies' => [ListCompanies::class, 'de', 'Unternehmen exportieren'],
    'de people' => [ListPeople::class, 'de', 'Personen exportieren'],
    'de opportunities' => [ListOpportunities::class, 'de', 'Verkaufschancen exportieren'],
    'de tasks' => [ManageTasks::class, 'de', 'Aufgaben exportieren'],
    'de notes' => [ManageNotes::class, 'de', 'Notizen exportieren'],
    'es tasks' => [ManageTasks::class, 'es', 'Exportar tareas'],
    'fr opportunities' => [ListOpportunities::class, 'fr', 'Exporter des opportunités'],
    'en companies' => [ListCompanies::class, 'en', 'Export companies'],
]);
