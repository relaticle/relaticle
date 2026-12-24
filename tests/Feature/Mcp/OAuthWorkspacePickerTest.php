<?php

declare(strict_types=1);

use App\Enums\SocialiteProvider;
use App\Features\EmailIntegration;
use App\Filament\Pages\CreateWorkspace;
use App\Http\Controllers\Mcp\ApproveAuthorizationController;
use App\Http\Middleware\RequireConsent;
use App\Http\Middleware\ResumeConnectorAuthorization;
use App\Http\Middleware\SetApiWorkspaceContext;
use App\Listeners\Mcp\CopyWorkspaceIdToAccessToken;
use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\WhoAmiTool;
use App\Models\Passport\AuthCode;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Support\Passport\WorkspaceBearerTokenResponse;
use Defuse\Crypto\Crypto;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Laravel\Pennant\Feature;
use Laravel\Sanctum\Sanctum;
use Laravel\Socialite\Facades\Socialite;
use Relaticle\SystemAdmin\Enums\SystemAdministratorRole;
use Relaticle\SystemAdmin\Models\SystemAdministrator;

mutates(
    ApproveAuthorizationController::class,
    RequireConsent::class,
    ResumeConnectorAuthorization::class,
    AuthCode::class,
    CopyWorkspaceIdToAccessToken::class,
    SetApiWorkspaceContext::class,
    WorkspaceBearerTokenResponse::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->personalWorkspace = $this->user->personalWorkspace();
    $this->otherWorkspace = Workspace::factory()->create();
    $this->otherWorkspace->users()->attach($this->user, ['role' => 'member']);
    $this->user->refresh();

    $this->client = Client::query()->forceCreate([
        'id' => (string) Str::uuid(),
        'name' => 'Test MCP Client',
        'redirect_uris' => ['https://example.com/callback'],
        'grant_types' => ['authorization_code', 'refresh_token'],
        'revoked' => false,
        'owner_type' => $this->user->getMorphClass(),
        'owner_id' => $this->user->getKey(),
    ]);
});

/**
 * The authorize endpoint with a valid PKCE challenge, so each test only has to
 * name the parameters it actually cares about.
 *
 * @param  array<string, string>  $overrides
 */
function authorizeUrl(Client $client, array $overrides = []): string
{
    return '/oauth/authorize?'.http_build_query([
        'client_id' => $client->getKey(),
        'redirect_uri' => 'https://example.com/callback',
        'response_type' => 'code',
        'scope' => '',
        'state' => 'test-state',
        'code_challenge' => str_repeat('a', 43),
        'code_challenge_method' => 'S256',
        ...$overrides,
    ]);
}

it('refuses an authorization request meant for another server with an oauth invalid_target error', function (): void {
    $this->actingAs($this->user);

    $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use', 'resource' => 'https://attacker.example/mcp']))
        ->assertBadRequest()
        ->assertExactJson([
            'error' => 'invalid_target',
            'error_description' => __('mcp.consent.invalid_resource'),
        ]);
});

it('authorizes a request that names this MCP server as its resource', function (string $resource): void {
    $this->actingAs($this->user);

    $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use', 'resource' => $resource]))
        ->assertOk();
})->with([
    'as published' => fn (): string => url()->getMcpUrl(),
    'with a trailing slash' => fn (): string => url()->getMcpUrl().'/',
    'with the scheme and host in upper case' => fn (): string => strtoupper(url('/')).'/mcp',
    'with the default port spelled out' => fn (): string => preg_replace(
        '#^(https?)://([^/]+)#',
        '$1://$2:'.(str_starts_with(url('/'), 'https') ? 443 : 80),
        url()->getMcpUrl(),
    ),
]);

it('authorizes the resource production MCP clients send', function (): void {
    config(['app.url' => 'https://relaticle.com', 'app.mcp_domain' => 'mcp.relaticle.com']);
    $this->actingAs($this->user);

    $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use', 'resource' => 'https://mcp.relaticle.com']))
        ->assertOk();
});

it('lists the email access the role allows on the consent screen', function (): void {
    $this->actingAs($this->user);

    $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use']))
        ->assertOk()
        ->assertSee('Read the email you can see in this workspace')
        ->assertSee('Save email drafts for you to review')
        ->assertSee('Send email as you, after a hold you can cancel')
        ->assertSee('data-abilities="read create update delete email:read email:draft email:send"', false);
});

it('lists no sending and no writing for a workspace where the user is a viewer', function (): void {
    $this->otherWorkspace->users()->updateExistingPivot($this->user->getKey(), ['role' => 'viewer']);

    $this->actingAs($this->user->refresh());

    $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use']))
        ->assertOk()
        ->assertSee('data-abilities="read email:read email:draft"', false);
});

/** @return list<string> */
function shownConsentLines(string $content): array
{
    preg_match_all('/data-abilities-any="([^"]+)"(\s+hidden)?/', $content, $lines, PREG_SET_ORDER);

    return array_values(array_map(
        fn (array $line): string => $line[1],
        array_filter($lines, fn (array $line): bool => ! isset($line[2])),
    ));
}

it('lists every record line a viewer\'s MCP connector gets, though the request names one record scope', function (): void {
    $this->otherWorkspace->users()->updateExistingPivot($this->user->getKey(), ['role' => 'viewer']);
    $this->user->refresh()->switchWorkspace($this->otherWorkspace);

    $this->actingAs($this->user);

    $content = (string) $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use delete']))->assertOk()->getContent();

    expect(shownConsentLines($content))->toBe(['read', 'email:read', 'email:draft']);
});

it('lists every line to an owner whose MCP connector names one record scope', function (): void {
    $this->actingAs($this->user);

    $content = (string) $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use delete']))->assertOk()->getContent();

    expect(shownConsentLines($content))->toBe(['read', 'create update', 'delete', 'email:read', 'email:draft', 'email:send']);
});

it('lists only the named record lines to an owner whose REST client names two record scopes', function (): void {
    $this->actingAs($this->user);

    $content = (string) $this->get(authorizeUrl($this->client, ['scope' => 'read delete']))->assertOk()->getContent();

    expect(shownConsentLines($content))->toBe(['read', 'delete']);
});

