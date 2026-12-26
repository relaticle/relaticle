<?php

declare(strict_types=1);

use App\Actions\Jetstream\RemoveWorkspaceMember;
use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Models\Company;
use App\Models\Favorite;
use App\Models\Notification as NotificationRow;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\WorkspaceMemberRemovedNotification;
use App\Support\Inbox\InboxRequests;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Jetstream\Events\TeamMemberRemoved;
use Laravel\Jetstream\Http\Livewire\TeamMemberManager;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Jobs\IncrementalEmailSyncJob;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\Scopes\ActiveAccountScope;

mutates(User::class);

test('workspace members can be removed from workspaces', function (): void {
    $this->actingAs($user = User::factory()->withWorkspace()->create());

    $user->currentWorkspace->users()->attach(
        $otherUser = User::factory()->create(), ['role' => 'admin']
    );

    Livewire::test(TeamMemberManager::class, ['team' => $user->currentWorkspace])
        ->set('teamMemberIdBeingRemoved', $otherUser->id)
        ->call('removeTeamMember');

    expect($user->currentWorkspace->fresh()->users)->toBeEmpty();
});

test('removed workspace member receives notification', function (): void {
    Notification::fake();

    $this->actingAs($user = User::factory()->withWorkspace()->create());

    $user->currentWorkspace->users()->attach(
        $otherUser = User::factory()->create(), ['role' => 'admin']
    );

    Livewire::test(TeamMemberManager::class, ['team' => $user->currentWorkspace])
        ->set('teamMemberIdBeingRemoved', $otherUser->id)
        ->call('removeTeamMember');

    Notification::assertSentTo($otherUser, WorkspaceMemberRemovedNotification::class);
});

test('editor cannot remove workspace members', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $user->currentWorkspace->users()->attach(
        $otherUser = User::factory()->create(), ['role' => 'member']
    );

    $this->actingAs($otherUser);

    Livewire::test(TeamMemberManager::class, ['team' => $user->currentWorkspace])
        ->set('teamMemberIdBeingRemoved', $user->id)
        ->call('removeTeamMember')
        ->assertStatus(403);
});

test('admin cannot remove the workspace owner', function (): void {
    Event::fake([TeamMemberRemoved::class]);

    $user = User::factory()->withWorkspace()->create();

    $user->currentWorkspace->users()->attach(
        $admin = User::factory()->create(), ['role' => 'admin']
    );

    $this->actingAs($admin);

    Livewire::test(TeamMemberManager::class, ['team' => $user->currentWorkspace])
        ->set('teamMemberIdBeingRemoved', $user->id)
        ->call('removeTeamMember');

    Event::assertNotDispatched(TeamMemberRemoved::class);
    expect($user->currentWorkspace->fresh()->owner->id)->toBe($user->id);
});

test('admin cannot remove a peer admin', function (): void {
    Event::fake([TeamMemberRemoved::class]);

    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;

    $adminA = User::factory()->create();
    $workspace->users()->attach($adminA, ['role' => 'admin']);

    $adminB = User::factory()->create();
    $workspace->users()->attach($adminB, ['role' => 'admin']);

    $this->actingAs($adminA);

    Livewire::test(TeamMemberManager::class, ['team' => $workspace])
        ->set('teamMemberIdBeingRemoved', $adminB->id)
        ->call('removeTeamMember');

    Event::assertNotDispatched(TeamMemberRemoved::class);
    expect(WorkspaceRole::keyIsAdmin($adminB->fresh()->membershipRole($workspace->fresh())))->toBeTrue();
});

test('admin can still remove an editor', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;

    $admin = User::factory()->create();
    $workspace->users()->attach($admin, ['role' => 'admin']);

    $editor = User::factory()->create();
    $workspace->users()->attach($editor, ['role' => 'member']);

    $this->actingAs($admin);

    Livewire::test(TeamMemberManager::class, ['team' => $workspace])
        ->set('teamMemberIdBeingRemoved', $editor->id)
        ->call('removeTeamMember');

    expect($workspace->fresh()->users()->where('users.id', $editor->id)->exists())->toBeFalse();
});

test('admin can still leave the workspace themselves', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;

    $admin = User::factory()->create();
    $workspace->users()->attach($admin, ['role' => 'admin']);

    $this->actingAs($admin);

    Livewire::test(TeamMemberManager::class, ['team' => $workspace])
        ->set('teamMemberIdBeingRemoved', $admin->id)
        ->call('removeTeamMember');

    expect($workspace->fresh()->users()->where('users.id', $admin->id)->exists())->toBeFalse();
});

