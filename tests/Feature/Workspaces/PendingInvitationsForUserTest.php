<?php

declare(strict_types=1);

use App\Actions\Jetstream\AcceptWorkspaceInvitation;
use App\Actions\Jetstream\DeclineWorkspaceInvitation;
use App\Domain\Workspaces\Queries\PendingInvitationsQuery;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Web\Frame\ViewModels\StandaloneViewModel;
use App\Web\Workspaces\Controllers\PendingInvitationController;
use App\Web\Workspaces\Presenters\InvitationCard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Jetstream\Events\TeamMemberAdded;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(
    PendingInvitationController::class,
    AcceptWorkspaceInvitation::class,
    DeclineWorkspaceInvitation::class,
    PendingInvitationsQuery::class,
    InvitationCard::class,
    StandaloneViewModel::class,
);

beforeEach(function (): void {
    $this->workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $this->invite = fn (array $fields = []): WorkspaceInvitation => $this->workspace->workspaceInvitations()->create([
        'email' => 'later@example.test',
        'role' => 'member',
        'expires_at' => now()->addDays(5),
        ...$fields,
    ]);
    $this->card = fn (): ?array => $this->get(route('app.new'))->assertOk()->inertiaProps('invitation');
    $this->accept = fn (WorkspaceInvitation $invitation): TestResponse => $this->putJson(route('app.pending-invitations.update', $invitation->id));
    $this->decline = fn (WorkspaceInvitation $invitation): TestResponse => $this->deleteJson(route('app.pending-invitations.destroy', $invitation->id));
    $this->joined = fn (User $user): bool => $user->fresh()->belongsToWorkspace($this->workspace);
    $this->stillThere = fn (WorkspaceInvitation $invitation): bool => WorkspaceInvitation::query()->whereKey($invitation->id)->exists();
});

test('an independently registered invitee sees their pending invitation', function (): void {
    $invitation = ($this->invite)();

    $this->actingAs(User::factory()->create(['email' => 'later@example.test']));

    expect(($this->card)())
        ->id->toBe($invitation->id)
        ->heading->toBe(__('workspaces.accept.ready.heading', ['workspace' => $this->workspace->name]))
        ->url->toBe(route('app.pending-invitations.update', $invitation->id));
});

test('the card names who invited them and what access they get', function (): void {
    $owner = $this->workspace->owner;
    $owner->update(['name' => 'Dana Okafor']);
    ($this->invite)(['role' => 'viewer', 'inviter_id' => $owner->id]);

    $this->actingAs(User::factory()->create(['email' => 'later@example.test']));

    expect(($this->card)())
        ->text->toBe(__('workspaces.accept.ready.body_with_inviter', [
            'inviter' => 'Dana Okafor',
            'workspace' => $this->workspace->name,
            'role' => WorkspaceRole::labelFor('viewer'),
        ]))
        ->role->toBe(WorkspaceRole::Viewer->description());
});

test('the card still renders when the inviter account is gone', function (): void {
    ($this->invite)(['inviter_id' => null]);

    $this->actingAs(User::factory()->create(['email' => 'later@example.test']));

    expect(($this->card)()['text'])->toBe(__('workspaces.accept.ready.body', [
        'workspace' => $this->workspace->name,
        'role' => WorkspaceRole::labelFor('member'),
    ]));
});

test('a page of another workspace names the inviter and counts the members of the inviting workspace', function (): void {
    $inviter = $this->workspace->owner;
    $inviter->update(['name' => 'Dana Okafor']);
    $this->workspace->users()->attach(User::factory()->create(), ['role' => 'member']);
    $invitation = ($this->invite)(['inviter_id' => $inviter->id]);

    $invitee = User::factory()->withWorkspace()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    expect($this->get(route('app.home', $invitee->currentWorkspace))->assertOk()->inertiaProps('invitation'))
        ->id->toBe($invitation->id)
        ->text->toBe(__('workspaces.accept.ready.body_with_inviter', [
            'inviter' => 'Dana Okafor',
            'workspace' => $this->workspace->name,
            'role' => WorkspaceRole::labelFor('member'),
        ]))
        ->members->toBe(trans_choice('workspaces.invitation.members', 2, ['count' => 2]))
        ->url->toBe(route('app.frame.pending-invitations.update', ['workspace' => $invitee->currentWorkspace, 'invitation' => $invitation->id]));
});