it('hides the permissions the role lacks in the preselected workspace', function (): void {
    $this->otherWorkspace->users()->updateExistingPivot($this->user->getKey(), ['role' => 'viewer']);
    $this->user->refresh()->switchWorkspace($this->otherWorkspace);

    $this->actingAs($this->user);

    $content = (string) $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use']))->assertOk()->getContent();

    expect($content)
        ->toMatch('/data-abilities-any="email:send"\s+hidden/')
        ->toMatch('/data-abilities-any="delete"\s+hidden/')
        ->not->toMatch('/data-abilities-any="email:read"\s+hidden/')
        ->not->toMatch('/data-abilities-any="read"\s+hidden/');
});

it('lists no email access while the email feature is off', function (): void {
    Feature::define(EmailIntegration::class, false);

    $this->actingAs($this->user);

    $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use']))
        ->assertOk()
        ->assertDontSee('Read the email you can see in this workspace')
        ->assertSee('data-abilities="read create update delete"', false);
});

it('lists no email access for a REST client', function (): void {
    $this->actingAs($this->user);

    $this->get(authorizeUrl($this->client, ['scope' => 'read']))
        ->assertOk()
        ->assertSee('Read and search your records')
        ->assertDontSee('Read the email you can see in this workspace');
});

it('renders the consent view with the user\'s workspaces', function (): void {
    $this->actingAs($this->user);

    $response = $this->get(authorizeUrl($this->client));

    $response->assertOk();
    $response->assertSee($this->personalWorkspace->name);
    $response->assertSee($this->otherWorkspace->name);
    $response->assertSee('name="workspace_id"', false);
});

function urlAfterFirstWorkspace(): string
{
    return livewire(CreateWorkspace::class)
        ->fillForm(['name' => 'Harbor Lane Studio'])
        ->call('register')
        ->assertHasNoFormErrors()
        ->effects['redirect'];
}

it('returns a person with no workspace to the consent page once they create one', function (): void {
    $newcomer = User::factory()->create();
    $this->actingAs($newcomer);

    $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use']))->assertRedirect(url()->getAppUrl());

    $setupUrl = urlAfterFirstWorkspace();
    $consentUrl = (string) $this->get($setupUrl)
        ->assertRedirectContains('/oauth/authorize?')
        ->headers->get('Location');

    $this->actingAs($newcomer->fresh())
        ->get($consentUrl)
        ->assertOk()
        ->assertSee('Harbor Lane Studio')
        ->assertSee('value="test-state"', false);

    $this->get($setupUrl)->assertOk();
});

it('returns an invited person to the consent page once they join', function (): void {
    $newcomer = User::factory()->create();
    $token = '';
    WorkspaceInvitation::factory()->withToken($token)->create([
        'workspace_id' => $this->otherWorkspace->getKey(),
        'email' => $newcomer->email,
    ]);
    $this->actingAs($newcomer);

    $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use']))->assertRedirect(url()->getAppUrl());

    $workspaceUrl = (string) $this->post(route('workspace-invitations.token.join', ['token' => $token]))
        ->assertRedirect()
        ->headers->get('Location');

    $this->get($workspaceUrl)->assertRedirectContains('/oauth/authorize?');
});

it('asks a person who signs up from a prompt=login request to sign in only once', function (): void {
    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('new-person', 'Ana Reyes', 'ana@example.com'),
    );

    $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use', 'prompt' => 'login']))->assertRedirect(route('login'));

    $afterSignup = (string) $this->get(route('auth.socialite.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'test-code']))
        ->assertRedirectContains('/oauth/authorize?')
        ->headers->get('Location');

    $this->get($afterSignup)->assertRedirect(url()->getAppUrl());

    $consentUrl = (string) $this->get(urlAfterFirstWorkspace())
        ->assertRedirectContains('/oauth/authorize?')
        ->headers->get('Location');

    $this->actingAs(User::query()->where('email', 'ana@example.com')->sole())
        ->get($consentUrl)
        ->assertOk()
        ->assertSee('Harbor Lane Studio');
});

it('does not return a person to a request the authorization server refused', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(authorizeUrl($this->client, ['redirect_uri' => 'https://attacker.example/callback']))->assertUnauthorized();

    $this->get(urlAfterFirstWorkspace())->assertOk();
});

it('names the host the connector sends the authorization back to', function (): void {
    $this->actingAs($this->user);

    $this->client->forceFill(['redirect_uris' => ['https://attacker.example.net/cb']])->save();

    $this->get(authorizeUrl($this->client, ['redirect_uri' => 'https://attacker.example.net/cb']))
        ->assertOk()
        ->assertSee('attacker.example.net');
});

it('names the registered host when the client omits the redirect uri', function (): void {
    $this->actingAs($this->user);

    $this->client->forceFill(['redirect_uris' => ['https://only-registered.example.net/cb']])->save();

    $this->get(authorizeUrl($this->client, ['redirect_uri' => null]))
        ->assertOk()
        ->assertSee('only-registered.example.net');
});

it('spells out what the connector will be able to do, including deletion', function (): void {
    $this->actingAs($this->user);

    $response = $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use']));

    $response->assertOk();
    $response->assertSee('Read and search your records');
    $response->assertSee('Create and update them');
    $response->assertSee('Delete them. You can restore deleted records.');
});

it('lists only the permissions a REST client asks for', function (): void {
    $this->actingAs($this->user);

    $response = $this->get(authorizeUrl($this->client, ['scope' => 'read create update']));

    $response->assertOk();
    $response->assertSee('Read and search your records');
    $response->assertSee('Create and update them');
    $response->assertDontSee('Delete them');
});

it('lists only the write permission for a create-only REST client', function (): void {
    $this->actingAs($this->user);

    $response = $this->get(authorizeUrl($this->client, ['scope' => 'create']));

    $response->assertOk();
    $response->assertDontSee('Read and search your records');
    $response->assertSee('Create and update them');
    $response->assertDontSee('Delete them');
});

