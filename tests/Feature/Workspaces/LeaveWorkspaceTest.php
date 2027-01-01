<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Web\Workspaces\Controllers\WorkspaceMembershipController;
use Illuminate\Support\Facades\Notification;

mutates(WorkspaceMembershipController::class);

beforeEach(function (): void {
    Notification::fake();
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->leave = "/app/{$this->workspace->slug}/frame/workspace/membership";
});

it('lets every member but the owner leave', function (WorkspaceRole $role): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => $role->value]);
    $member->switchWorkspace($this->workspace);

    $this->actingAs($member)->delete($this->leave)->assertRedirect();

    expect($member->fresh()->belongsToWorkspace($this->workspace))->toBeFalse();
})->with([WorkspaceRole::Admin, WorkspaceRole::Member, WorkspaceRole::Viewer]);

it('lets nobody leave a workspace they were never in, and tells nobody', function (): void {
    $this->actingAs(User::factory()->withWorkspace()->create())->deleteJson($this->leave)->assertNotFound();

    Notification::assertNothingSent();
    expect($this->workspace->fresh()->users)->toBeEmpty();
});
