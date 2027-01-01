<?php

declare(strict_types=1);

use App\Enums\WorkspaceCapability;
use App\Enums\WorkspaceRole;
use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\Company\CreateCompanyTool;
use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Web\Records\Presenters\RecordCollectionProps;
use App\Web\Records\Presenters\RecordTableProps;

mutates(User::class, RecordCollectionProps::class, RecordTableProps::class);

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

test('only a member who may import and export is offered both and reaches them on the `:dataset` page', function (string $records, string $list): void {
    $offered = function (User $user) use ($records, $list): array {
        $this->actingAs($user);
        $page = $this->get("/app/{$this->workspace->slug}/{$list}?page=1")->assertOk();

        return [
            $page->inertiaProps('can.import'),
            $page->inertiaProps('can.export'),
            in_array('export', array_column($page->inertiaProps('bulk'), 'name'), true),
            $this->get(route("app.{$records}.import", $this->workspace))->status(),
            $this->getJson("/app/{$this->workspace->slug}/{$records}/export")->status(),
        ];
    };

    expect($offered($this->viewer))->toBe([false, false, false, 403, 403])
        ->and($offered($this->member))->toBe([true, true, true, 200, 200]);
})->with([
    'companies' => ['companies', 'companies'],
    'people' => ['people', 'people'],
    'opportunities' => ['opportunities', 'opportunities'],
    'tasks' => ['tasks', 'tasks'],
    'notes' => ['notes', 'notes/list'],
]);

test('viewer is read-only through the API too', function (): void {
    $token = $this->viewer->createToken('test')->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/companies', ['name' => 'Blocked Co'])
        ->assertForbidden();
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
