<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;
use App\Policies\WorkspacePolicy;
use App\Web\Onboarding\Controllers\WorkspaceController;

mutates(WorkspaceController::class, WorkspacePolicy::class);

it('allows a fourth workspace under the default cap', function (): void {
    $user = User::factory()->create();

    Workspace::factory()->count(3)->create(['user_id' => $user->id]);

    $this->actingAs($user);

    $this->get(route('app.new'))->assertSuccessful();
});

it('explains the workspace limit instead of returning a bare 404', function (): void {
    // A low cap keeps the fixture small; the point is the behavior at the cap,
    // whatever the configured number happens to be.
    config()->set('relaticle.workspaces.max_owned_per_user', 3);

    $user = User::factory()->create();

    Workspace::factory()->count(3)->create(['user_id' => $user->id]);

    $this->actingAs($user);

    expect($user->refresh()->ownedWorkspaces()->count())->toBe(3);

    $this->get(route('app.new'))
        ->assertRedirect();

    expect(flashedNotifications()->pluck('title')->all())
        ->toContain(__('filament/pages/workspaces.create_workspace.notifications.workspace_limit_reached.title'));
});
