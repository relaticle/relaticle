<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\App\Exports;

use App\Enums\CustomAttributes\TaskField;
use App\Enums\WorkspaceRole;
use App\Events\WorkspaceCreated;
use App\Filament\Exports\TaskExporter;
use App\Filament\Resources\TaskResource\Pages\ManageTasks;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Export;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Actions\Exports\Jobs\ExportCompletion;
use Filament\Events\TenantSet;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\ImportWizard\Importers\TaskImporter;

mutates(TaskExporter::class);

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
    Filament::setTenant($this->workspace);
});

test('exports task records', function (): void {
    Livewire::test(ManageTasks::class)
        ->assertActionExists('export')
        ->callAction('export')
        ->assertHasNoFormErrors();

    $export = Export::latest()->first();

    expect($export)->not->toBeNull()
        ->and($export->exporter)->toBe(TaskExporter::class)
        ->and($export->file_disk)->toBe('local')
        ->and($export->workspace_id)->toBe($this->workspace->id);
});

test('exports respect workspace scoping', function (): void {
    $otherWorkspace = Workspace::factory()->create(['personal_workspace' => false]);
    $this->user->workspaces()->attach($otherWorkspace);

    Livewire::test(ManageTasks::class)
        ->callAction('export')
        ->assertHasNoFormErrors();

    $export = Export::latest()->first();

    expect($export->workspace_id)->toBe($this->workspace->id);
});

test('export columns include system-seeded custom attributes', function (): void {
    TenantContextService::setTenantId($this->workspace->id);

    $columns = TaskExporter::getColumns();
    $columnLabels = collect($columns)->map(fn ($column) => $column->getLabel())->all();

    // Matched by prefix rather than equality: a date-time field's header also carries the
    // zone its values are written in, so "Due Date" ships as "Due Date (UTC)".
    foreach (TaskField::cases() as $field) {
        $matching = array_filter(
            $columnLabels,
            fn (string $label): bool => $label === $field->getDisplayName()
                || str_starts_with($label, $field->getDisplayName().' ('),
        );

        expect($matching)->not->toBeEmpty("no export column for {$field->getDisplayName()}");
    }
});

test('export columns include user-created custom attributes', function (): void {
    TenantContextService::setTenantId($this->workspace->id);

    CustomAttribute::forceCreate([
        'name' => 'Estimated Hours',
        'code' => 'estimated_hours',
        'type' => 'number',
        'entity_type' => 'task',
        'tenant_id' => $this->workspace->id,
        'sort_order' => 99,
        'active' => true,
        'system_defined' => false,
        'settings' => new CustomAttributeSettingsData,
    ]);

    $columns = TaskExporter::getColumns();
    $columnLabels = collect($columns)->map(fn ($column) => $column->getLabel())->all();

    expect($columnLabels)->toContain('Estimated Hours');
});

test('export generates CSV with correct data', function (): void {
    Storage::fake('local');

    Task::factory()->create([
        'workspace_id' => $this->workspace->id,
        'title' => 'Fix login bug',
    ]);

    Livewire::test(ManageTasks::class)
        ->callAction('export')
        ->assertHasNoFormErrors();

    $export = Export::latest()->first();
    $directory = $export->getFileDirectory();

    $headers = Storage::disk('local')->get("{$directory}/headers.csv");
    $data = Storage::disk('local')->get("{$directory}/0000000000000001.csv");

    expect($headers)->toContain('Title')
        ->and($headers)->toContain('Status')
        ->and($data)->toContain('Fix login bug');
});

test('export completion notice carries the workspace the export ran in', function (): void {
    Task::factory()->create(['workspace_id' => $this->workspace->id]);

    Livewire::test(ManageTasks::class)
        ->callAction('export')
        ->assertHasNoFormErrors();

    $completion = new ExportCompletion(Export::latest()->first(), ['title' => 'Title'], [ExportFormat::Csv], [], 'web');
    $completion->onConnection('database');

    resolve(CurrentWorkspace::class)->within($this->workspace, fn () => $completion->handle());

    $notice = $this->user->notifications()->sole();

    expect($notice->workspace_id)->toBe($this->workspace->id)
        ->and($notice->reason)->toBeNull()
        ->and($notice->data['actions'][0]['name'])->toBe('download_csv');
});

test('export datetimes name and use the requesting user timezone', function (): void {
    $this->user->forceFill(['timezone' => 'Asia/Tokyo'])->save();

    $labels = collect(TaskExporter::getColumns())->map(fn ($column) => $column->getLabel())->all();

    expect($labels)->toContain('Created At (Asia/Tokyo)')
        ->and($labels)->toContain('Updated At (Asia/Tokyo)');

    $task = Task::factory()->create([
        'workspace_id' => $this->workspace->id,
        'created_at' => Date::parse('2026-08-18 23:30:00', 'UTC'),
    ]);

    Livewire::test(ManageTasks::class)
        ->callAction('export')
        ->assertHasNoFormErrors();

    $exporter = new TaskExporter(Export::latest()->first(), ['created_at' => 'Created At'], []);

    // 23:30 UTC on the 18th is 08:30 the next morning in Tokyo, so the date rolls over.
    expect($exporter($task->fresh())[0])->toBe('2026-08-19 08:30:00');
});

