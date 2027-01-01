<?php

declare(strict_types=1);

use App\Console\Commands\CleanupExpiredInvitationsCommand;
use App\Domain\Workspaces\Actions\ResendWorkspaceInvitation;
use App\Mail\WorkspaceInvitationMail;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use Illuminate\Support\Facades\Mail;

mutates(WorkspaceInvitation::class, ResendWorkspaceInvitation::class);

test('invitation with future expires_at is not expired', function (): void {
    $invitation = WorkspaceInvitation::factory()->expiresIn(3)->make();

    expect($invitation->isExpired())->toBeFalse();
});

test('invitation with past expires_at is expired', function (): void {
    $invitation = WorkspaceInvitation::factory()->expired()->make();

    expect($invitation->isExpired())->toBeTrue();
});

test('invitation with null expires_at is expired', function (): void {
    $invitation = WorkspaceInvitation::factory()->withoutExpiry()->make();

    expect($invitation->isExpired())->toBeTrue();
});

test('invitation expiring exactly now is expired', function (): void {
    $invitation = WorkspaceInvitation::factory()->make([
        'expires_at' => now(),
    ]);

    $this->travel(1)->seconds();

    expect($invitation->isExpired())->toBeTrue();
});

test('cleanup command purges old expired invitations', function (): void {
    WorkspaceInvitation::factory()->create([
        'expires_at' => now()->subDays(31),
    ]);

    WorkspaceInvitation::factory()->create([
        'expires_at' => now()->subDays(40),
    ]);

    WorkspaceInvitation::factory()->create([
        'expires_at' => now()->addDay(),
    ]);

    $this->artisan(CleanupExpiredInvitationsCommand::class)
        ->expectsOutputToContain('Purged 2 expired invitation(s)')
        ->assertExitCode(0);

    expect(WorkspaceInvitation::count())->toBe(1);
});

test('cleanup command skips recently expired invitations', function (): void {
    WorkspaceInvitation::factory()->create([
        'expires_at' => now()->subDays(5),
    ]);

    $this->artisan(CleanupExpiredInvitationsCommand::class)
        ->expectsOutputToContain('Purged 0 expired invitation(s)')
        ->assertExitCode(0);

    expect(WorkspaceInvitation::count())->toBe(1);
});

test('cleanup command handles empty table', function (): void {
    $this->artisan(CleanupExpiredInvitationsCommand::class)
        ->expectsOutputToContain('Purged 0 expired invitation(s)')
        ->assertExitCode(0);
});

test('revoke action label reads "Revoke"', function (): void {
    expect(__('workspaces.actions.revoke_workspace_invitation'))->toBe('Revoke');
});

test('resending re-issues the token, extends the expiry and mails a working link', function (): void {
    Mail::fake();

    $this->actingAs($user = User::factory()->withWorkspace()->create());
    $workspace = $user->currentWorkspace;

    $invitation = $workspace->workspaceInvitations()->create([
        'email' => 'legacy@example.test',
        'role' => 'member',
        'expires_at' => now()->addDay(),
    ]);

    expect($invitation->token)->toBeNull();

    $this->put(route('app.frame.invitations.update', ['workspace' => $workspace, 'invitation' => $invitation->id]))
        ->assertInertiaFlash('toast.status', 'success');

    $invitation->refresh();

    expect($invitation->token)->not->toBeNull()
        ->and($invitation->expires_at->isAfter(now()->addHours(47)))->toBeTrue();

    Mail::assertNotSent(WorkspaceInvitationMail::class);
    Mail::assertQueued(WorkspaceInvitationMail::class, function (WorkspaceInvitationMail $mail) use ($invitation): bool {
        $resolved = WorkspaceInvitation::findByRawToken($mail->rawToken);
        $expectedUrl = route('workspace-invitations.token.accept', ['token' => $mail->rawToken]);

        return $mail->hasTo('legacy@example.test')
            && $mail->afterCommit === true
            && $mail->rawToken !== $invitation->token
            && $resolved instanceof WorkspaceInvitation
            && $resolved->is($invitation)
            && str_contains($mail->render(), $expectedUrl);
    });
});
