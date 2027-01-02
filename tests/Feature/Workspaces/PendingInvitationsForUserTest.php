<?php

declare(strict_types=1);

use App\Actions\Jetstream\AcceptWorkspaceInvitation;
use App\Actions\Jetstream\DeclineWorkspaceInvitation;
use App\Filament\Pages\Dashboard;
use App\Http\Middleware\ApplyTenantScopes;
use App\Livewire\App\Workspaces\PendingInvitationsForUser;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Jetstream\Events\TeamMemberAdded;
use Laravel\Jetstream\Jetstream;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(PendingInvitationsForUser::class, AcceptWorkspaceInvitation::class, DeclineWorkspaceInvitation::class);

test('an independently registered invitee sees their pending invitation', function (): void {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $workspace->workspaceInvitations()->create([
        'email' => 'later@example.test',
        'role' => 'member',
        'expires_at' => now()->addDays(5),
    ]);

    $invitee = User::factory()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    livewire(PendingInvitationsForUser::class)->assertSee($workspace->name);
});

test('the card names who invited them and what access they get', function (): void {
    $owner = User::factory()->withWorkspace()->create(['name' => 'Dana Okafor']);
    $workspace = $owner->currentWorkspace;
    $workspace->workspaceInvitations()->create([
        'email' => 'later@example.test',
        'role' => 'viewer',
        'inviter_id' => $owner->id,
        'expires_at' => now()->addDays(5),
    ]);

    $invitee = User::factory()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    livewire(PendingInvitationsForUser::class)
        ->assertSee(__('workspaces.accept.ready.body_with_inviter', [
            'inviter' => 'Dana Okafor',
            'workspace' => $workspace->name,
            'role' => Jetstream::findRole('viewer')?->name,
        ]));
});

test('the card still renders when the inviter account is gone', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;
    $workspace->workspaceInvitations()->create([
        'email' => 'later@example.test',
        'role' => 'member',
        'inviter_id' => null,
        'expires_at' => now()->addDays(5),
    ]);

    $invitee = User::factory()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    livewire(PendingInvitationsForUser::class)
        ->assertSee(__('workspaces.accept.ready.body', [
            'workspace' => $workspace->name,
            'role' => Jetstream::findRole('member')?->name,
        ]));
});

test('a workspaceless invitee sees the card on the tenant-registration page', function (): void {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $workspace->workspaceInvitations()->create([
        'email' => 'later@example.test',
        'role' => 'member',
        'expires_at' => now()->addDays(5),
    ]);

    $invitee = User::factory()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    $response = $this->get(route('filament.app.tenant.registration'))->assertOk();
    $response->assertSee($workspace->name);

    expect(substr_count($response->getContent(), 'data-fi-modal-id="'.PendingInvitationsForUser::MODAL_ID.'"'))->toBe(1);
});

test('the card still renders exactly once on an ordinary panel page', function (): void {
    $inviter = User::factory()->withWorkspace()->create();
    $inviter->currentWorkspace->workspaceInvitations()->create([
        'email' => 'later@example.test',
        'role' => 'member',
        'expires_at' => now()->addDays(5),
    ]);

    $invitee = User::factory()->withWorkspace()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);
    Filament::setTenant($invitee->currentWorkspace);

    $html = $this->get(Dashboard::getUrl(['tenant' => $invitee->currentWorkspace]))->assertOk()->getContent();

    expect(substr_count($html, 'data-fi-modal-id="'.PendingInvitationsForUser::MODAL_ID.'"'))->toBe(1);
});

test('a panel page names an inviter from another workspace and counts its members', function (): void {
    $inviter = User::factory()->withWorkspace()->create(['name' => 'Dana Okafor']);
    $workspace = $inviter->currentWorkspace;
    $workspace->users()->attach(User::factory()->create(), ['role' => 'member']);
    $workspace->workspaceInvitations()->create([
        'email' => 'later@example.test',
        'role' => 'member',
        'inviter_id' => $inviter->id,
        'expires_at' => now()->addDays(5),
    ]);

    $invitee = User::factory()->withWorkspace()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    $this->get(Dashboard::getUrl(['tenant' => $invitee->currentWorkspace]))
        ->assertOk()
        ->assertSee(__('workspaces.accept.ready.body_with_inviter', [
            'inviter' => 'Dana Okafor',
            'workspace' => $workspace->name,
            'role' => Jetstream::findRole('member')?->name,
        ]))
        ->assertSee(trans_choice('workspaces.invitation.members', 2, ['count' => 2]));
});

