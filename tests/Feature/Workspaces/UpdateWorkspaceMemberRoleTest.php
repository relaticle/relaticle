<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Livewire\App\Workspaces\WorkspaceMembers;
use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Web\Workspaces\Controllers\MemberController;
use Filament\Actions\Testing\TestAction;
use Laravel\Jetstream\Jetstream;

mutates(User::class, MemberController::class);

test('workspace member roles can be updated', function (): void {
    $this->actingAs($user = User::factory()->withWorkspace()->create());

    $workspace = $user->currentWorkspace;
    $workspace->users()->attach($otherUser = User::factory()->create(), ['role' => 'admin']);

    resolve(CurrentWorkspace::class)->set($workspace);

    livewire(WorkspaceMembers::class, ['workspace' => $workspace])
        ->callAction(TestAction::make('updateWorkspaceRole')->table($otherUser->id), data: [
            'role' => WorkspaceRole::Member->value,
        ])
        ->assertHasNoActionErrors();

    expect(WorkspaceRole::tryFrom((string) $otherUser->fresh()->membershipRole($workspace->fresh())))->toBe(WorkspaceRole::Member);
});

test('member cannot update workspace member roles', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $workspace = $user->currentWorkspace;
    $workspace->users()->attach($otherUser = User::factory()->create(), ['role' => 'member']);

    $this->actingAs($otherUser);
    resolve(CurrentWorkspace::class)->set($workspace);

    livewire(WorkspaceMembers::class, ['workspace' => $workspace])
        ->assertTableActionHidden('updateWorkspaceRole', $otherUser->id);

    expect(WorkspaceRole::tryFrom((string) $otherUser->fresh()->membershipRole($workspace->fresh())))->toBe(WorkspaceRole::Member);
});

test('admin cannot promote another member to admin', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;

    $admin = User::factory()->create();
    $workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);

    $member = User::factory()->create();
    $workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);

    $this->actingAs($admin);
    resolve(CurrentWorkspace::class)->set($workspace);

    livewire(WorkspaceMembers::class, ['workspace' => $workspace])
        ->callAction(TestAction::make('updateWorkspaceRole')->table($member->id), data: [
            'role' => WorkspaceRole::Admin->value,
        ])
        ->assertHasActionErrors(['role']);

    expect(WorkspaceRole::tryFrom((string) $member->fresh()->membershipRole($workspace->fresh())))->toBe(WorkspaceRole::Member);
});

test('admin cannot demote another admin', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;

    $adminA = User::factory()->create();
    $workspace->users()->attach($adminA, ['role' => WorkspaceRole::Admin->value]);

    $adminB = User::factory()->create();
    $workspace->users()->attach($adminB, ['role' => WorkspaceRole::Admin->value]);

    $this->actingAs($adminA);
    resolve(CurrentWorkspace::class)->set($workspace);

    livewire(WorkspaceMembers::class, ['workspace' => $workspace])
        ->assertTableActionHidden('updateWorkspaceRole', $adminB->id);

    expect(WorkspaceRole::keyIsAdmin($adminB->fresh()->membershipRole($workspace->fresh())))->toBeTrue();
});

test('viewer is a registered workspace role with only read ability', function (): void {
    $role = Jetstream::findRole(WorkspaceRole::Viewer->value);

    expect($role)->not->toBeNull()
        ->and($role->key)->toBe('viewer')
        ->and($role->permissions)->toBe(['read']);
});
