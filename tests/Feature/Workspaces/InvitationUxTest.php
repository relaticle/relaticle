<?php

declare(strict_types=1);

use App\Jobs\Email\SyncSubscriberJob;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Web\Auth\Controllers\SignInController;
use App\Web\Auth\ViewModels\SignInViewModel;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

mutates(SignInController::class, SignInViewModel::class);

beforeEach(function (): void {
    $this->signUp = function (string $email): TestResponse {
        $this->postJson(route('app.login.method'), ['email' => $email])->assertOk();

        return $this->postJson(route('app.register.store'), ['email' => $email, 'password' => 'correct-horse-battery']);
    };
});

function acceptUrlFor(WorkspaceInvitation $invitation): string
{
    $rawToken = $invitation->issueToken();
    $invitation->save();

    return route('workspace-invitations.token.accept', ['token' => $rawToken]);
}

test('guest clicking a workspace invitation link is redirected to the login page', function (bool $accountExists): void {
    $workspace = Workspace::factory()->create(['name' => 'Acme Corp']);
    $email = $accountExists ? 'existing@example.com' : 'newuser@example.com';

    if ($accountExists) {
        User::factory()->create(['email' => $email]);
    }

    $invitation = WorkspaceInvitation::factory()->create([
        'workspace_id' => $workspace->id,
        'email' => $email,
    ]);

    $acceptUrl = acceptUrlFor($invitation);

    $this->get($acceptUrl)
        ->assertRedirect(route('app.login'));
})->with([
    'no existing account' => false,
    'existing account' => true,
]);

test('guest with a well-formed token for a since-deleted invitation is sent to login', function (): void {
    $acceptUrl = route('workspace-invitations.token.accept', ['token' => Str::random(40)]);

    $this->get($acceptUrl)
        ->assertRedirect(route('app.login'));
});

test('guest clicking invitation link sees the workspace name banner on the login page', function (): void {
    $workspace = Workspace::factory()->create(['name' => 'Acme Corp']);

    $invitation = WorkspaceInvitation::factory()->create([
        'workspace_id' => $workspace->id,
        'email' => 'newuser@example.com',
    ]);

    $this->get(acceptUrlFor($invitation));

    expect($this->get(route('app.login'))->inertiaProps('invitedTo.workspace'))->toBe('Acme Corp');
});

test('login page without an invitation shows no invitation banner and leaves the email blank', function (): void {
    $page = $this->get(route('app.login'))->assertOk();

    expect($page->inertiaProps('invitedTo'))->toBeNull()
        ->and($page->inertiaProps('email'))->toBe('');
});

test('a mixed-case invitation still auto-verifies the signup for that mailbox', function (): void {
    $workspace = Workspace::factory()->create();

    $invitation = WorkspaceInvitation::factory()->create([
        'workspace_id' => $workspace->id,
        'email' => 'Invited-Case@Gmail.com',
    ]);

    expect($invitation->refresh()->email)->toBe('invited-case@gmail.com');

    $this->get(acceptUrlFor($invitation));

    ($this->signUp)('INVITED-CASE@GMAIL.COM')->assertOk()->assertJsonPath('refusal', null);

    $user = User::where('email', 'invited-case@gmail.com')->first();
    expect($user)->not->toBeNull();
    expect($user->hasVerifiedEmail())->toBeTrue();
});

test('signing up via an invitation link gets a mailcoach subscriber synced', function (): void {
    Queue::fake([SyncSubscriberJob::class]);
    config()->set('mailcoach-sdk.enabled_subscribers_sync', true);
    config()->set('mailcoach-sdk.subscribers_list_id', 'test-list-id');

    $workspace = Workspace::factory()->create();

    $invitation = WorkspaceInvitation::factory()->create([
        'workspace_id' => $workspace->id,
        'email' => 'invited@gmail.com',
    ]);

    $this->get(acceptUrlFor($invitation));

    ($this->signUp)('invited@gmail.com')->assertOk()->assertJsonPath('refusal', null);

    $user = User::where('email', 'invited@gmail.com')->first();
    expect($user)->not->toBeNull();
    expect($user->hasVerifiedEmail())->toBeTrue();

    Queue::assertPushed(SyncSubscriberJob::class, fn (SyncSubscriberJob $job): bool => invade($job)->userId === (string) $user->id);
});

test('signing up without an invitation does not trigger subscriber sync', function (): void {
    Queue::fake([SyncSubscriberJob::class]);
    config()->set('mailcoach-sdk.enabled_subscribers_sync', true);
    config()->set('mailcoach-sdk.subscribers_list_id', 'test-list-id');

    ($this->signUp)('noninvited@gmail.com')->assertOk()->assertJsonPath('refusal', null);

    $user = User::where('email', 'noninvited@gmail.com')->first();
    expect($user)->not->toBeNull();
    expect($user->hasVerifiedEmail())->toBeFalse();

    Queue::assertNotPushed(SyncSubscriberJob::class);
});

test('an invitation to a workspace scheduled for deletion shows no workspace banner on login', function (): void {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $workspace->forceFill(['scheduled_deletion_at' => now()->addDays(30)])->save();

    $invitation = $workspace->workspaceInvitations()->make(['email' => 'guest@example.test', 'role' => 'member']);
    $raw = $invitation->issueToken();
    $invitation->save();

    session(['url.intended' => route('workspace-invitations.token.accept', ['token' => $raw])]);

    expect($this->get(route('app.login'))->assertOk()->inertiaProps('invitedTo'))->toBeNull();
});