function syncingMailbox(User $member, Workspace $workspace, array $attributes = []): ConnectedAccount
{
    return ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $workspace->getKey(),
        'user_id' => $member->getKey(),
        'status' => EmailAccountStatus::ACTIVE,
        'sync_cursor' => 'cursor-1',
        ...$attributes,
    ]));
}

test('removing a member disconnects their mailbox and stops its sync', function (): void {
    Bus::fake([IncrementalEmailSyncJob::class]);
    Http::fake(['oauth2.googleapis.com/*' => Http::response()]);

    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;
    $workspace->users()->attach($member = User::factory()->create(), ['role' => 'member']);
    $mailbox = syncingMailbox($member, $workspace);

    resolve(RemoveWorkspaceMember::class)->remove($owner, $workspace, $member);

    $this->artisan('email:incremental-sync');

    $mailbox = ConnectedAccount::withTrashed()->findOrFail($mailbox->getKey());

    expect($mailbox->trashed())->toBeTrue()
        ->and($mailbox->access_token)->toBeNull()
        ->and($mailbox->refresh_token)->toBeNull();

    Bus::assertNotDispatched(IncrementalEmailSyncJob::class);
});

test('removing a member leaves their mailbox in another workspace connected', function (): void {
    Http::fake();

    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;
    $member = User::factory()->withPersonalWorkspace()->create();
    $workspace->users()->attach($member, ['role' => 'member']);

    $shared = ['email_address' => 'dana@northwind.test', 'provider_account_id' => 'google-123'];
    $removed = syncingMailbox($member, $workspace, $shared);
    $elsewhere = syncingMailbox($member, $member->currentWorkspace, $shared);
    $kept = Email::factory()->create([
        'workspace_id' => $member->current_workspace_id,
        'user_id' => $member->getKey(),
        'connected_account_id' => $elsewhere->getKey(),
    ]);

    resolve(RemoveWorkspaceMember::class)->remove($owner, $workspace, $member);

    expect(ConnectedAccount::withTrashed()->findOrFail($removed->getKey())->trashed())->toBeTrue()
        ->and($elsewhere->fresh()->trashed())->toBeFalse()
        ->and($elsewhere->fresh()->access_token)->not->toBeNull()
        ->and(Email::query()->whereKey($kept->getKey())->exists())->toBeTrue();

    Http::assertNothingSent();
});

test('removing a member leaves a teammate mailbox connected', function (): void {
    Http::fake();

    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;
    $workspace->users()->attach($member = User::factory()->create(), ['role' => 'member']);
    $ownersMailbox = syncingMailbox($owner, $workspace);
    syncingMailbox($member, $workspace);

    resolve(RemoveWorkspaceMember::class)->remove($owner, $workspace, $member);

    expect($ownersMailbox->fresh()->trashed())->toBeFalse();
});

test('removing a member disconnects their other mailboxes when one disconnect fails', function (): void {
    Http::fake();
    Exceptions::fake();

    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;
    $workspace->users()->attach($member = User::factory()->create(), ['role' => 'member']);
    $failing = syncingMailbox($member, $workspace, ['email_address' => 'first@northwind.test']);
    $other = syncingMailbox($member, $workspace, ['email_address' => 'second@northwind.test']);

    ConnectedAccount::deleting(function (ConnectedAccount $mailbox) use ($failing): void {
        throw_if($mailbox->is($failing), RuntimeException::class, 'The disconnect failed.');
    });

    resolve(RemoveWorkspaceMember::class)->remove($owner, $workspace, $member);

    expect($member->fresh()->belongsToWorkspace($workspace))->toBeFalse()
        ->and(ConnectedAccount::withTrashed()->findOrFail($other->getKey())->trashed())->toBeTrue()
        ->and($failing->fresh()->trashed())->toBeFalse();

    Exceptions::assertReported(RuntimeException::class);
});

test('removing a member cancels the mail they had queued and leaves a teammate mail queued', function (): void {
    Http::fake();

    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;
    $workspace->users()->attach($member = User::factory()->create(), ['role' => 'member']);

    $queue = fn (User $sender): Email => Email::factory()->create([
        'workspace_id' => $workspace->getKey(),
        'user_id' => $sender->getKey(),
        'connected_account_id' => syncingMailbox($sender, $workspace)->getKey(),
        'direction' => EmailDirection::OUTBOUND,
        'status' => EmailStatus::QUEUED,
        'scheduled_for' => now()->addDay(),
    ]);

    $membersMail = $queue($member);
    $ownersMail = $queue($owner);

    resolve(RemoveWorkspaceMember::class)->remove($owner, $workspace, $member);

    expect(Email::withoutGlobalScope(ActiveAccountScope::class)->findOrFail($membersMail->getKey())->status)->toBe(EmailStatus::CANCELLED)
        ->and($ownersMail->fresh()->status)->toBe(EmailStatus::QUEUED);
});

