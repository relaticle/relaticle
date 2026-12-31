<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\App\Exports;

use App\Enums\CustomAttributes\NoteField;
use App\Enums\WorkspaceRole;
use App\Events\WorkspaceCreated;
use App\Filament\Exports\NoteExporter;
use App\Filament\Resources\NoteResource\Pages\ManageNotes;
use App\Models\CustomAttribute;
use App\Models\Export;
use App\Models\Note;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Filament\Events\TenantSet;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Services\TenantContextService;

mutates(NoteExporter::class);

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

test('exports note records', function (): void {
    Livewire::test(ManageNotes::class)
        ->assertActionExists('export')
        ->callAction('export')
        ->assertHasNoFormErrors();

    $export = Export::latest()->first();

    expect($export)->not->toBeNull()
        ->and($export->exporter)->toBe(NoteExporter::class)
        ->and($export->file_disk)->toBe('local')
        ->and($export->workspace_id)->toBe($this->workspace->id);
});

test('exports respect workspace scoping', function (): void {
    $otherWorkspace = Workspace::factory()->create(['personal_workspace' => false]);
    $this->user->workspaces()->attach($otherWorkspace);

    Livewire::test(ManageNotes::class)
        ->callAction('export')
        ->assertHasNoFormErrors();

    $export = Export::latest()->first();

    expect($export->workspace_id)->toBe($this->workspace->id);
});

test('export columns include system-seeded custom attributes', function (): void {
    TenantContextService::setTenantId($this->workspace->id);

    $columns = NoteExporter::getColumns();
    $columnLabels = collect($columns)->map(fn ($column) => $column->getLabel())->all();

    foreach (NoteField::cases() as $field) {
        expect($columnLabels)->toContain($field->getDisplayName());
    }
});

test('export columns include user-created custom attributes', function (): void {
    TenantContextService::setTenantId($this->workspace->id);

    CustomAttribute::forceCreate([
        'name' => 'Follow-up Date',
        'code' => 'follow_up_date',
        'type' => 'date',
        'entity_type' => 'note',
        'tenant_id' => $this->workspace->id,
        'sort_order' => 99,
        'active' => true,
        'system_defined' => false,
        'settings' => new CustomAttributeSettingsData,
    ]);

    $columns = NoteExporter::getColumns();
    $columnLabels = collect($columns)->map(fn ($column) => $column->getLabel())->all();

    expect($columnLabels)->toContain('Follow-up Date');
});

test('export generates CSV with correct data', function (): void {
    Storage::fake('local');

    Note::factory()->create([
        'workspace_id' => $this->workspace->id,
        'title' => 'Meeting notes Q1',
    ]);

    Livewire::test(ManageNotes::class)
        ->callAction('export')
        ->assertHasNoFormErrors();

    $export = Export::latest()->first();
    $directory = $export->getFileDirectory();

    $headers = Storage::disk('local')->get("{$directory}/headers.csv");
    $data = Storage::disk('local')->get("{$directory}/0000000000000001.csv");

    expect($headers)->toContain('Title')
        ->and($headers)->toContain('Body')
        ->and($data)->toContain('Meeting notes Q1');
});

test('export datetimes name and use the requesting user timezone', function (): void {
    $this->user->forceFill(['timezone' => 'Asia/Tokyo'])->save();

    $labels = collect(NoteExporter::getColumns())->map(fn ($column) => $column->getLabel())->all();

    expect($labels)->toContain('Created At (Asia/Tokyo)')
        ->and($labels)->toContain('Updated At (Asia/Tokyo)')
        ->and($labels)->toContain('Deleted At (Asia/Tokyo)');

    $note = Note::factory()->create([
        'workspace_id' => $this->workspace->id,
        'created_at' => Date::parse('2026-08-18 23:30:00', 'UTC'),
    ]);

    Livewire::test(ManageNotes::class)
        ->callAction('export')
        ->assertHasNoFormErrors();

    $exporter = new NoteExporter(Export::latest()->first(), ['created_at' => 'Created At', 'deleted_at' => 'Deleted At'], []);
    $row = $exporter($note->fresh());

    // 23:30 UTC on the 18th is 08:30 the next morning in Tokyo, so the date rolls over.
    expect($row[0])->toBe('2026-08-19 08:30:00')
        ->and($row[1])->toBeNull();
});

test('labels its built-in columns in the reader\'s locale', function (): void {
    app()->setLocale('fr');

    expect(collect(NoteExporter::getColumns())->map->getLabel()->all())
        ->toContain(__('filament/exports.columns.workspace'), __('filament/exports.columns.creator'), __('filament/exports.columns.title'), __('filament/exports.columns.creation_source'));
});