test('accepting from the card joins the workspace', function (): void {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $invitation = $workspace->workspaceInvitations()->create([
        'email' => 'later@example.test',
        'role' => 'member',
        'expires_at' => now()->addDays(5),
    ]);

    $invitee = User::factory()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    livewire(PendingInvitationsForUser::class)->call('accept', $invitation->id);

    expect($invitee->fresh()->belongsToWorkspace($workspace))->toBeTrue();
    expect(WorkspaceInvitation::query()->whereKey($invitation->id)->exists())->toBeFalse();
});

test('accepting from the card shows the workspace name as plain text', function (): void {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $workspace->update(['name' => '<b>Acme</b>']);
    $invitation = $workspace->workspaceInvitations()->create([
        'email' => 'later@example.test',
        'role' => 'member',
        'expires_at' => now()->addDays(5),
    ]);

    $this->actingAs(User::factory()->create(['email' => 'later@example.test']));

    livewire(PendingInvitationsForUser::class)
        ->call('accept', $invitation->id)
        ->assertNotified(__('workspaces.accept.joined', ['workspace' => '&lt;b&gt;Acme&lt;/b&gt;']));
});

test('the emailed link for an invitation accepted from the card lands in the workspace', function (): void {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $invitation = $workspace->workspaceInvitations()->make(['email' => 'later@example.test', 'role' => 'member']);
    $raw = $invitation->issueToken();
    $invitation->save();

    $invitee = User::factory()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    livewire(PendingInvitationsForUser::class)->call('accept', $invitation->id);

    $this->get(route('workspace-invitations.token.accept', ['token' => $raw]))
        ->assertRedirect(Dashboard::getUrl(['tenant' => $workspace]));
});

test('a cache outage does not stop the card from joining the workspace', function (): void {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $invitation = $workspace->workspaceInvitations()->make(['email' => 'later@example.test', 'role' => 'member']);
    $invitation->issueToken();
    $invitation->save();

    $invitee = User::factory()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    $card = livewire(PendingInvitationsForUser::class);

    config([
        'database.redis.unreachable' => [...config('database.redis.default'), 'port' => 1],
        'cache.stores.unreachable' => ['driver' => 'redis', 'connection' => 'unreachable'],
        'cache.default' => 'unreachable',
    ]);

    $card->call('accept', $invitation->id)
        ->assertRedirect(Dashboard::getUrl(['tenant' => $workspace]));

    expect($invitee->fresh()->belongsToWorkspace($workspace))->toBeTrue();
});

test('accepting still joins a workspace other than the ambient panel tenant', function (): void {
    $originalScopes = User::getAllGlobalScopes();

    try {
        $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
        $invitation = $workspace->workspaceInvitations()->create([
            'email' => 'later@example.test',
            'role' => 'member',
            'expires_at' => now()->addDays(5),
        ]);

        $invitee = User::factory()->withWorkspace()->create(['email' => 'later@example.test']);
        $this->actingAs($invitee);

        Filament::setTenant($invitee->currentWorkspace, isQuiet: true);
        (new ApplyTenantScopes)->handle(request(), fn (Request $request): Request => $request);

        livewire(PendingInvitationsForUser::class)->call('accept', $invitation->id);

        expect($invitee->fresh()->belongsToWorkspace($workspace))->toBeTrue();
        expect(WorkspaceInvitation::query()->whereKey($invitation->id)->exists())->toBeFalse();
    } finally {
        User::setAllGlobalScopes($originalScopes);
    }
});

test('suspending the User tenancy scope during accept does not affect other models', function (): void {
    $originalUserScopes = User::getAllGlobalScopes();
    $markerScope = 'regression-marker-'.Str::random(8);

    try {
        $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
        $invitation = $workspace->workspaceInvitations()->create([
            'email' => 'later@example.test',
            'role' => 'member',
            'expires_at' => now()->addDays(5),
        ]);

        $invitee = User::factory()->withWorkspace()->create(['email' => 'later@example.test']);
        $this->actingAs($invitee);

        Filament::setTenant($invitee->currentWorkspace, isQuiet: true);
        (new ApplyTenantScopes)->handle(request(), fn (Request $request): Request => $request);

        Event::listen(TeamMemberAdded::class, function () use ($markerScope): void {
            Workspace::addGlobalScope($markerScope, fn (Builder $query): Builder => $query);
        });

        livewire(PendingInvitationsForUser::class)->call('accept', $invitation->id);

        expect($invitee->fresh()->belongsToWorkspace($workspace))->toBeTrue()
            ->and(Workspace::hasGlobalScope($markerScope))->toBeTrue();
    } finally {
        User::setAllGlobalScopes($originalUserScopes);
    }
});

