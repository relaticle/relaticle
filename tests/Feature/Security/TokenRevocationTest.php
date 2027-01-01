<?php

declare(strict_types=1);

use App\Actions\Auth\RevokeUserTokens;
use App\Models\User;
use App\Support\Auth\AuthenticationSession;
use App\Support\Auth\IdentityConfirmation;
use App\Web\Account\Controllers\BrowserSessionController;
use App\Web\Account\Controllers\PasswordController;
use App\Web\Auth\Controllers\NewPasswordController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Passport\Client;

mutates(
    RevokeUserTokens::class,
    PasswordController::class,
    BrowserSessionController::class,
    NewPasswordController::class,
);

function issueTokensFor(User $user): void
{
    $user->createToken('cli');

    $client = Client::query()->forceCreate([
        'id' => (string) Str::uuid(),
        'name' => 'Claude',
        'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
        'grant_types' => ['authorization_code', 'refresh_token'],
        'revoked' => false,
        'owner_type' => $user->getMorphClass(),
        'owner_id' => $user->getKey(),
    ]);

    $accessTokenId = Str::random(80);

    DB::table('oauth_access_tokens')->insert([
        'id' => $accessTokenId,
        'user_id' => $user->getKey(),
        'client_id' => $client->getKey(),
        'name' => 'Claude',
        'scopes' => '["mcp:use"]',
        'revoked' => false,
        'created_at' => now(),
        'updated_at' => now(),
        'expires_at' => now()->addDays(30),
    ]);

    DB::table('oauth_refresh_tokens')->insert([
        'id' => Str::random(80),
        'access_token_id' => $accessTokenId,
        'revoked' => false,
        'expires_at' => now()->addDays(90),
    ]);

    DB::table('oauth_auth_codes')->insert([
        'id' => Str::random(80),
        'user_id' => $user->getKey(),
        'client_id' => $client->getKey(),
        'scopes' => '["mcp:use"]',
        'revoked' => false,
        'expires_at' => now()->addMinutes(10),
    ]);

    DB::table('oauth_device_codes')->insert([
        'id' => Str::random(80),
        'user_id' => $user->getKey(),
        'client_id' => $client->getKey(),
        'user_code' => Str::upper(Str::random(8)),
        'scopes' => '["mcp:use"]',
        'revoked' => false,
        'expires_at' => now()->addMinutes(10),
    ]);
}

function expectNoUsableTokens(User $user): void
{
    expect($user->tokens()->count())->toBe(0)
        ->and(DB::table('oauth_access_tokens')->where('user_id', $user->getKey())->where('revoked', false)->count())->toBe(0)
        ->and(DB::table('oauth_refresh_tokens')->where('revoked', false)->count())->toBe(0)
        ->and(DB::table('oauth_auth_codes')->where('user_id', $user->getKey())->where('revoked', false)->count())->toBe(0)
        ->and(DB::table('oauth_device_codes')->where('user_id', $user->getKey())->where('revoked', false)->count())->toBe(0);
}

test('the action removes sanctum tokens and revokes passport tokens', function (): void {
    $user = User::factory()->withWorkspace()->create();
    issueTokensFor($user);

    resolve(RevokeUserTokens::class)->execute($user);

    expectNoUsableTokens($user);
    expect(DB::table('oauth_access_tokens')->where('user_id', $user->getKey())->count())->toBe(1);
});

test('the action leaves another user\'s tokens alone', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $other = User::factory()->withWorkspace()->create();
    issueTokensFor($user);
    issueTokensFor($other);

    resolve(RevokeUserTokens::class)->execute($user);

    expect($other->tokens()->count())->toBe(1)
        ->and(DB::table('oauth_access_tokens')->where('user_id', $other->getKey())->where('revoked', false)->count())->toBe(1);
});

test('changing the password revokes tokens and keeps the current session', function (): void {
    $this->actingAs($user = User::factory()->withWorkspace()->create());
    AuthenticationSession::markComplete($user);
    issueTokensFor($user);

    $this->postJson(route('app.frame.account.identity.store', $user->currentWorkspace), ['change' => 'set_password', 'password' => 'password'])->assertOk();
    $this->put(route('app.frame.account.password.update', $user->currentWorkspace), ['password' => 'new-password', 'password_confirmation' => 'new-password'])
        ->assertInertiaFlash('toast.title', __('Saved'));

    expectNoUsableTokens($user);
    $this->assertAuthenticatedAs($user);
});

test('resetting the password through the emailed link revokes tokens', function (): void {
    $user = User::factory()->withWorkspace()->create();
    issueTokensFor($user);
    $token = Password::broker('users')->createToken($user);

    $this->postJson(URL::signedRoute('app.password.reset', ['email' => $user->email, 'token' => $token]), [
        'password' => 'new-secure-password',
        'password_confirmation' => 'new-secure-password',
    ])->assertOk();

    expectNoUsableTokens($user);
});

test('a failed password reset keeps tokens', function (): void {
    $user = User::factory()->withWorkspace()->create();
    issueTokensFor($user);

    $this->postJson(URL::signedRoute('app.password.reset', ['email' => $user->email, 'token' => 'invalid-token']), [
        'password' => 'new-secure-password',
        'password_confirmation' => 'new-secure-password',
    ]);

    expect($user->tokens()->count())->toBe(1)
        ->and(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('logging out other browsers revokes tokens and keeps the current session', function (): void {
    config(['session.driver' => 'array']);

    $this->actingAs($user = User::factory()->withWorkspace()->create());
    AuthenticationSession::markComplete($user);
    IdentityConfirmation::markConfirmed();
    issueTokensFor($user);

    $this->delete(route('app.frame.account.sessions.destroy', $user->currentWorkspace))->assertRedirect();

    expectNoUsableTokens($user);
    $this->assertAuthenticatedAs($user);
});