it('lists every permission for an MCP client', function (): void {
    $this->actingAs($this->user);

    $response = $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use']));

    $response->assertOk();
    $response->assertSee('Read and search your records');
    $response->assertSee('Create and update them');
    $response->assertSee('Delete them');
});

it('rejects the approve POST without a workspace_id', function (): void {
    $this->actingAs($this->user);

    $this->get(authorizeUrl($this->client));

    $response = $this->from('/oauth/authorize')->post('/oauth/authorize', [
        'state' => 'test-state',
        'client_id' => $this->client->getKey(),
        'auth_token' => session('authToken'),
    ]);

    $response->assertSessionHasErrors('workspace_id');
});

it('rejects the approve POST when the user does not belong to the workspace', function (): void {
    $foreignWorkspace = Workspace::factory()->create();

    $this->actingAs($this->user);

    $this->get(authorizeUrl($this->client));

    $response = $this->post('/oauth/authorize', [
        'state' => 'test-state',
        'client_id' => $this->client->getKey(),
        'auth_token' => session('authToken'),
        'workspace_id' => $foreignWorkspace->getKey(),
    ]);

    $response->assertForbidden();
});

it('sends an account without a verified email to verify before it approves a connector', function (): void {
    $this->user->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($this->user);

    $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use']));

    $this->post('/oauth/authorize', [
        'state' => 'test-state',
        'client_id' => $this->client->getKey(),
        'auth_token' => session('authToken'),
        'workspace_id' => $this->otherWorkspace->getKey(),
    ])->assertRedirect();

    expect(AuthCode::query()->where('user_id', $this->user->getKey())->exists())->toBeFalse();
});

it('refuses an account without a verified email in the approve controller itself', function (): void {
    $this->user->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($this->user)->withoutMiddleware(EnsureEmailIsVerified::class);

    $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use']));

    $this->post('/oauth/authorize', [
        'state' => 'test-state',
        'client_id' => $this->client->getKey(),
        'auth_token' => session('authToken'),
        'workspace_id' => $this->otherWorkspace->getKey(),
    ])->assertForbidden();

    expect(AuthCode::query()->where('user_id', $this->user->getKey())->exists())->toBeFalse();
});

it('marks a billing-paused workspace as unselectable on the consent screen', function (): void {
    withHostedBilling();

    $this->actingAs($this->user);

    $response = $this->get(authorizeUrl($this->client));

    $response->assertOk();
    $response->assertSee('Paused. Subscribe to connect', false);
});

it('refuses to approve a connector for a billing-paused workspace', function (): void {
    withHostedBilling();

    $this->actingAs($this->user);

    $this->get(authorizeUrl($this->client));

    // The picker disables this option; a tampered submit must not mint a token that
    // would answer 402 on every subsequent MCP call.
    $response = $this->post('/oauth/authorize', [
        'state' => 'test-state',
        'client_id' => $this->client->getKey(),
        'auth_token' => session('authToken'),
        'workspace_id' => $this->otherWorkspace->getKey(),
    ]);

    $response->assertStatus(402);

    expect(AuthCode::query()->where('workspace_id', $this->otherWorkspace->getKey())->exists())->toBeFalse();
});

it('persists the chosen workspace_id onto the auth code', function (): void {
    $this->actingAs($this->user);

    $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use']));

    $this->post('/oauth/authorize', [
        'state' => 'test-state',
        'client_id' => $this->client->getKey(),
        'auth_token' => session('authToken'),
        'workspace_id' => $this->otherWorkspace->getKey(),
    ])->assertRedirect();

    $authCode = DB::table('oauth_auth_codes')
        ->where('user_id', $this->user->getKey())
        ->where('client_id', $this->client->getKey())
        ->latest('expires_at')
        ->first();

    expect($authCode)->not->toBeNull();
    expect($authCode->workspace_id)->toBe($this->otherWorkspace->getKey());
});

it('scopes MCP HTTP requests to the bound workspace and ignores X-Workspace-Id header', function (): void {
    // Mint a real access-token row with workspace_id set, simulating a fully completed
    // OAuth flow. We hit the HTTP MCP endpoint so SetApiWorkspaceContext actually fires.
    $accessTokenId = Str::random(80);

    DB::table('oauth_access_tokens')->insert([
        'id' => $accessTokenId,
        'user_id' => $this->user->getKey(),
        'client_id' => $this->client->getKey(),
        'workspace_id' => $this->otherWorkspace->getKey(),
        'name' => 'test',
        'scopes' => '["*"]',
        'revoked' => false,
        'created_at' => now(),
        'updated_at' => now(),
        'expires_at' => now()->addHour(),
    ]);

    // Use Passport::actingAs with an explicit workspace_id binding on the access token.
    Passport::actingAs($this->user, scopes: ['*']);
    $this->user->currentAccessToken()->workspace_id = $this->otherWorkspace->getKey();

    $response = $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => [
            'name' => 'who-ami-tool',
            'arguments' => (object) [],
        ],
    ], [
        // Deliberately point header at personal workspace; it should be IGNORED.
        'X-Workspace-Id' => $this->personalWorkspace->getKey(),
    ]);

    $response->assertOk();
    expect((string) $response->getContent())->toContain($this->otherWorkspace->getKey());
    expect((string) $response->getContent())->not->toContain($this->personalWorkspace->getKey());
});

it('rejects an MCP request when a Passport token has no workspace_id', function (): void {
    Passport::actingAs($this->user, scopes: ['*']);
    // Intentionally do NOT set workspace_id. This simulates a malformed token created
    // outside our consent flow. SetApiWorkspaceContext should return null → request fails.

    $response = $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => [
            'name' => 'who-ami-tool',
            'arguments' => (object) [],
        ],
    ]);

    // resolveWorkspace() returned null. The exact failure mode depends on how
    // SetApiWorkspaceContext handles a null workspace (read its handle() method).
    // The contract: not a 200 OK. Most likely 403 or 422.
    expect($response->getStatusCode())->not->toBe(200);
});

