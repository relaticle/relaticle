<?php

declare(strict_types=1);

use App\Enums\Notifications\NotificationChannel;
use App\Enums\Notifications\NotificationType;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Web\Account\Controllers\UnsubscribeController;
use App\Web\Auth\Controllers\ConnectorConsentController;
use App\Web\Auth\Controllers\IdentityController;
use App\Web\Auth\Controllers\TwoFactorChallengeController;
use App\Web\Workspaces\Controllers\InvitationLinkController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Passport\Client;

mutates(TwoFactorChallengeController::class, IdentityController::class, InvitationLinkController::class, ConnectorConsentController::class, UnsubscribeController::class);
pest()->group('webkit');

beforeEach(function (): void {
    $this->withVite();
    $this->client = static fn (User $user, string $callback): Client => Client::query()->forceCreate([
        'id' => (string) Str::uuid(),
        'name' => 'Claude',
        'redirect_uris' => [$callback],
        'grant_types' => ['authorization_code', 'refresh_token'],
        'revoked' => false,
        'owner_type' => $user->getMorphClass(),
        'owner_id' => $user->getKey(),
    ]);
});

it('asks for the code after the password, and takes a recovery code instead', function (): void {
    $user = User::factory()->withConfirmedMfa()->withWorkspace()->create();

    $this->visit('/app/login')
        ->type('email', $user->email)
        ->press('Continue')
        ->type('password', 'password')
        ->press('Sign in')
        ->assertPathIs('/two-factor-challenge')
        ->assertNoAccessibilityIssues(3)
        ->type('[autocomplete=one-time-code]:not([aria-hidden=true])', '000000')
        ->press('Verify')
        ->assertSee('That code is not valid')
        ->assertNoAccessibilityIssues(3)
        ->click('Use a recovery code')
        ->assertScript('document.activeElement.name', 'recovery_code')
        ->assertDontSee('That code is not valid')
        ->type('recovery_code', 'recovery-code-one')
        ->press('Verify')
        ->assertPathIs("/app/{$user->currentWorkspace->slug}")
        ->assertNoJavaScriptErrors();

    $this->assertAuthenticatedAs($user);
});

it('offers a passkey quietly, and says why it fails once the member asks for it', function (): void {
    $user = User::factory()->withWorkspace()->create(['password' => null]);
    createPasskey($user);

    $page = $this->visit('/app/login')->assertSee('Continue');
    waitForPage($page, fn (): bool => $page->script('performance.getEntriesByType("resource").some(({ name }) => name.includes("/passkeys/login/options"))'));

    $page->wait(0.5)
        ->assertDontSee('Try the passkey again')
        ->type('email', $user->email)
        ->press('Continue')
        ->assertSee('Try the passkey again')
        ->assertNoJavaScriptErrors();
});

it('says so in words when the browser cannot ask for a passkey', function (): void {
    $user = User::factory()->withWorkspace()->create(['password' => null]);
    createPasskey($user);

    $page = $this->visit('/app/login')->type('email', $user->email);
    $page->script('Object.defineProperty(navigator, "credentials", { value: undefined })');

    $page->press('Continue')
        ->assertSee(__('auth.login.unsupported'))
        ->assertNoJavaScriptErrors();
});

it('asks for the password again and says when it is wrong', function (): void {
    $user = User::factory()->withWorkspace()->create();
    createPasskey($user);

    visitAs($user, '/user/confirm-password', 1440, 900)
        ->assertScript('document.activeElement.name', 'password')
        ->assertSee('Use your passkey instead')
        ->assertNoAccessibilityIssues(3)
        ->type('password', 'wrong-password')
        ->press('Continue')
        ->assertSee('The provided password is incorrect.')
        ->assertNoAccessibilityIssues(3)
        ->assertNoJavaScriptErrors();
});

it('joins a workspace from the link of an invitation', function (): void {
    $host = Workspace::factory()->create(['name' => 'Harbor Freight Partners']);
    $user = User::factory()->withWorkspace()->create();
    $token = '';
    WorkspaceInvitation::factory()->withToken($token)->create(['workspace_id' => $host->id, 'email' => $user->email, 'role' => 'member']);

    visitAs($user, "/invitations/{$token}", 1440, 900)
        ->assertSee($user->email)
        ->assertNoAccessibilityIssues(3)
        ->click(byRole('button', 'Join Harbor Freight Partners'))
        ->assertPathIs("/app/{$host->slug}")
        ->assertSee('You have joined Harbor Freight Partners.')
        ->assertNoJavaScriptErrors();
});

it('lists what an app may do in the workspace the person picks', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $shared = Workspace::factory()->create(['name' => 'Blue Ridge Advisory']);
    $shared->users()->attach($user, ['role' => 'viewer']);

    visitAs($user, authorizeUrl(($this->client)($user, 'https://example.com/callback'), ['scope' => 'create delete']), 393, 852)
        ->assertSee('Create and update them')
        ->assertButtonEnabled('Authorize')
        ->assertNoAccessibilityIssues(3)
        ->click('Blue Ridge Advisory')
        ->assertSee('Your role in this workspace allows nothing Claude asked for.')
        ->assertDontSee('Create and update them')
        ->assertButtonDisabled('Authorize')
        ->assertNoAccessibilityIssues(3)
        ->assertNoJavaScriptErrors();
});

it('lets an app in again after going back', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $page = visitAs($user, '/up', 1440, 900);
    $callback = $page->url();

    $page->navigate(authorizeUrl(($this->client)($user, $callback), ['scope' => 'read', 'redirect_uri' => $callback]))
        ->press('Authorize')
        ->assertPathIs('/up')
        ->assertQueryStringHas('code')
        ->back()
        ->assertPathIs('/oauth/authorize')
        ->press('Authorize')
        ->assertPathIs('/up')
        ->assertQueryStringHas('code');

    expect(DB::table('oauth_auth_codes')->count())->toBe(2);
});

it('turns the digest off from the link of its mail, once the person agrees', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $wantsDigest = fn (): bool => $user->fresh()->wantsNotification(NotificationType::TaskDigest, NotificationChannel::Email);

    $page = $this->visit(URL::signedRoute('mail.unsubscribe', ['user' => $user, 'type' => NotificationType::TaskDigest]))
        ->assertSee('Stop the daily digest?')
        ->assertNoAccessibilityIssues(3);
    expect($wantsDigest())->toBeTrue();

    $page->press('Unsubscribe')
        ->assertSee('You are unsubscribed')
        ->assertNoAccessibilityIssues(3)
        ->assertNoJavaScriptErrors();
    expect($wantsDigest())->toBeFalse();
});
