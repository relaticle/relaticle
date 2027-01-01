<?php

declare(strict_types=1);

use App\Domain\Onboarding\Actions\StartWorkspace;
use App\Features\OnboardSeed;
use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Web\Onboarding\Controllers\WorkspaceController;
use App\Web\Onboarding\Requests\WorkspaceRequest;
use Laravel\Pennant\Feature;

mutates(StartWorkspace::class, WorkspaceController::class, WorkspaceRequest::class);

it('makes another workspace for a member who has one', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();

    onboardWorkspace($user, ['name' => 'Test Workspace']);

    expect($user->fresh()->ownedWorkspaces)->toHaveCount(2)
        ->and($user->fresh()->ownedWorkspaces()->where('name', 'Test Workspace')->exists())->toBeTrue();
});

it('refuses a reserved address for a new workspace', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();

    $this->actingAs($user)->postJson(route('app.new.store'), ['name' => 'Admin Workspace', 'slug' => 'admin', 'is_slug_derived' => false, 'is_first_run' => false])
        ->assertJsonValidationErrorFor('slug');

    expect($user->fresh()->ownedWorkspaces)->toHaveCount(1);
});

it('seeds no demo data into a workspace that is not personal', function (): void {
    Feature::define(OnboardSeed::class, true);

    $user = User::factory()->withPersonalWorkspace()->create();

    $workWorkspace = onboardWorkspace($user, ['name' => 'Work Workspace']);

    expect($workWorkspace->personal_workspace)->toBeFalse()
        ->and(Company::where('workspace_id', $workWorkspace->id)->count())->toBe(0)
        ->and(People::where('workspace_id', $workWorkspace->id)->count())->toBe(0)
        ->and(Opportunity::where('workspace_id', $workWorkspace->id)->count())->toBe(0)
        ->and(Task::where('workspace_id', $workWorkspace->id)->count())->toBe(0)
        ->and(Note::where('workspace_id', $workWorkspace->id)->count())->toBe(0);
});