it('still honors a Sanctum personal access token with its own workspace_id', function (): void {
    $pat = $this->user->createToken('test-pat', ['*']);

    // Pin the PAT to the other workspace (the PersonalAccessToken model has $workspace_id).
    $pat->accessToken->forceFill(['workspace_id' => $this->otherWorkspace->getKey()])->save();

    $response = $this->withHeaders(['Authorization' => 'Bearer '.$pat->plainTextToken])
        ->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => [
                'name' => 'who-ami-tool',
                'arguments' => (object) [],
            ],
        ]);

    $response->assertOk();
    expect((string) $response->getContent())->toContain($this->otherWorkspace->getKey());
});

/**
 * The 'sanctum' guard used here is scoped to the users provider (config/auth.php),
 * so a token minted for any other tokenable (e.g. a blog token issued to a
 * Relaticle\SystemAdmin\Models\SystemAdministrator) must never authenticate on the
 * app's own MCP endpoint -- it is a live credential impersonating a caller type
 * SetApiWorkspaceContext (and every policy/observer downstream) does not expect.
 */
it('rejects a personal access token minted for a tokenable outside the users provider', function (): void {
    $admin = SystemAdministrator::factory()->create(['role' => SystemAdministratorRole::SuperAdministrator]);
    $token = Str::random(40);
    DB::table('personal_access_tokens')->insert([
        'tokenable_type' => $admin->getMorphClass(),
        'tokenable_id' => $admin->getKey(),
        'name' => 'blog-token',
        'token' => hash('sha256', $token),
        'abilities' => '["posts:read"]',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->withHeaders(['Authorization' => 'Bearer '.$token])
        ->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'who-ami-tool', 'arguments' => (object) []],
        ])
        ->assertUnauthorized();
});

/**
 * The 'sanctum' guard rejecting a non-User tokenable (above) should make this
 * unreachable in production, but SetApiWorkspaceContext must not depend on that being
 * true -- Sanctum::actingAs() bypasses the guard's own provider check the same way
 * a future guard misconfiguration could, proving the middleware's own defensive
 * check is what stands between a caller type mismatch and an uncaught TypeError.
 */
it('fails closed with 403 instead of a type error when the resolved caller is not a User', function (): void {
    $admin = SystemAdministrator::factory()->create(['role' => SystemAdministratorRole::SuperAdministrator]);

    $this->actingAs($admin, 'sanctum');

    $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'who-ami-tool', 'arguments' => (object) []],
    ])->assertForbidden();
});

/**
 * Consent to the client with a workspace selected, the way Claude opens the picker.
 *
 * @return array{code: string, verifier: string}
 */
function consentToWorkspace(User $user, Client $client, Workspace $workspace, string $scope = 'mcp:use'): array
{
    $verifier = Str::random(64);
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

    test()->actingAs($user);

    test()->get(authorizeUrl($client, [
        'scope' => $scope,
        'state' => 'st',
        'code_challenge' => $challenge,
    ]))->assertOk();

    $location = test()->post('/oauth/authorize', [
        'state' => 'st',
        'client_id' => $client->getKey(),
        'auth_token' => session('authToken'),
        'workspace_id' => $workspace->getKey(),
    ])->headers->get('Location');

    parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);

    return ['code' => (string) $query['code'], 'verifier' => $verifier];
}

/**
 * Redeem an authorization code at the token endpoint.
 *
 * @param  array{code: string, verifier: string}  $consent
 * @return array{access_token: string, refresh_token: string}
 */
function redeemAuthorizationCode(Client $client, array $consent): array
{
    $response = test()->postJson('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $client->getKey(),
        'redirect_uri' => 'https://example.com/callback',
        'code_verifier' => $consent['verifier'],
        'code' => $consent['code'],
    ])->assertOk();

    // Drop the consent session. A real MCP client arrives with a bearer token and
    // no cookie; leaving the session in place would let Sanctum's stateful guard
    // authenticate the call and the token would never be exercised.
    test()->flushSession();
    auth()->forgetGuards();

    return [
        'access_token' => (string) $response->json('access_token'),
        'refresh_token' => (string) $response->json('refresh_token'),
    ];
}

/**
 * Walk the real OAuth 2.1 + PKCE dance the way Claude does: consent with a workspace
 * selected, then redeem the code at the token endpoint.
 *
 * @return array{access_token: string, refresh_token: string}
 */
function completeOauthFlow(User $user, Client $client, Workspace $workspace, string $scope = 'mcp:use'): array
{
    return redeemAuthorizationCode($client, consentToWorkspace($user, $client, $workspace, $scope));
}

function whoAmI(string $accessToken): string
{
    auth()->forgetGuards();

    $response = test()->withHeaders(['Authorization' => 'Bearer '.$accessToken])
        ->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'who-ami-tool', 'arguments' => (object) []],
        ])
        ->assertOk();

    return (string) $response->getContent();
}

it('binds the consented workspace to the access token minted at the token endpoint', function (): void {
    completeOauthFlow($this->user, $this->client, $this->otherWorkspace);

    $token = DB::table('oauth_access_tokens')->where('user_id', $this->user->getKey())->sole();

    expect($token->workspace_id)->toBe($this->otherWorkspace->getKey());
});

it('keeps the consented workspace when the client refreshes its access token', function (): void {
    $tokens = completeOauthFlow($this->user, $this->client, $this->otherWorkspace);

    $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'client_id' => $this->client->getKey(),
        'refresh_token' => $tokens['refresh_token'],
        'scope' => '',
    ])->assertOk();

    $refreshed = DB::table('oauth_access_tokens')
        ->where('user_id', $this->user->getKey())
        ->where('revoked', false)
        ->sole();

    expect($refreshed->workspace_id)->toBe($this->otherWorkspace->getKey());
});

it('names the consented workspace in the token response', function (): void {
    $consent = consentToWorkspace($this->user, $this->client, $this->otherWorkspace);

    $this->postJson('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $this->client->getKey(),
        'redirect_uri' => 'https://example.com/callback',
        'code_verifier' => $consent['verifier'],
        'code' => $consent['code'],
    ])
        ->assertOk()
        ->assertJsonPath('workspace.id', $this->otherWorkspace->getKey())
        ->assertJsonPath('workspace.name', $this->otherWorkspace->name);
});