test('declining revokes the invitation without joining', function (): void {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $invitation = $workspace->workspaceInvitations()->create([
        'email' => 'later@example.test',
        'role' => 'member',
        'expires_at' => now()->addDays(5),
    ]);

    $invitee = User::factory()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    livewire(PendingInvitationsForUser::class)->call('decline', $invitation->id);

    expect(WorkspaceInvitation::query()->whereKey($invitation->id)->exists())->toBeFalse()
        ->and($invitee->fresh()->belongsToWorkspace($workspace))->toBeFalse();
});

test('declining shows the next invitation and closes the modal after the last', function (): void {
    $first = User::factory()->withWorkspace()->create()->currentWorkspace;
    $second = User::factory()->withWorkspace()->create()->currentWorkspace;
    $invitations = collect([$first, $second])->map(fn (Workspace $workspace, int $index): WorkspaceInvitation => WorkspaceInvitation::factory()->for($workspace)->create([
        'email' => 'later@example.test',
        'created_at' => now()->subMinutes(2 - $index),
    ]));

    $this->actingAs(User::factory()->create(['email' => 'later@example.test']));

    $modal = livewire(PendingInvitationsForUser::class)
        ->assertSee($first->name)
        ->assertDontSee($second->name)
        ->call('decline', $invitations->first()->id)
        ->assertSee($second->name)
        ->assertNotDispatched('close-modal');

    $modal->call('decline', $invitations->last()->id)
        ->assertDispatched('close-modal', id: PendingInvitationsForUser::MODAL_ID);
});

test('a card whose invitation was revoked meanwhile says so on either button', function (string $button): void {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $invitation = $workspace->workspaceInvitations()->create([
        'email' => 'later@example.test',
        'role' => 'member',
        'expires_at' => now()->addDays(5),
    ]);

    $invitee = User::factory()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    $card = livewire(PendingInvitationsForUser::class)->assertSee($workspace->name);
    $invitation->delete();

    $card->call($button, $invitation->id)
        ->assertNotified(__('workspaces.accept.no_longer_valid'))
        ->assertDispatched('close-modal', id: PendingInvitationsForUser::MODAL_ID)
        ->assertDontSee($workspace->name);

    expect($invitee->fresh()->belongsToWorkspace($workspace))->toBeFalse();
})->with(['accept', 'decline']);

test('another users invitation is invisible and cannot be accepted', function (): void {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $invitation = $workspace->workspaceInvitations()->create([
        'email' => 'someone@example.test',
        'role' => 'member',
        'expires_at' => now()->addDays(5),
    ]);

    $stranger = User::factory()->withWorkspace()->create();
    $this->actingAs($stranger);

    livewire(PendingInvitationsForUser::class)
        ->assertDontSee($workspace->name)
        ->call('accept', $invitation->id);

    expect($stranger->fresh()->belongsToWorkspace($workspace))->toBeFalse();
    expect(WorkspaceInvitation::query()->whereKey($invitation->id)->exists())->toBeTrue();
});

test('another users invitation cannot be declined either', function (): void {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $invitation = $workspace->workspaceInvitations()->create([
        'email' => 'someone@example.test',
        'role' => 'member',
        'expires_at' => now()->addDays(5),
    ]);

    $stranger = User::factory()->withWorkspace()->create();
    $this->actingAs($stranger);

    livewire(PendingInvitationsForUser::class)->call('decline', $invitation->id);

    expect(WorkspaceInvitation::query()->whereKey($invitation->id)->exists())->toBeTrue();
});

test('an invitation email matching only by case can still be accepted', function (): void {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $invitation = $workspace->workspaceInvitations()->create([
        'email' => 'later@example.test',
        'role' => 'member',
        'expires_at' => now()->addDays(5),
    ]);

    $invitee = User::factory()->create(['email' => 'LATER@Example.Test']);
    $this->actingAs($invitee);

    livewire(PendingInvitationsForUser::class)
        ->assertSee($workspace->name)
        ->call('accept', $invitation->id);

    expect($invitee->fresh()->belongsToWorkspace($workspace))->toBeTrue();
});

test('an expired invitation is neither listed nor acceptable', function (): void {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $invitation = $workspace->workspaceInvitations()->create([
        'email' => 'later@example.test',
        'role' => 'member',
        'expires_at' => now()->subDay(),
    ]);

    $invitee = User::factory()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    livewire(PendingInvitationsForUser::class)
        ->assertDontSee($workspace->name)
        ->call('accept', $invitation->id);

    expect($invitee->fresh()->belongsToWorkspace($workspace))->toBeFalse();
    expect(WorkspaceInvitation::query()->whereKey($invitation->id)->exists())->toBeTrue();
});

test('an invitation with a null expiry is neither listed nor acceptable', function (): void {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $invitation = $workspace->workspaceInvitations()->create([
        'email' => 'later@example.test',
        'role' => 'member',
        'expires_at' => null,
    ]);

    $invitee = User::factory()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    livewire(PendingInvitationsForUser::class)
        ->assertDontSee($workspace->name)
        ->call('accept', $invitation->id);

    expect($invitee->fresh()->belongsToWorkspace($workspace))->toBeFalse();
});

