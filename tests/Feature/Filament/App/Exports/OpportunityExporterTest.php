<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\App\Exports;

use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\WorkspaceRole;
use App\Events\WorkspaceCreated;
use App\Filament\Exports\OpportunityExporter;
use App\Filament\Resources\OpportunityResource\Pages\ListOpportunities;
use App\Models\CustomAttribute;
use App\Models\Export;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Filament\Events\TenantSet;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Services\TenantContextService;

mutates(OpportunityExporter::class);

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

test('exports opportunity records', function (): void {
    openList(ListOpportunities::class)
        ->assertActionExists('export')
        ->callAction('export')
        ->assertHasNoFormErrors();

    $export = Export::latest()->first();

    expect($export)->not->toBeNull()
        ->and($export->exporter)->toBe(OpportunityExporter::class)
        ->and($export->file_disk)->toBe('local')
        ->and($export->workspace_id)->toBe($this->workspace->id);
});

test('exports respect workspace scoping', function (): void {
    $otherWorkspace = Workspace::factory()->create(['personal_workspace' => false]);
    $this->user->workspaces()->attach($otherWorkspace);

    openList(ListOpportunities::class)
        ->callAction('export')
        ->assertHasNoFormErrors();

    $export = Export::latest()->first();

    expect($export->workspace_id)->toBe($this->workspace->id);
});

test('export columns include system-seeded custom attributes', function (): void {
    TenantContextService::setTenantId($this->workspace->id);

    $columns = OpportunityExporter::getColumns();
    $columnLabels = collect($columns)->map(fn ($column) => $column->getLabel())->all();

    foreach (OpportunityField::cases() as $field) {
        expect($columnLabels)->toContain($field->getDisplayName());
    }
});

test('export columns include user-created custom attributes', function (): void {
    TenantContextService::setTenantId($this->workspace->id);

    CustomAttribute::forceCreate([
        'name' => 'Win Probability',
        'code' => 'win_probability',
        'type' => 'number',
        'entity_type' => 'opportunity',
        'tenant_id' => $this->workspace->id,
        'sort_order' => 99,
        'active' => true,
        'system_defined' => false,
        'settings' => new CustomAttributeSettingsData,
    ]);

    $columns = OpportunityExporter::getColumns();
    $columnLabels = collect($columns)->map(fn ($column) => $column->getLabel())->all();

    expect($columnLabels)->toContain('Win Probability');
});

test('export generates CSV with correct data', function (): void {
    Storage::fake('local');

    Opportunity::factory()->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Big Deal',
    ]);

    openList(ListOpportunities::class)
        ->callAction('export')
        ->assertHasNoFormErrors();

    $export = Export::latest()->first();
    $directory = $export->getFileDirectory();

    $headers = Storage::disk('local')->get("{$directory}/headers.csv");
    $data = Storage::disk('local')->get("{$directory}/0000000000000001.csv");

    expect($headers)->toContain('Opportunity Name')
        ->and($headers)->toContain('Amount')
        ->and($data)->toContain('Big Deal');
});