it('names the consented workspace when the client refreshes its access token', function (): void {
    $tokens = completeOauthFlow($this->user, $this->client, $this->otherWorkspace);

    $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'client_id' => $this->client->getKey(),
        'refresh_token' => $tokens['refresh_token'],
        'scope' => '',
    ])
        ->assertOk()
        ->assertJsonPath('workspace.id', $this->otherWorkspace->getKey())
        ->assertJsonPath('workspace.name', $this->otherWorkspace->name);
});

it('leaves the workspace out of a token response when the token has no workspace binding', function (): void {
    $consent = consentToWorkspace($this->user, $this->client, $this->otherWorkspace);

    DB::table('oauth_auth_codes')->update(['workspace_id' => null]);

    $this->postJson('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $this->client->getKey(),
        'redirect_uri' => 'https://example.com/callback',
        'code_verifier' => $consent['verifier'],
        'code' => $consent['code'],
    ])
        ->assertOk()
        ->assertJsonMissingPath('workspace');
});

it('keeps the consented workspace on refresh after the consent auth code is purged', function (): void {
    $tokens = completeOauthFlow($this->user, $this->client, $this->otherWorkspace);

    // `passport:purge` clears revoked auth codes, taking the original consent with
    // them; the binding then has to come from the token being replaced.
    DB::table('oauth_auth_codes')->delete();

    $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'client_id' => $this->client->getKey(),
        'refresh_token' => $tokens['refresh_token'],
        'scope' => 'mcp:use',
    ])->assertOk();

    $refreshed = DB::table('oauth_access_tokens')
        ->where('user_id', $this->user->getKey())
        ->where('revoked', false)
        ->sole();

    expect($refreshed->workspace_id)->toBe($this->otherWorkspace->getKey());
});

it('scopes MCP calls to the consented workspace rather than the user current workspace', function (): void {
    $tokens = completeOauthFlow($this->user, $this->client, $this->otherWorkspace);

    $response = $this->withHeaders(['Authorization' => 'Bearer '.$tokens['access_token']])
        ->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'who-ami-tool', 'arguments' => (object) []],
        ]);

    $response->assertOk();

    expect((string) $response->getContent())
        ->toContain($this->otherWorkspace->getKey())
        ->not->toContain($this->personalWorkspace->getKey());
});

it('refuses an MCP call when a Passport token carries no workspace binding', function (): void {
    $tokens = completeOauthFlow($this->user, $this->client, $this->otherWorkspace);

    DB::table('oauth_access_tokens')->where('user_id', $this->user->getKey())->update(['workspace_id' => null]);

    $this->withHeaders(['Authorization' => 'Bearer '.$tokens['access_token']])
        ->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'who-ami-tool', 'arguments' => (object) []],
        ])
        ->assertForbidden();
});

it('keeps a refreshed connector on its own workspace after the client is consented to another workspace', function (): void {
    $personalTokens = completeOauthFlow($this->user, $this->client, $this->personalWorkspace);

    DB::table('oauth_auth_codes')->update(['expires_at' => now()->subMinute()]);

    $this->travel(31)->days();

    completeOauthFlow($this->user, $this->client, $this->otherWorkspace);

    $refreshed = $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'client_id' => $this->client->getKey(),
        'refresh_token' => $personalTokens['refresh_token'],
        'scope' => 'mcp:use',
    ])->assertOk();

    expect(whoAmI((string) $refreshed->json('access_token')))
        ->toContain($this->personalWorkspace->getKey())
        ->not->toContain($this->otherWorkspace->getKey());
});

it('keeps a refreshed connector on its own workspace when the auth codes are purged', function (): void {
    $personalTokens = completeOauthFlow($this->user, $this->client, $this->personalWorkspace);

    DB::table('oauth_auth_codes')->update(['expires_at' => now()->subMinute()]);

    $this->travel(31)->days();

    completeOauthFlow($this->user, $this->client, $this->otherWorkspace);

    DB::table('oauth_auth_codes')->delete();

    $refreshed = $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'client_id' => $this->client->getKey(),
        'refresh_token' => $personalTokens['refresh_token'],
        'scope' => 'mcp:use',
    ])->assertOk();

    expect(whoAmI((string) $refreshed->json('access_token')))
        ->toContain($this->personalWorkspace->getKey())
        ->not->toContain($this->otherWorkspace->getKey());
});

it('binds each code exchange to the workspace its own consent picked', function (): void {
    $personalConsent = consentToWorkspace($this->user, $this->client, $this->personalWorkspace);

    $otherConsent = consentToWorkspace($this->user, $this->client, $this->otherWorkspace);

    DB::table('oauth_auth_codes')
        ->where('workspace_id', $this->otherWorkspace->getKey())
        ->update(['expires_at' => now()->addMinutes(20)]);

    $personalTokens = redeemAuthorizationCode($this->client, $personalConsent);
    $otherTokens = redeemAuthorizationCode($this->client, $otherConsent);

    expect(whoAmI($personalTokens['access_token']))->toContain($this->personalWorkspace->getKey())
        ->and(whoAmI($otherTokens['access_token']))->toContain($this->otherWorkspace->getKey());
});

it('binds a re-authorization to the workspace picked on its own consent screen', function (): void {
    completeOauthFlow($this->user, $this->client, $this->personalWorkspace);

    $tokens = completeOauthFlow($this->user, $this->client, $this->otherWorkspace);

    expect(whoAmI($tokens['access_token']))
        ->toContain($this->otherWorkspace->getKey())
        ->not->toContain($this->personalWorkspace->getKey());
});

it('mints no auth code when the approval carries the wrong auth token', function (): void {
    $this->actingAs($this->user);

    $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use']))->assertOk();

    $this->post('/oauth/authorize', [
        'state' => 'test-state',
        'client_id' => $this->client->getKey(),
        'auth_token' => 'not-the-session-token',
        'workspace_id' => $this->otherWorkspace->getKey(),
    ])->assertForbidden();

    expect(DB::table('oauth_auth_codes')->count())->toBe(0);
});

