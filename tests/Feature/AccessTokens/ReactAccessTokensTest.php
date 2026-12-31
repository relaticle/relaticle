<?php

declare(strict_types=1);

use App\Domain\Account\Actions\CreateAccessToken;
use App\Domain\Account\Actions\DeleteAccessToken;
use App\Domain\Account\Actions\UpdateAccessTokenPermissions;
use App\Domain\Account\Queries\ConnectedAppsQuery;
use App\Domain\Account\Support\TokenPermission;
use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Account\Controllers\AccessTokenController;
use App\Web\Account\Controllers\ConnectedAppController;
use App\Web\Account\Requests\AccessTokenRequest;
use App\Web\Account\ViewModels\AccessTokensViewModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;

mutates(
    AccessTokenController::class,
    AccessTokenRequest::class,
    AccessTokensViewModel::class,
    ConnectedAppController::class,
    ConnectedAppsQuery::class,
    CreateAccessToken::class,
    DeleteAccessToken::class,
    TokenPermission::class,
    UpdateAccessTokenPermissions::class,
);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 02:00:00');
    Feature::for(null)->activate(EmailIntegration::class);

    $this->user = User::factory()->withWorkspace()->create(['timezone' => 'America/New_York']);
    $this->workspace = $this->user->currentWorkspace;
    $this->other = User::factory()->withWorkspace()->create();
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->actingAs($this->user);
    $this->page = "/app/{$this->workspace->slug}/settings/access-tokens";
    $this->account = "/app/{$this->workspace->slug}/frame/account";

    $this->create = fn (array $values = []): TestResponse => $this->postJson("{$this->account}/tokens", ['name' => 'Zapier', 'workspace_id' => $this->workspace->getKey(), 'expiration' => '30', 'permissions' => ['read'], ...$values]);
    $this->token = fn (User $user, string $name, array $permissions, ?Workspace $workspace = null): PersonalAccessToken => $user->createToken($name, $permissions, null, ($workspace ?? $user->currentWorkspace)->getKey())->accessToken;
});

it('creates a token that works, shows it once and never stores it readable', function (): void {
    $plain = ($this->create)(['permissions' => ['read', 'update']])->assertOk()->json('token');
    $token = $this->user->tokens()->sole();

    expect($token->only(['name', 'workspace_id', 'abilities']))->toBe(['name' => 'Zapier', 'workspace_id' => $this->workspace->getKey(), 'abilities' => ['read', 'update']])
        ->and($token->expires_at->toDateString())->toBe('2026-12-13')
        ->and($token->token)->toBe(hash('sha256', $plain))
        ->and(json_encode(session()->all()))->not->toContain($plain);

    $this->get($this->page)->assertDontSee($plain, false);
    auth()->forgetGuards();
    $this->withToken($plain)->getJson('/api/v1/companies')->assertOk();
});

it('refuses a token the member cannot have', function (array $values, string $field): void {
    ($this->token)($this->user, 'Taken', ['read']);

    ($this->create)($values)->assertJsonValidationErrorFor($field);

    expect($this->user->tokens()->count())->toBe(1);
})->with([
    'no name' => [['name' => ''], 'name'],
    'a name in use' => [['name' => 'Taken'], 'name'],
    'no permission' => [['permissions' => []], 'permissions'],
    'a permission that is not there' => [['permissions' => ['read', 'enrichment:use']], 'permissions.1'],
    'all permissions with a star' => [['permissions' => ['*']], 'permissions.0'],
    'a time that is not offered' => [['expiration' => '9999'], 'expiration'],
]);

it('gives no token for a workspace of somebody else', function (): void {
    $answer = ($this->create)(['workspace_id' => $this->other->currentWorkspace->getKey()])->assertUnprocessable();

    expect($this->user->tokens()->count())->toBe(0)
        ->and(array_intersect(['workspace_id', 'permissions.0'], array_keys($answer->json('errors'))))->not->toBeEmpty();
});

it('offers and gives a viewer only what a viewer may do', function (): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $token = ($this->token)($viewer, 'Old', ['read']);
    $this->actingAs($viewer);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('workspaces.0.permissions', fn (Collection $permissions): bool => $permissions->pluck('value')->intersect(['create', 'update', 'delete'])->isEmpty() && $permissions->pluck('value')->contains('read')));
    ($this->create)(['permissions' => ['read', 'delete']])->assertJsonValidationErrorFor('permissions.1');
    $this->put("{$this->account}/tokens/{$token->id}", ['permissions' => ['read', 'delete']])->assertRedirect();

    expect($token->fresh()->abilities)->toBe(['read'])
        ->and($viewer->tokens()->count())->toBe(1);
});

it('lists only the tokens of the member, in the order they were made', function (): void {
    ($this->token)($this->other, 'Foreign', ['read']);
    $first = ($this->token)($this->user, 'B first', ['read', 'delete']);
    ($this->token)($this->user, 'A second', ['*']);
    $first->forceFill(['expires_at' => '2027-01-01 03:00:00', 'last_used_at' => now()->subHours(3)])->save();

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Account/AccessTokens')
        ->where('fresh', ['name' => '', 'workspace_id' => $this->workspace->getKey(), 'expiration' => '180', 'permissions' => ['read']])
        ->has('tokens', 2)
        ->where('tokens.0.name', 'B first')
        ->where('tokens.0.permissions', ['Read', 'Delete'])
        ->where('tokens.0.workspace', $this->workspace->name)
        ->where('tokens.0.expires', 'Dec 31, 2026')
        ->where('tokens.0.lastUsed.text', '3 hours ago')
        ->where('tokens.1.name', 'A second')
        ->where('tokens.1.permissions', ['All'])
        ->where('tokens.1.expires', null)
        ->where('tokens.1.lastUsed', null));
});

it('changes and deletes only a token of the member', function (): void {
    $mine = ($this->token)($this->user, 'Mine', ['read']);
    $foreign = ($this->token)($this->other, 'Foreign', ['read']);

    $this->put("{$this->account}/tokens/{$mine->id}", ['permissions' => []])->assertSessionHasErrors('permissions');
    $this->put("{$this->account}/tokens/{$mine->id}", ['permissions' => ['read', 'update']])->assertInertiaFlash('toast.title', 'Access token permissions updated.');
    $this->put("{$this->account}/tokens/{$foreign->id}", ['permissions' => ['read', 'update']])->assertNotFound();
    expect([$mine->fresh()->abilities, $foreign->fresh()->abilities])->toBe([['read', 'update'], ['read']]);

    $this->delete("{$this->account}/tokens/{$foreign->id}")->assertNotFound();
    $this->delete("{$this->account}/tokens/{$mine->id}")->assertInertiaFlash('toast.status', 'success');
    $this->assertModelExists($foreign);
    $this->assertModelMissing($mine);
});

it('lists and revokes only the apps the member let in', function (): void {
    $claude = connectorFor($this->user, $this->workspace);
    $foreign = connectorFor($this->other, $this->other->currentWorkspace, 'ChatGPT');

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->has('apps', 1)
        ->where('apps.0.name', 'Claude')
        ->where('apps.0.workspace', $this->workspace->name)
        ->where('apps.0.tokens', 1));

    $this->delete("{$this->account}/apps/{$foreign->id}");
    expect(DB::table('oauth_access_tokens')->where('client_id', $foreign->id)->value('revoked'))->toBeFalse();

    $this->delete("{$this->account}/apps/{$claude->id}")->assertInertiaFlash('toast.status', 'success');
    expect(DB::table('oauth_access_tokens')->where('client_id', $claude->id)->value('revoked'))->toBeTrue();
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->has('apps', 0));
});