test('a user scheduled for deletion cannot accept from the card', function (): void {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $invitation = $workspace->workspaceInvitations()->create([
        'email' => 'later@example.test',
        'role' => 'member',
        'expires_at' => now()->addDays(5),
    ]);

    $invitee = User::factory()->scheduledForDeletion()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    livewire(PendingInvitationsForUser::class)
        ->call('accept', $invitation->id)
        ->assertNotified(__('workspaces.accept.account_deleting'));

    expect($invitee->fresh()->belongsToWorkspace($workspace))->toBeFalse();
    expect(WorkspaceInvitation::query()->whereKey($invitation->id)->exists())->toBeTrue();
});

test('an invitation to a workspace scheduled for deletion is neither listed nor acceptable', function (): void {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $workspace->forceFill(['scheduled_deletion_at' => now()->addDays(30)])->save();

    $invitation = $workspace->workspaceInvitations()->create([
        'email' => 'later@example.test',
        'role' => 'member',
        'expires_at' => now()->addDays(5),
    ]);

    $invitee = User::factory()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    livewire(PendingInvitationsForUser::class)
        ->assertDontSee($workspace->name)
        ->call('accept', $invitation->id);

    expect($invitee->fresh()->belongsToWorkspace($workspace))->toBeFalse();
    expect(WorkspaceInvitation::query()->whereKey($invitation->id)->exists())->toBeTrue();
});

test('a user with no pending invitations gets no modal on the page', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    livewire(PendingInvitationsForUser::class)
        ->assertOk()
        ->assertDontSeeHtml(PendingInvitationsForUser::MODAL_ID)
        ->assertDontSee(__('workspaces.invitation.joining_as'))
        ->assertDontSee(__('workspaces.pending_for_user.decline'));
});

test('an unverified account cannot accept an invitation from the card', function (): void {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $invitation = $workspace->workspaceInvitations()->create([
        'email' => 'newhire@acme.test',
        'role' => 'admin',
        'expires_at' => now()->addDays(7),
    ]);

    $intruder = User::factory()->unverified()->create(['email' => 'newhire@acme.test']);
    $this->actingAs($intruder);

    livewire(PendingInvitationsForUser::class)->call('accept', $invitation->id);

    expect($intruder->fresh()->belongsToWorkspace($workspace))->toBeFalse()
        ->and(WorkspaceInvitation::query()->whereKey($invitation->id)->exists())->toBeTrue();
});

test('an unverified account cannot accept by replaying a snapshot rendered for a verified user', function (): void {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $invitation = $workspace->workspaceInvitations()->create([
        'email' => 'newhire@acme.test',
        'role' => 'admin',
        'expires_at' => now()->addDays(7),
    ]);

    $attacker = User::factory()->create();
    $this->actingAs($attacker);

    $html = $this->get(route('filament.app.tenant.registration'))->assertOk()->getContent();
    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);
    $snapshot = collect($matches[1])
        ->map(fn (string $value): string => html_entity_decode($value, ENT_QUOTES))
        ->first(fn (string $value): bool => str_contains(
            (string) json_decode($value, true, flags: JSON_THROW_ON_ERROR)['memo']['name'],
            'pending-invitations',
        ));

    expect($snapshot)->not->toBeNull();

    $intruder = User::factory()->unverified()->create(['email' => 'newhire@acme.test']);
    auth()->logout();
    $this->actingAs($intruder);

    $this->postJson(Livewire::getUpdateUri(), [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [['path' => '', 'method' => 'accept', 'params' => [$invitation->id]]],
        ]],
    ], ['X-Livewire' => 'true']);

    expect($intruder->fresh()->belongsToWorkspace($workspace))->toBeFalse()
        ->and(WorkspaceInvitation::query()->whereKey($invitation->id)->exists())->toBeTrue();
});

test('an unverified account sees no invitations and cannot decline one', function (): void {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $invitation = $workspace->workspaceInvitations()->create([
        'email' => 'newhire@acme.test',
        'role' => 'member',
        'expires_at' => now()->addDays(7),
    ]);

    $intruder = User::factory()->unverified()->create(['email' => 'newhire@acme.test']);
    $this->actingAs($intruder);

    livewire(PendingInvitationsForUser::class)
        ->assertDontSee($workspace->name)
        ->call('decline', $invitation->id);

    expect(fn () => resolve(DeclineWorkspaceInvitation::class)->decline($intruder, $invitation))
        ->toThrow(HttpException::class);

    expect(WorkspaceInvitation::query()->whereKey($invitation->id)->exists())->toBeTrue();
});
