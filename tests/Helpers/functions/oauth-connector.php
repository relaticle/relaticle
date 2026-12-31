<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Client;

function connectorFor(User $user, Workspace $workspace, string $name = 'Claude'): Client
{
    $client = Client::query()->forceCreate([
        'id' => (string) Str::uuid(),
        'name' => $name,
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
        'workspace_id' => $workspace->getKey(),
        'name' => $name,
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

    return $client;
}