/**
 * @return list<string>
 */
function liveTokenScopes(): array
{
    return Passport::token()->newQuery()->where('revoked', false)->sole()->scopes;
}

/**
 * @return array{access_token: string, refresh_token: string}
 */
function refreshAccessToken(Client $client, string $refreshToken): array
{
    $response = test()->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'client_id' => $client->getKey(),
        'refresh_token' => $refreshToken,
    ])->assertOk();

    return [
        'access_token' => (string) $response->json('access_token'),
        'refresh_token' => (string) $response->json('refresh_token'),
    ];
}

it('never grants the retired enrichment scope', function (string $scope): void {
    completeOauthFlow($this->user, $this->client, $this->otherWorkspace, $scope);

    expect(liveTokenScopes())->not->toContain('enrichment:use');
})->with(['mcp:use', 'read update']);

it('adds the email scopes the role allows to the access token', function (): void {
    completeOauthFlow($this->user, $this->client, $this->personalWorkspace);

    expect(liveTokenScopes())->toEqualCanonicalizing(['mcp:use', 'email:read', 'email:draft', 'email:send']);
});

it('takes the role from the workspace the user picked, not their current one', function (): void {
    $this->otherWorkspace->users()->updateExistingPivot($this->user->getKey(), ['role' => 'viewer']);

    completeOauthFlow($this->user->refresh(), $this->client, $this->otherWorkspace);

    expect(liveTokenScopes())->toEqualCanonicalizing(['mcp:use', 'email:read', 'email:draft']);
});

it('adds no email scope the role lacks when the client asks for it', function (): void {
    $this->otherWorkspace->users()->updateExistingPivot($this->user->getKey(), ['role' => 'viewer']);

    completeOauthFlow($this->user->refresh(), $this->client, $this->otherWorkspace, 'mcp:use email:send');

    expect(liveTokenScopes())->toEqualCanonicalizing(['mcp:use', 'email:read', 'email:draft']);
});

it('keeps the email scopes when the client refreshes its access token', function (): void {
    $tokens = completeOauthFlow($this->user, $this->client, $this->personalWorkspace);

    refreshAccessToken($this->client, $tokens['refresh_token']);

    expect(liveTokenScopes())->toEqualCanonicalizing(['mcp:use', 'email:read', 'email:draft', 'email:send']);
});

it('issues only the mcp scope while the email feature is off', function (): void {
    Feature::define(EmailIntegration::class, false);

    completeOauthFlow($this->user, $this->client, $this->personalWorkspace, 'mcp:use email:read');

    expect(liveTokenScopes())->toBe(['mcp:use']);
});

it('gives a REST client no email scope', function (): void {
    completeOauthFlow($this->user, $this->client, $this->personalWorkspace, 'read create');

    expect(liveTokenScopes())->toEqualCanonicalizing(['read', 'create']);
});

it('gives a REST client no email scope when it asks for one', function (): void {
    completeOauthFlow($this->user, $this->client, $this->personalWorkspace, 'read email:send');

    expect(liveTokenScopes())->toBe(['read']);
});

it('drops a record scope the role lacks when an MCP client asks for it', function (): void {
    $this->otherWorkspace->users()->updateExistingPivot($this->user->getKey(), ['role' => 'viewer']);

    completeOauthFlow($this->user->refresh(), $this->client, $this->otherWorkspace, 'mcp:use delete');

    expect(liveTokenScopes())->toEqualCanonicalizing(['mcp:use', 'email:read', 'email:draft']);
});

it('drops a record scope the role lacks when a REST client asks for it', function (): void {
    $this->otherWorkspace->users()->updateExistingPivot($this->user->getKey(), ['role' => 'viewer']);

    completeOauthFlow($this->user->refresh(), $this->client, $this->otherWorkspace, 'read delete');

    expect(liveTokenScopes())->toBe(['read']);
});

it('grants a workspace owner every record scope a REST client asks for', function (): void {
    completeOauthFlow($this->user, $this->client, $this->personalWorkspace, 'read delete');

    expect(liveTokenScopes())->toEqualCanonicalizing(['read', 'delete']);
});

it('names the granted scope in the token response', function (): void {
    $consent = consentToWorkspace($this->user, $this->client, $this->personalWorkspace);

    $this->postJson('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $this->client->getKey(),
        'redirect_uri' => 'https://example.com/callback',
        'code_verifier' => $consent['verifier'],
        'code' => $consent['code'],
    ])
        ->assertOk()
        ->assertJsonPath('scope', 'mcp:use email:read email:draft email:send');
});

it('names the trimmed scope, not the requested one, in the token response', function (): void {
    $this->otherWorkspace->users()->updateExistingPivot($this->user->getKey(), ['role' => 'viewer']);

    $consent = consentToWorkspace($this->user->refresh(), $this->client, $this->otherWorkspace, 'read delete');

    $this->postJson('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $this->client->getKey(),
        'redirect_uri' => 'https://example.com/callback',
        'code_verifier' => $consent['verifier'],
        'code' => $consent['code'],
    ])
        ->assertOk()
        ->assertJsonPath('scope', 'read');
});

it('names the granted scope when the client refreshes its access token', function (): void {
    $tokens = completeOauthFlow($this->user, $this->client, $this->personalWorkspace);

    $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'client_id' => $this->client->getKey(),
        'refresh_token' => $tokens['refresh_token'],
    ])
        ->assertOk()
        ->assertJsonPath('scope', 'mcp:use email:read email:draft email:send');
});

