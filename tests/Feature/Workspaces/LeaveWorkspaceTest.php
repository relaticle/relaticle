<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Filament\Pages\EditWorkspace;
use App\Livewire\App\Workspaces\LeaveWorkspace;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Laravel\Jetstream\Http\Livewire\TeamMemberManager;
use Livewire\Livewire;

mutates(User::class, EditWorkspace::class, LeaveWorkspace::class);

test('users can leave workspaces', function () {
    $user = User::factory()->withWorkspace()->create();

    $user->currentWorkspace->users()->attach(
        $otherUser = User::factory()->create(), ['role' => 'admin']
    );

    $this->actingAs($otherUser);

    Livewire::test(TeamMemberManager::class, ['team' => $user->currentWorkspace])
        ->call('leaveTeam');

    expect($user->currentWorkspace->fresh()->users)->toBeEmpty();
});

test('workspace owners cant leave their own workspace', function () {
    $this->actingAs($user = User::factory()->withWorkspace()->create());

    Livewire::test(TeamMemberManager::class, ['team' => $user->currentWorkspace])
        ->call('leaveTeam')
        ->assertHasErrors(['workspace']);

    expect($user->currentWorkspace->fresh())->not->toBeNull();
});

test('a stranger cannot leave a workspace they were never on, so no removal notice names it', function () {
    Notification::fake();

    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;

    $this->actingAs(User::factory()->withWorkspace()->create());

    // Authorization used to pass on the self-removal branch alone, which never
    // asked whether the caller was on this workspace. The detach was a no-op, but the
    // notification still went out carrying the workspace's name.
    Livewire::test(TeamMemberManager::class, ['team' => $workspace])
        ->call('leaveTeam');

    Notification::assertNothingSent();

    expect($workspace->fresh()->users)->toBeEmpty();
});

test('every member except the owner leaves from the general settings tab', function (WorkspaceRole $role): void {
    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;
    $member = User::factory()->create(['current_workspace_id' => $workspace->getKey()]);
    $workspace->users()->attach($member, ['role' => $role->value]);

    $this->actingAs($member);
    Filament::setTenant($workspace);

    $this->get(EditWorkspace::getUrl(tenant: $workspace))
        ->assertSuccessful()
        ->assertSee(__('workspaces.sections.leave_workspace.title'))
        ->assertDontSee(__('workspaces.sections.update_workspace_name.title'));

    Livewire::test(LeaveWorkspace::class, ['workspace' => $workspace])
        ->callAction(TestAction::make('leaveWorkspace')->schemaComponent())
        ->assertRedirect();

    expect($member->fresh()->belongsToWorkspace($workspace))->toBeFalse();
})->with([WorkspaceRole::Admin, WorkspaceRole::Member, WorkspaceRole::Viewer]);

test('the owner sees no leave section on the general settings tab', function (): void {
    $this->actingAs($owner = User::factory()->withWorkspace()->create());

    $this->get(EditWorkspace::getUrl(tenant: $owner->currentWorkspace))
        ->assertSuccessful()
        ->assertSee(__('workspaces.sections.update_workspace_name.title'))
        ->assertDontSee(__('workspaces.sections.leave_workspace.title'));
});
