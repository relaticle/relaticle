<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;

it('exposes the OAuth protected-resource discovery document', function (): void {
    $this->getJson('/.well-known/oauth-protected-resource')
        ->assertOk()
        ->assertJsonStructure(['resource', 'authorization_servers']);
});

it('exposes the OAuth authorization-server discovery document', function (): void {
    $this->getJson('/.well-known/oauth-authorization-server')
        ->assertOk()
        ->assertJsonStructure([
            'issuer',
            'authorization_endpoint',
            'token_endpoint',
            'registration_endpoint',
            'response_types_supported',
            'grant_types_supported',
            'code_challenge_methods_supported',
        ])
        ->assertJsonFragment(['code_challenge_methods_supported' => ['S256']]);
});

it('accepts dynamic client registration', function (): void {
    $response = $this->postJson('/oauth/register', [
        'client_name' => 'Test Directory Client',
        'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
        'grant_types' => ['authorization_code', 'refresh_token'],
        'response_types' => ['code'],
        'token_endpoint_auth_method' => 'none',
    ]);

    // RFC 7591 section 3.2.1: a successful registration responds 201 Created.
    $response->assertCreated()
        ->assertJsonStructure(['client_id', 'redirect_uris', 'grant_types']);
});

it('registers a client that redirects to a known connector host', function (string $redirectUri): void {
    $this->postJson('/oauth/register', [
        'client_name' => 'Connector',
        'redirect_uris' => [$redirectUri],
    ])->assertCreated();
})->with([
    'claude' => 'https://claude.ai/api/mcp/auth_callback',
    'chatgpt' => 'https://chatgpt.com/connector_platform_oauth_redirect',
    'mistral' => 'https://console.mistral.ai/oauth/callback',
    'perplexity' => 'https://www.perplexity.ai/rest/connections/oauth_callback',
    'perplexity enterprise' => 'https://enterprise.perplexity.ai/rest/connections/oauth_callback',
    'maxforms' => 'https://app.maxforms.com/integrations/connections/oauth/callback',
    'grok' => 'https://grok.com/connectors-oauth-exchange-code/',
    'grok bot cloud' => 'https://www.cursor.com/bot/mcp/oauth/callback',
    'grok bot cloud without www' => 'https://cursor.com/bot/mcp/oauth/callback',
    'grok bot app' => 'grokbot://mcp/oauth/callback',
    'grok build web' => 'https://www.cursor.com/agents/mcp/oauth/callback',
    'grok build web without www' => 'https://cursor.com/agents/mcp/oauth/callback',
    'grok build desktop' => 'http://localhost:8787/callback',
    'grok build desktop on ipv4' => 'http://127.0.0.1:8787/callback',
    'muse' => 'https://muse.ai/api/hatch/oauth/callback',
    'muse via meta' => 'https://agent.meta.ai/api/hatch/oauth/callback',
    'muse review' => 'https://platform.muse.ai/oauth/credential-test/callback',
    'composio' => 'https://backend.composio.dev/api/v1/auth-apps/add',
    'composio staging' => 'https://staging-backend.composio.dev/api/v1/auth-apps/add',
    'manus' => 'https://manus.im/api/webhook/mcp/callback',
    'rakazo' => 'https://app.rakazo.com/mcp/oauth/callback',
    'docker' => 'https://mcp.docker.com/oauth/callback',
    'devin' => 'https://api.devin.ai/mcp/oauth/callback',
    'viktor' => 'https://api.viktor.com/api/mcp/callback',
    'openbot' => 'http://127.0.0.1:28417/mcp-auth',
    'localhost on any port' => 'http://localhost:33418/callback',
    'ipv4 loopback' => 'http://127.0.0.1:52100/callback',
    'cursor' => 'cursor://anysphere.cursor-mcp/oauth/callback',
    'vscode' => 'vscode://vscode.mcp/oauth/callback',
]);

it('refuses a client that redirects anywhere else', function (string $redirectUri): void {
    $this->postJson('/oauth/register', [
        'client_name' => 'Connector',
        'redirect_uris' => [$redirectUri],
    ])
        ->assertStatus(400)
        ->assertJsonPath('error', 'invalid_redirect_uri');
})->with([
    'unknown host' => 'https://attacker.example/callback',
    'lookalike subdomain' => 'https://claude.ai.attacker.example/callback',
    'unlisted subdomain of a known host' => 'https://labs.perplexity.ai/rest/connections/oauth_callback',
    'known host over plain http' => 'http://claude.ai/api/mcp/auth_callback',
    'loopback over https' => 'https://localhost:33418/callback',
    'unlisted custom scheme' => 'evil://callback.example/oauth',
]);

it('throttles dynamic client registration after the rate limit', function (): void {
    Cache::flush();

    $payload = [
        'client_name' => 'Throttle Probe',
        'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
        'grant_types' => ['authorization_code', 'refresh_token'],
        'response_types' => ['code'],
        'token_endpoint_auth_method' => 'none',
    ];

    // 20 successful registrations per minute per IP.
    for ($i = 0; $i < 20; $i++) {
        $this->postJson('/oauth/register', $payload)->assertCreated();
    }

    $this->postJson('/oauth/register', $payload)->assertStatus(429);
});

it('answers 404 when a client starts the device authorization grant', function (): void {
    $this->postJson('/oauth/device/code', ['client_id' => 'any-client'])->assertNotFound();
});

it('answers 404 when a user opens the device code page', function (): void {
    $this->get('/oauth/device')->assertNotFound();
});