test('accepting from the card joins the workspace', function (): void {
    $invitation = ($this->invite)();

    $invitee = User::factory()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    ($this->accept)($invitation)->assertOk()->assertJsonPath('url', route('app.home', $this->workspace));

    expect(($this->joined)($invitee))->toBeTrue()
        ->and(($this->stillThere)($invitation))->toBeFalse();
});

test('the emailed link for an invitation accepted from the card lands in the workspace', function (): void {
    $invitation = $this->workspace->workspaceInvitations()->make(['email' => 'later@example.test', 'role' => 'member']);
    $raw = $invitation->issueToken();
    $invitation->save();

    $this->actingAs(User::factory()->create(['email' => 'later@example.test']));

    ($this->accept)($invitation)->assertOk();

    $this->get(route('workspace-invitations.token.accept', ['token' => $raw]))
        ->assertRedirect(route('app.home', $this->workspace));
});

test('a cache outage does not stop the card from joining the workspace', function (): void {
    $invitation = ($this->invite)();

    $invitee = User::factory()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    config([
        'database.redis.unreachable' => [...config('database.redis.default'), 'port' => 1],
        'cache.stores.unreachable' => ['driver' => 'redis', 'connection' => 'unreachable'],
        'cache.default' => 'unreachable',
    ]);

    ($this->accept)($invitation);

    expect(($this->joined)($invitee))->toBeTrue();
});

test('accepting from a page of another workspace still joins the invited workspace', function (): void {
    $originalScopes = User::getAllGlobalScopes();

    try {
        $invitation = ($this->invite)();

        $invitee = User::factory()->withWorkspace()->create(['email' => 'later@example.test']);
        $this->actingAs($invitee);

        $this->putJson(route('app.frame.pending-invitations.update', ['workspace' => $invitee->currentWorkspace, 'invitation' => $invitation->id]))
            ->assertJsonPath('url', route('app.home', $this->workspace));

        expect(($this->joined)($invitee))->toBeTrue()
            ->and(($this->stillThere)($invitation))->toBeFalse();
    } finally {
        User::setAllGlobalScopes($originalScopes);
    }
});

test('suspending the User workspace scope during accept does not affect other models', function (): void {
    $originalUserScopes = User::getAllGlobalScopes();
    $markerScope = 'regression-marker-'.Str::random(8);

    try {
        $invitation = ($this->invite)();

        $invitee = User::factory()->withWorkspace()->create(['email' => 'later@example.test']);
        $this->actingAs($invitee);

        Event::listen(TeamMemberAdded::class, function () use ($markerScope): void {
            Workspace::addGlobalScope($markerScope, fn (Builder $query): Builder => $query);
        });

        $this->putJson(route('app.frame.pending-invitations.update', ['workspace' => $invitee->currentWorkspace, 'invitation' => $invitation->id]))
            ->assertJsonPath('url', route('app.home', $this->workspace));

        expect(($this->joined)($invitee))->toBeTrue()
            ->and(Workspace::hasGlobalScope($markerScope))->toBeTrue();
    } finally {
        User::setAllGlobalScopes($originalUserScopes);
    }
});

test('declining revokes the invitation without joining', function (): void {
    $invitation = ($this->invite)();

    $invitee = User::factory()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    ($this->decline)($invitation)->assertJsonPath('notice.status', 'success');

    expect(($this->stillThere)($invitation))->toBeFalse()
        ->and(($this->joined)($invitee))->toBeFalse();
});

test('declining shows the next invitation and no card after the last', function (): void {
    $invitations = collect([$this->workspace, User::factory()->withWorkspace()->create()->currentWorkspace])
        ->map(fn (Workspace $workspace, int $index): WorkspaceInvitation => WorkspaceInvitation::factory()->for($workspace)->create([
            'email' => 'later@example.test',
            'created_at' => now()->subMinutes(2 - $index),
        ]));

    $this->actingAs(User::factory()->create(['email' => 'later@example.test']));

    expect(($this->card)()['id'])->toBe($invitations->first()->id);

    ($this->decline)($invitations->first());
    expect(($this->card)()['id'])->toBe($invitations->last()->id);

    ($this->decline)($invitations->last());
    expect(($this->card)())->toBeNull();
});