test('removing a member deletes their notifications from that workspace only', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;
    $otherWorkspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $workspace->users()->attach($member = User::factory()->create(), ['role' => 'member']);

    NotificationRow::factory()->for($member, 'notifiable')->create(['workspace_id' => $workspace->getKey()]);
    $otherWorkspaceRow = NotificationRow::factory()->for($member, 'notifiable')->create(['workspace_id' => $otherWorkspace->getKey()]);
    $accountRow = NotificationRow::factory()->for($member, 'notifiable')->create(['workspace_id' => null]);
    $teammateRow = NotificationRow::factory()->for($owner, 'notifiable')->create(['workspace_id' => $workspace->getKey()]);

    resolve(RemoveWorkspaceMember::class)->remove($owner, $workspace, $member);

    expect($member->notifications()->pluck('id')->all())->toEqualCanonicalizing([$otherWorkspaceRow->getKey(), $accountRow->getKey()])
        ->and($owner->notifications()->pluck('id')->all())->toBe([$teammateRow->getKey()]);
});

test('removing a member deletes their favorites and folders from that workspace only', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;
    $otherWorkspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $workspace->users()->attach($member = User::factory()->create(), ['role' => 'member']);
    $otherWorkspace->users()->attach($member, ['role' => 'member']);
    $company = Company::factory()->recycle([$owner, $workspace])->create();

    $folder = favoriteFolderFor($member, $workspace, 'Q4 renewals', 1);
    favoriteFor($member, $workspace, $company, 2, $folder);
    $kept = favoriteFor($member, $otherWorkspace, Company::factory()->recycle([$otherWorkspace])->create(), 1);
    $teammate = favoriteFor($owner, $workspace, $company, 1);

    resolve(RemoveWorkspaceMember::class)->remove($owner, $workspace, $member);

    expect(Favorite::query()->withoutGlobalScopes()->pluck('id')->all())->toEqualCanonicalizing([$kept->getKey(), $teammate->getKey()]);
});

test('removing a member keeps them in the workspace when the notification purge fails', function (): void {
    Event::fake([TeamMemberRemoved::class]);

    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;
    $workspace->users()->attach($member = User::factory()->create(), ['role' => 'member']);
    $row = NotificationRow::factory()->for($member, 'notifiable')->create(['workspace_id' => $workspace->getKey()]);

    DB::listen(function (QueryExecuted $query): void {
        throw_if(str_starts_with($query->sql, 'delete from "notifications"'), RuntimeException::class, 'The purge failed.');
    });

    expect(fn () => resolve(RemoveWorkspaceMember::class)->remove($owner, $workspace, $member))
        ->toThrow(RuntimeException::class, 'The purge failed.');

    expect($member->fresh()->belongsToWorkspace($workspace))->toBeTrue()
        ->and(NotificationRow::query()->whereKey($row->getKey())->exists())->toBeTrue();

    Event::assertNotDispatched(TeamMemberRemoved::class);
});

test('removing a member cancels their open access requests and leaves a teammate request open', function (): void {
    Feature::for(null)->activate(EmailIntegration::class);

    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;
    $workspace->users()->attach($member = User::factory()->create(), ['role' => 'member']);
    $workspace->users()->attach($teammate = User::factory()->create(), ['role' => 'member']);

    $email = Email::factory()->private()->create([
        'workspace_id' => $workspace->getKey(),
        'user_id' => $owner->getKey(),
        'connected_account_id' => syncingMailbox($owner, $workspace)->getKey(),
    ]);

    $requestFrom = fn (User $requester): EmailAccessRequest => EmailAccessRequest::factory()->create([
        'requester_id' => $requester->getKey(),
        'owner_id' => $owner->getKey(),
        'email_id' => $email->getKey(),
    ]);

    $membersRequest = $requestFrom($member);
    $teammatesRequest = $requestFrom($teammate);

    resolve(RemoveWorkspaceMember::class)->remove($owner, $workspace, $member);

    $listed = resolve(InboxRequests::class)->for($owner, $workspace);

    expect($membersRequest->fresh()->status)->toBe(EmailAccessRequestStatus::CANCELLED)
        ->and($teammatesRequest->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING)
        ->and($listed->pluck('id')->all())->toBe([$teammatesRequest->getKey()]);
});