it('redirects the client with access_denied and mints nothing when the role grants nothing it asked for', function (): void {
    $this->otherWorkspace->users()->updateExistingPivot($this->user->getKey(), ['role' => 'viewer']);

    $this->actingAs($this->user->refresh());

    $this->get(authorizeUrl($this->client, ['scope' => 'delete']))->assertOk();

    $location = (string) $this->post('/oauth/authorize', [
        'state' => 'test-state',
        'client_id' => $this->client->getKey(),
        'auth_token' => session('authToken'),
        'workspace_id' => $this->otherWorkspace->getKey(),
    ])->assertRedirect()->headers->get('Location');

    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    expect($location)->toStartWith('https://example.com/callback')
        ->and($query['error'])->toBe('access_denied')
        ->and($query['state'])->toBe('test-state')
        ->and(DB::table('oauth_auth_codes')->count())->toBe(0)
        ->and(DB::table('oauth_access_tokens')->count())->toBe(0);
});

it('swaps the list for one sentence and disables Authorize when the role grants nothing the client asked for', function (): void {
    $this->otherWorkspace->users()->updateExistingPivot($this->user->getKey(), ['role' => 'viewer']);
    $this->user->refresh()->switchWorkspace($this->otherWorkspace);

    $this->actingAs($this->user);

    $content = (string) $this->get(authorizeUrl($this->client, ['scope' => 'delete']))->assertOk()->getContent();

    expect($content)
        ->toContain('Your role in this workspace allows nothing Test MCP Client asked for.')
        ->toMatch('/id="permissionList"\s+hidden/')
        ->not->toMatch('/id="consentNone"\s+hidden/')
        ->toMatch('/<button type="submit"\s+disabled\s+class=/');
});

it('shows the sentence and refuses the approval when the request names nothing an owner could grant', function (string $scope): void {
    $this->actingAs($this->user);

    $content = (string) $this->get(authorizeUrl($this->client, ['scope' => $scope]))->assertOk()->getContent();

    expect($content)
        ->toContain('Your role in this workspace allows nothing Test MCP Client asked for.')
        ->toMatch('/id="permissionList"\s+hidden/')
        ->not->toMatch('/id="consentNone"\s+hidden/')
        ->not->toMatch('/data-abilities-any="/')
        ->toMatch('/<button type="submit"\s+disabled\s+class=/');

    $location = (string) $this->post('/oauth/authorize', [
        'state' => 'test-state',
        'client_id' => $this->client->getKey(),
        'auth_token' => session('authToken'),
        'workspace_id' => $this->personalWorkspace->getKey(),
    ])->assertRedirect()->headers->get('Location');

    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    expect($query['error'])->toBe('access_denied')
        ->and(DB::table('oauth_auth_codes')->count())->toBe(0);
})->with([
    'an email scope without mcp:use' => 'email:read',
    'no scope at all' => '',
]);

it('keeps the list and an enabled Authorize when the role grants what the client asked for', function (): void {
    $this->actingAs($this->user);

    $content = (string) $this->get(authorizeUrl($this->client, ['scope' => 'delete']))->assertOk()->getContent();

    expect($content)
        ->not->toMatch('/id="permissionList"\s+hidden/')
        ->toMatch('/id="consentNone"\s+hidden/')
        ->not->toMatch('/<button type="submit"\s+disabled/')
        ->and(shownConsentLines($content))->toBe(['delete']);
});

function reportedAbilities(string $accessToken): array
{
    return json_decode(whoAmI($accessToken), true)['result']['structuredContent']['token_abilities'];
}

it('reports the record abilities and the email abilities of the role to the connector', function (): void {
    $tokens = completeOauthFlow($this->user, $this->client, $this->personalWorkspace);

    expect(reportedAbilities($tokens['access_token']))->toBe(['read', 'create', 'update', 'delete', 'email:read', 'email:draft', 'email:send']);
});

it('reports a viewer\'s connector the read and email abilities its role grants', function (): void {
    $this->otherWorkspace->users()->updateExistingPivot($this->user->getKey(), ['role' => 'viewer']);

    $tokens = completeOauthFlow($this->user->refresh(), $this->client, $this->otherWorkspace);

    expect(reportedAbilities($tokens['access_token']))->toBe(['read', 'email:read', 'email:draft']);
});

it('stops reporting write and send abilities to a connector once its user is demoted to viewer', function (): void {
    $tokens = completeOauthFlow($this->user, $this->client, $this->otherWorkspace);

    $this->otherWorkspace->users()->updateExistingPivot($this->user->getKey(), ['role' => 'viewer']);

    expect(reportedAbilities($tokens['access_token']))->toBe(['read', 'email:read', 'email:draft']);
});

it('reports only the record abilities to a connector while the email feature is off', function (): void {
    Feature::define(EmailIntegration::class, false);

    $tokens = completeOauthFlow($this->user, $this->client, $this->personalWorkspace);

    expect(reportedAbilities($tokens['access_token']))->toBe(['read', 'create', 'update', 'delete']);
});

it('shows consent again on a re-authorization, so the token always holds what the screen listed', function (): void {
    completeOauthFlow($this->user, $this->client, $this->personalWorkspace);

    $this->actingAs($this->user);

    $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use']))
        ->assertOk()
        ->assertSee('name="workspace_id"', false);
});

it('asks the user to sign in again when a client sends prompt=login', function (): void {
    $this->actingAs($this->user);

    $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use', 'prompt' => 'login']))
        ->assertRedirect(route('login'));

    $this->assertGuest();

    $this->actingAs($this->user);

    $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use', 'prompt' => 'login']))
        ->assertOk()
        ->assertSee('name="workspace_id"', false);
});

it('shows consent on a re-authorization that sends prompt=none', function (): void {
    completeOauthFlow($this->user, $this->client, $this->personalWorkspace);

    $this->actingAs($this->user);

    $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use', 'prompt' => 'none']))
        ->assertOk()
        ->assertSee('name="workspace_id"', false);
});

it('shows consent when a client names an email scope while the email feature is off', function (): void {
    Feature::define(EmailIntegration::class, false);

    completeOauthFlow($this->user, $this->client, $this->personalWorkspace);

    $this->actingAs($this->user);

    $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use email:send']))
        ->assertOk()
        ->assertSee('name="workspace_id"', false);
});