/**
 * Custom-attribute datetimes reach the exporter from the package, bypassing the helper the
 * native columns use. Left alone they wrote the stored UTC under a bare header, in the
 * same file whose other headers say `(Asia/Tokyo)`, so a due date could land a full
 * calendar day off with nothing signalling it.
 */
test('custom attribute datetimes export in the user timezone with the zone named', function (): void {
    $this->user->forceFill(['timezone' => 'Asia/Tokyo'])->save();
    TenantContextService::setTenantId($this->workspace->id);

    $dueDate = CustomAttribute::query()
        ->where('tenant_id', $this->workspace->id)
        ->where('entity_type', 'task')
        ->where('code', TaskField::DUE_DATE->value)
        ->sole();

    $task = Task::factory()->create(['workspace_id' => $this->workspace->id]);
    $task->saveCustomAttributeValue($dueDate, '2026-08-18 23:30:00');

    $labels = collect(TaskExporter::getColumns())->map(fn ($column) => $column->getLabel())->all();

    expect($labels)->toContain('Due Date (Asia/Tokyo)');

    Livewire::test(ManageTasks::class)
        ->callAction('export')
        ->assertHasNoFormErrors();

    $exporter = new TaskExporter(Export::latest()->first(), ['custom_attributes.due_date' => 'Due Date'], []);

    expect($exporter($task->fresh())[0])->toBe('2026-08-19 08:30:00');
});

/**
 * The other half: a date has no time of day, so converting it would move the calendar day
 * for every viewer west of UTC. It must stay put, and must not gain the `00:00:00` a
 * Carbon cast invents.
 */
test('custom attribute dates export unshifted and without a time', function (): void {
    $this->user->forceFill(['timezone' => 'America/New_York'])->save();
    TenantContextService::setTenantId($this->workspace->id);

    $field = CustomAttribute::forceCreate([
        'name' => 'Kickoff Day',
        'code' => 'kickoff_day',
        'type' => 'date',
        'entity_type' => 'task',
        'tenant_id' => $this->workspace->id,
        'sort_order' => 98,
        'active' => true,
        'system_defined' => false,
        'settings' => new CustomAttributeSettingsData,
    ]);

    $task = Task::factory()->create(['workspace_id' => $this->workspace->id]);
    $task->saveCustomAttributeValue($field, '2026-08-19');

    $labels = collect(TaskExporter::getColumns())->map(fn ($column) => $column->getLabel())->all();

    expect($labels)->toContain('Kickoff Day');

    Livewire::test(ManageTasks::class)
        ->callAction('export')
        ->assertHasNoFormErrors();

    $exporter = new TaskExporter(Export::latest()->first(), ['custom_attributes.kickoff_day' => 'Kickoff Day'], []);

    expect($exporter($task->fresh())[0])->toBe('2026-08-19');
});

test('labels its built-in columns in the reader\'s locale', function (): void {
    app()->setLocale('fr');

    expect(collect(TaskExporter::getColumns())->map->getLabel()->all())
        ->toContain(__('filament/exports.columns.workspace'), __('filament/exports.columns.creator'), __('filament/exports.columns.title'), __('filament/exports.columns.creation_source'));
});

test('exports linked companies, people, opportunities, and assignees for round-trip imports', function (): void {
    Storage::fake('local');

    $company = Company::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Harbor Lane']);
    $person = People::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Maya Chen']);
    $opportunity = Opportunity::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Annual Plan']);
    $assignee = User::factory()->create(['email' => 'alex@harborlane.test', 'current_workspace_id' => $this->workspace->id]);
    $assignee->workspaces()->attach($this->workspace, ['role' => WorkspaceRole::Member->value]);

    $task = Task::factory()->create([
        'workspace_id' => $this->workspace->id,
        'title' => 'Send proposal',
    ]);
    $task->companies()->attach($company);
    $task->people()->attach($person);
    $task->opportunities()->attach($opportunity);
    $task->assignees()->attach($assignee);

    Livewire::test(ManageTasks::class)
        ->callAction('export')
        ->assertHasNoFormErrors();

    $export = Export::latest()->first();
    $directory = $export->getFileDirectory();

    $headers = Storage::disk('local')->get("{$directory}/headers.csv");
    $data = Storage::disk('local')->get("{$directory}/0000000000000001.csv");

    expect($headers)->toContain('Companies')
        ->and($headers)->toContain('People')
        ->and($headers)->toContain('Opportunity ID')
        ->and($headers)->toContain('Assignee Email')
        ->and($data)->toContain('Harbor Lane')
        ->and($data)->toContain('Maya Chen')
        ->and($data)->toContain((string) $opportunity->id)
        ->and($data)->toContain('alex@harborlane.test');

    $links = new TaskImporter((string) $this->workspace->id)->entityLinks();

    expect($links['opportunities']->matchesHeader('Opportunity ID'))->toBeTrue()
        ->and($links['opportunities']->preferredMatcherFor('Opportunity ID', [(string) $opportunity->id])?->field)->toBe('id')
        ->and($links['assignees']->matchesHeader('Assignee Email'))->toBeTrue()
        ->and($links['assignees']->preferredMatcherFor('Assignee Email', ['alex@harborlane.test'])?->field)->toBe('email')
        ->and($links['companies']->matchesHeader('Companies'))->toBeTrue()
        ->and($links['people']->matchesHeader('People'))->toBeTrue();
});
