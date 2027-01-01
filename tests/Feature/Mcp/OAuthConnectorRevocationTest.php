<?php

declare(strict_types=1);

use App\Actions\Mcp\RevokeOAuthConnector;
use App\Models\User;
use App\Web\Account\Controllers\ConnectedAppController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

mutates(RevokeOAuthConnector::class, ConnectedAppController::class);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->personalWorkspace();
    $this->actingAs($this->user);
    $this->page = route('app.settings.access-tokens', $this->workspace);
    $this->revoke = fn (string $app): string => route('app.frame.account.apps.destroy', ['workspace' => $this->workspace, 'app' => $app]);
    $this->apps = fn (): array => $this->get($this->page)->assertOk()->inertiaProps('apps');
});

it('revokes both the access token and its refresh token, and drops the connector from the list', function (): void {
    $connector = connectorFor($this->user, $this->workspace);

    $this->delete(($this->revoke)((string) $connector->getKey()))->assertInertiaFlash('toast.status', 'success');

    expect(DB::table('oauth_access_tokens')->where('client_id', $connector->getKey())->value('revoked'))->toBeTrue()
        ->and(DB::table('oauth_refresh_tokens')->value('revoked'))->toBeTrue()
        ->and(($this->apps)())->toBe([]);
});

it('leaves other users tokens for the same client untouched', function (): void {
    $connector = connectorFor($this->user, $this->workspace);

    $otherUser = User::factory()->withPersonalWorkspace()->create();
    $otherTokenId = Str::random(80);

    DB::table('oauth_access_tokens')->insert([
        'id' => $otherTokenId,
        'user_id' => $otherUser->getKey(),
        'client_id' => $connector->getKey(),
        'workspace_id' => $otherUser->personalWorkspace()->getKey(),
        'name' => 'Claude',
        'scopes' => '["mcp:use"]',
        'revoked' => false,
        'created_at' => now(),
        'updated_at' => now(),
        'expires_at' => now()->addDays(30),
    ]);

    $this->delete(($this->revoke)((string) $connector->getKey()))->assertInertiaFlash('toast.status', 'success');

    expect(DB::table('oauth_access_tokens')->where('id', $otherTokenId)->value('revoked'))->toBeFalse();
});

it('keeps listing a dormant connector whose refresh token still works, and revokes it', function (): void {
    $connector = connectorFor($this->user, $this->workspace);
    DB::table('oauth_access_tokens')->where('client_id', $connector->getKey())->update(['expires_at' => now()->subDay()]);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->has('apps', 1)
        ->where('apps.0.name', 'Claude')
        ->where('apps.0.tokens', 1));

    $this->delete(($this->revoke)((string) $connector->getKey()))->assertInertiaFlash('toast.status', 'success');

    expect(DB::table('oauth_refresh_tokens')->value('revoked'))->toBeTrue();
});

it('drops a connector once its refresh token has expired too', function (): void {
    $connector = connectorFor($this->user, $this->workspace);
    DB::table('oauth_access_tokens')->where('client_id', $connector->getKey())->update(['expires_at' => now()->subDay()]);
    DB::table('oauth_refresh_tokens')->update(['expires_at' => now()->subDay()]);

    expect(($this->apps)())->toBe([]);
});
