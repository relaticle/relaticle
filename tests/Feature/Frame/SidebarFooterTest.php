<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Policies\WorkspacePolicy;
use App\Web\Frame\Presenters\PageFrame;

mutates(WorkspacePolicy::class, PageFrame::class);

beforeEach(function (): void {
    $this->owner = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->workspace->forceFill(['trial_ends_at' => now()->addDays(9)])->save();
});

function sidebarFooter(User $user): array
{
    $frame = test()->actingAs($user)->get(route('app.home', test()->workspace))->assertOk()->inertiaProps('frame');

    return ['canInvite' => $frame['canInvite'], 'billing' => $frame['billing'], 'upgrade' => $frame['upgrade']];
}

function sidebarFooterMember(WorkspaceRole $role): User
{
    $member = User::factory()->create();
    test()->workspace->users()->attach($member, ['role' => $role->value]);
    $member->switchWorkspace(test()->workspace);

    return $member->refresh();
}

test('the owner sees the invite row and no billing controls when billing is off', function (): void {
    expect(sidebarFooter($this->owner))->toBe(['canInvite' => true, 'billing' => null, 'upgrade' => null]);
});

test('an admin sees the invite row', function (): void {
    expect(sidebarFooter(sidebarFooterMember(WorkspaceRole::Admin))['canInvite'])->toBeTrue();
});

test('a member sees neither the invite row nor billing controls', function (): void {
    expect(sidebarFooter(sidebarFooterMember(WorkspaceRole::Member)))->toBe(['canInvite' => false, 'billing' => null, 'upgrade' => null]);
});