test('a card whose invitation was revoked meanwhile says so on either button', function (string $button): void {
    $invitation = ($this->invite)();

    $invitee = User::factory()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    expect(($this->card)())->not->toBeNull();
    $invitation->delete();

    ($this->{$button})($invitation)->assertJsonPath('notice', ['status' => 'danger', 'title' => __('workspaces.accept.no_longer_valid'), 'body' => null, 'links' => []]);

    expect(($this->card)())->toBeNull()
        ->and(($this->joined)($invitee))->toBeFalse();
})->with(['accept', 'decline']);

test('another users invitation is invisible and can be neither accepted nor declined', function (): void {
    $invitation = ($this->invite)(['email' => 'someone@example.test']);

    $stranger = User::factory()->create();
    $this->actingAs($stranger);

    expect(($this->card)())->toBeNull();

    ($this->accept)($invitation)->assertJsonPath('notice.status', 'danger');
    ($this->decline)($invitation)->assertJsonPath('notice.status', 'danger');

    expect(($this->joined)($stranger))->toBeFalse()
        ->and(($this->stillThere)($invitation))->toBeTrue();
});

test('an invitation email matching only by case can still be accepted', function (): void {
    $invitation = ($this->invite)();

    $invitee = User::factory()->create(['email' => 'LATER@Example.Test']);
    $this->actingAs($invitee);

    expect(($this->card)()['id'])->toBe($invitation->id);

    ($this->accept)($invitation)->assertJsonPath('url', route('app.home', $this->workspace));

    expect(($this->joined)($invitee))->toBeTrue();
});

test('an invitation that is :dataset is neither listed nor acceptable', function (Closure $prepare): void {
    $invitation = ($this->invite)();
    $prepare($this->workspace, $invitation);

    $invitee = User::factory()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    expect(($this->card)())->toBeNull();

    ($this->accept)($invitation)->assertJsonPath('notice.status', 'danger');

    expect(($this->joined)($invitee))->toBeFalse()
        ->and(($this->stillThere)($invitation))->toBeTrue();
})->with([
    'expired' => [fn (Workspace $workspace, WorkspaceInvitation $invitation): bool => $invitation->update(['expires_at' => now()->subDay()])],
    'without an expiry' => [fn (Workspace $workspace, WorkspaceInvitation $invitation): bool => $invitation->update(['expires_at' => null])],
    'to a workspace scheduled for deletion' => [fn (Workspace $workspace, WorkspaceInvitation $invitation): bool => $workspace->forceFill(['scheduled_deletion_at' => now()->addDays(30)])->save()],
]);

test('a user scheduled for deletion is offered no card and cannot accept', function (): void {
    $invitation = ($this->invite)();

    $invitee = User::factory()->scheduledForDeletion()->create(['email' => 'later@example.test']);
    $this->actingAs($invitee);

    $this->get(route('app.new'))->assertRedirect(route('app.scheduled-deletion'));
    ($this->accept)($invitation);

    expect(($this->joined)($invitee))->toBeFalse()
        ->and(($this->stillThere)($invitation))->toBeTrue();
});

test('a user with no pending invitations gets no card on the page', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    expect(($this->card)())->toBeNull()
        ->and($this->get(route('app.home', $user->currentWorkspace))->assertOk()->inertiaProps('invitation'))->toBeNull();
});

test('an unverified account is offered no invitation and can neither accept nor decline one', function (): void {
    $invitation = ($this->invite)(['email' => 'newhire@acme.test', 'role' => 'admin']);

    $intruder = User::factory()->unverified()->create(['email' => 'newhire@acme.test']);
    $this->actingAs($intruder);

    expect(resolve(PendingInvitationsQuery::class)->for($intruder))->toBeEmpty();

    ($this->accept)($invitation);
    ($this->decline)($invitation);

    expect(fn () => resolve(DeclineWorkspaceInvitation::class)->decline($intruder, $invitation))
        ->toThrow(HttpException::class);

    expect(($this->joined)($intruder))->toBeFalse()
        ->and(($this->stillThere)($invitation))->toBeTrue();
});