it('shows consent again on a re-authorization while the email feature is off', function (): void {
    Feature::define(EmailIntegration::class, false);

    completeOauthFlow($this->user, $this->client, $this->personalWorkspace);

    $this->actingAs($this->user);

    $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use']))
        ->assertOk()
        ->assertSee('name="workspace_id"', false);
});

it('shows consent again for a REST client that already holds its scopes', function (): void {
    completeOauthFlow($this->user, $this->client, $this->personalWorkspace, 'read');

    $this->actingAs($this->user);

    $this->get(authorizeUrl($this->client, ['scope' => 'read']))
        ->assertOk()
        ->assertSee('name="workspace_id"', false);
});

it('trims the record scope a demoted member lost when the REST client re-authorizes', function (): void {
    completeOauthFlow($this->user, $this->client, $this->otherWorkspace, 'read delete');

    $firstTokenId = Passport::token()->newQuery()->sole()->getKey();

    $this->otherWorkspace->users()->updateExistingPivot($this->user->getKey(), ['role' => 'viewer']);

    completeOauthFlow($this->user->refresh(), $this->client, $this->otherWorkspace, 'read delete');

    $newestToken = Passport::token()->newQuery()->whereKeyNot($firstTokenId)->sole();

    expect($newestToken->scopes)->toBe(['read']);
});

it('refuses an oauth token that lacks the mcp scope, whatever else it holds', function (): void {
    Passport::actingAs($this->user, ['email:read']);

    RelaticleServer::actingAs($this->user)
        ->tool(WhoAmiTool::class)
        ->assertHasErrors(['Invalid ability provided.']);
});

it('reads the requested scope from the query string, as the authorization server does', function (): void {
    completeOauthFlow($this->user, $this->client, $this->personalWorkspace);

    $this->actingAs($this->user);

    $this->json('GET', authorizeUrl($this->client, ['scope' => 'mcp:use']), ['scope' => 'read'])
        ->assertOk()
        ->assertSee('name="workspace_id"', false);
});

it('leaves a malformed scope parameter to the authorization server', function (): void {
    $this->actingAs($this->user);

    $response = $this->get(authorizeUrl($this->client, ['scope' => null]).'&scope[]=email:read');

    expect($response->getStatusCode())->toBeLessThan(500);
});

function listedTools(string $accessToken): array
{
    auth()->forgetGuards();

    return test()->withHeaders(['Authorization' => 'Bearer '.$accessToken])
        ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
        ->assertOk()
        ->json('result.tools.*.name');
}

it('gives the email tools to a connector whose role allows email', function (): void {
    $tokens = completeOauthFlow($this->user, $this->client, $this->personalWorkspace);

    expect(listedTools($tokens['access_token']))->toContain('list-emails-tool', 'get-email-tool', 'send-email-tool');
});

it('keeps the send tool away from a connector whose role cannot send', function (): void {
    $this->otherWorkspace->users()->updateExistingPivot($this->user->getKey(), ['role' => 'viewer']);

    $tokens = completeOauthFlow($this->user->refresh(), $this->client, $this->otherWorkspace);

    expect(listedTools($tokens['access_token']))->toContain('list-emails-tool')
        ->not->toContain('send-email-tool');
});

it('keeps the email tools away from a connector while the email feature is off', function (): void {
    Feature::define(EmailIntegration::class, false);

    $tokens = completeOauthFlow($this->user, $this->client, $this->personalWorkspace);

    expect(listedTools($tokens['access_token']))->not->toContain('list-emails-tool')
        ->not->toContain('get-email-tool');
});

it('answers every bad refresh token with the same body and no hint', function (): void {
    $tokens = completeOauthFlow($this->user, $this->client, $this->personalWorkspace);
    $otherClient = Client::query()->forceCreate([
        'id' => (string) Str::uuid(),
        'name' => 'Other MCP Client',
        'redirect_uris' => ['https://example.com/callback'],
        'grant_types' => ['authorization_code', 'refresh_token'],
        'revoked' => false,
        'owner_type' => $this->user->getMorphClass(),
        'owner_id' => $this->user->getKey(),
    ]);
    $stored = DB::table('oauth_refresh_tokens')->sole();
    $expiredToken = Crypto::encryptWithPassword((string) json_encode([
        'client_id' => $this->client->getKey(),
        'refresh_token_id' => $stored->id,
        'access_token_id' => $stored->access_token_id,
        'scopes' => ['mcp:use'],
        'user_id' => $this->user->getKey(),
        'expire_time' => time() - 60,
    ]), Passport::tokenEncryptionKey(resolve(Encrypter::class)));
    $refresh = fn (Client $client, string $token) => $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'client_id' => $client->getKey(),
        'refresh_token' => $token,
    ]);

    $tampered = $refresh($this->client, strrev($tokens['refresh_token']));
    $foreign = $refresh($otherClient, $tokens['refresh_token']);
    $expired = $refresh($this->client, $expiredToken);
    DB::table('oauth_refresh_tokens')->update(['revoked' => true]);
    $revoked = $refresh($this->client, $tokens['refresh_token']);

    foreach ([$tampered, $foreign, $expired, $revoked] as $response) {
        $response->assertStatus(400)->assertExactJson([
            'error' => 'invalid_grant',
            'error_description' => 'The refresh token is invalid.',
        ]);
    }
});

it('keeps the error and description but drops the hint on a malformed token request', function (): void {
    $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'client_id' => $this->client->getKey(),
    ])
        ->assertStatus(400)
        ->assertExactJson([
            'error' => 'invalid_request',
            'error_description' => 'The request is missing a required parameter, includes an invalid parameter value, includes a parameter more than once, or is otherwise malformed.',
        ]);
});

it('drops the hint from an authorization request rejected before any redirect', function (): void {
    $this->actingAs($this->user);

    $this->getJson('/oauth/authorize?'.http_build_query([
        'client_id' => $this->client->getKey(),
        'resource' => url('/mcp'),
    ]))
        ->assertStatus(400)
        ->assertExactJson([
            'error' => 'invalid_request',
            'error_description' => 'The request is missing a required parameter, includes an invalid parameter value, includes a parameter more than once, or is otherwise malformed.',
        ]);
});
