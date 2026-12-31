<?php

declare(strict_types=1);

use App\Enums\CustomAttributes\TaskField;
use App\Enums\WorkspaceCapability;
use App\Enums\WorkspaceRole;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Filament\Resources\NoteResource\Pages\ManageNotes;
use App\Filament\Resources\OpportunityResource\Pages\ListOpportunities;
use App\Filament\Resources\PeopleResource\Pages\ListPeople;
use App\Filament\Resources\TaskResource\Pages\ManageTasks;
use App\Filament\Resources\TaskResource\Pages\TasksBoard;
use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\Company\CreateCompanyTool;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;

mutates(User::class);

beforeEach(function (): void {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;

    $this->viewer = User::factory()->create();
    $this->workspace->users()->attach($this->viewer, ['role' => WorkspaceRole::Viewer->value]);
    $this->viewer->switchWorkspace($this->workspace);

    $this->member = User::factory()->create();
    $this->workspace->users()->attach($this->member, ['role' => WorkspaceRole::Member->value]);
    $this->member->switchWorkspace($this->workspace);
});

test('viewer cannot create, update, delete, or restore records, but can view them', function (string $modelClass): void {
    $this->actingAs($this->viewer);
    resolve(CurrentWorkspace::class)->set($this->workspace);

    $record = $modelClass::factory()->create(['workspace_id' => $this->workspace->id]);

    expect($this->viewer->can('create', $modelClass))->toBeFalse()
        ->and($this->viewer->can('update', $record))->toBeFalse()
        ->and($this->viewer->can('delete', $record))->toBeFalse()
        ->and($this->viewer->can('restore', $record))->toBeFalse()
        ->and($this->viewer->can('view', $record))->toBeTrue();
})->with([
    'company' => [Company::class],
    'people' => [People::class],
    'task' => [Task::class],
    'note' => [Note::class],
    'opportunity' => [Opportunity::class],
]);

test('viewer cannot bulk delete or bulk restore companies', function (): void {
    $this->actingAs($this->viewer);
    resolve(CurrentWorkspace::class)->set($this->workspace);

    expect($this->viewer->can('deleteAny', Company::class))->toBeFalse()
        ->and($this->viewer->can('restoreAny', Company::class))->toBeFalse();
});

test('member keeps write access to companies', function (): void {
    $this->actingAs($this->member);
    resolve(CurrentWorkspace::class)->set($this->workspace);

    $company = Company::factory()->create(['workspace_id' => $this->workspace->id]);

    expect($this->member->can('create', Company::class))->toBeTrue()
        ->and($this->member->can('update', $company))->toBeTrue();
});

test('owner is never treated as a viewer', function (): void {
    expect($this->owner->hasWorkspaceCapability($this->workspace->id, WorkspaceCapability::RecordsCreate))->toBeTrue();
});

test('viewer is not offered an import action it would be refused', function (string $page): void {
    $this->actingAs($this->viewer);
    resolve(CurrentWorkspace::class)->set($this->workspace);

    openList($page)->assertActionHidden('import');
})->with([
    'companies' => [ListCompanies::class],
    'people' => [ListPeople::class],
    'opportunities' => [ListOpportunities::class],
    'tasks' => [ManageTasks::class],
    'notes' => [ManageNotes::class],
]);

test('member is still offered the import action', function (): void {
    $this->actingAs($this->member);
    resolve(CurrentWorkspace::class)->set($this->workspace);

    livewire(ListCompanies::class)->assertActionVisible('import');
});

test('viewer is not offered the header export action', function (string $page): void {
    $this->actingAs($this->viewer);
    resolve(CurrentWorkspace::class)->set($this->workspace);

    openList($page)->assertActionHidden('export');
})->with([
    'companies' => [ListCompanies::class],
    'people' => [ListPeople::class],
    'opportunities' => [ListOpportunities::class],
    'tasks' => [ManageTasks::class],
    'notes' => [ManageNotes::class],
]);

test('member is still offered the header export action', function (string $page): void {
    $this->actingAs($this->member);
    resolve(CurrentWorkspace::class)->set($this->workspace);

    openList($page)->assertActionVisible('export');
})->with([
    'companies' => [ListCompanies::class],
    'people' => [ListPeople::class],
    'opportunities' => [ListOpportunities::class],
    'tasks' => [ManageTasks::class],
    'notes' => [ManageNotes::class],
]);

test('viewer is not offered the export bulk action', function (): void {
    $this->actingAs($this->viewer);
    resolve(CurrentWorkspace::class)->set($this->workspace);

    Company::factory()->create(['workspace_id' => $this->workspace->id]);

    livewire(ListCompanies::class)->assertTableBulkActionHidden('export');
});

test('member is still offered the export bulk action', function (): void {
    $this->actingAs($this->member);
    resolve(CurrentWorkspace::class)->set($this->workspace);

    Company::factory()->create(['workspace_id' => $this->workspace->id]);

    livewire(ListCompanies::class)->assertTableBulkActionVisible('export');
});

test('viewer is read-only through the API too', function (): void {
    $token = $this->viewer->createToken('test')->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/companies', ['name' => 'Blocked Co'])
        ->assertForbidden();
});

test('viewer cannot move a task card across board columns', function (): void {
    $statusField = CustomAttribute::query()
        ->withoutGlobalScope(TenantScope::class)
        ->where('tenant_id', $this->workspace->getKey())
        ->forEntity(Task::class)
        ->where('code', TaskField::STATUS)
        ->first();

    $todo = $statusField->options->firstWhere('name', 'To do');
    $inProgress = $statusField->options->firstWhere('name', 'In progress');

    $task = Task::factory()->recycle([$this->owner, $this->workspace])->create();
    $task->saveCustomAttributeValue($statusField, $todo->getKey());

    $this->actingAs($this->viewer);
    resolve(CurrentWorkspace::class)->set($this->workspace);

    livewire(TasksBoard::class)
        ->call('moveCard', (string) $task->id, (string) $inProgress->getKey())
        ->assertNotified(__('filament/pages/boards.move_denied'))
        ->assertNotDispatched('kanban-card-moved');

    $currentValue = $task->fresh()->customAttributeValues()
        ->where('custom_attribute_id', $statusField->getKey())
        ->value($statusField->getValueColumn());

    expect($currentValue)->toBe($todo->getKey());
});

test('viewer is not offered write actions on the task board', function (): void {
    Task::factory()->recycle([$this->owner, $this->workspace])->create();

    $this->actingAs($this->viewer);
    resolve(CurrentWorkspace::class)->set($this->workspace);

    livewire(TasksBoard::class)
        ->assertActionHidden('edit')
        ->assertActionHidden('delete')
        ->assertActionHidden('create');
});

test('viewer is read-only through an MCP tool too', function (): void {
    RelaticleServer::actingAs($this->viewer)
        ->tool(CreateCompanyTool::class, ['name' => 'Blocked Co'])
        ->assertHasErrors();

    expect(Company::query()->where('name', 'Blocked Co')->exists())->toBeFalse();
});

test('member is not blocked through the same MCP tool', function (): void {
    RelaticleServer::actingAs($this->member)
        ->tool(CreateCompanyTool::class, ['name' => 'Allowed Co'])
        ->assertOk();
});
