<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Support\Auth\LoginDestination;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider;
use Illuminate\Foundation\Testing\CachedState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

mutates(LoginDestination::class);

function destinationAfterSignIn(User $user, ?string $intended): string
{
    $visitor = test()->withSession(array_filter(['url.intended' => $intended]));
    $visitor->postJson(route('app.login.method'), ['email' => $user->email])->assertOk();

    return $visitor->postJson(route('app.login.store'), ['email' => $user->email, 'password' => 'password'])->assertOk()->json('url');
}

it('falls back to the dashboard for an intended url that only matches a non-GET route', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $target = destinationAfterSignIn($user, '/logout');

    expect($target)->toBe(route('app.home', $user->currentWorkspace));
});

it('honors a pre-login deep link into a workspace the user belongs to', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;

    $target = destinationAfterSignIn($user, "/app/{$workspace->slug}/companies");

    expect($target)->toEndWith("/app/{$workspace->slug}/companies");
});

it('falls back to the dashboard for a cross-tenant intended url', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $otherWorkspace = Workspace::factory()->create();

    $target = destinationAfterSignIn($user, "/app/{$otherWorkspace->slug}/chats/01HZ");

    expect($user->belongsToWorkspace($otherWorkspace))->toBeFalse()
        ->and($target)->toBe(route('app.home', $user->currentWorkspace));
});

it('falls back to the dashboard when there is no intended url', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $target = destinationAfterSignIn($user, null);

    expect($target)->toBe(route('app.home', $user->currentWorkspace));
});

it('falls back to the dashboard when the intended url has no resolvable workspace slug', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $target = destinationAfterSignIn($user, '/app');

    expect($target)->toBe(route('app.home', $user->currentWorkspace));
});

it('honors a pre-login deep link to a non-tenant destination such as the oauth consent screen', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $intended = '/oauth/authorize?client_id=019fec43&response_type=code&scope=mcp%3Ause';

    $target = destinationAfterSignIn($user, $intended);

    expect($target)->toEndWith($intended);
});

it('falls back to the dashboard for an intended url on another host', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $target = destinationAfterSignIn($user, 'https://evil.example.com/oauth/authorize');

    expect($target)->toBe(route('app.home', $user->currentWorkspace));
});

it('falls back to the dashboard for a protocol-relative intended url', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $target = destinationAfterSignIn($user, '//evil.example.com/oauth/authorize');

    expect($target)->toBe(route('app.home', $user->currentWorkspace));
});

it('falls back to the dashboard for an app url whose slug is not a workspace', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $target = destinationAfterSignIn($user, '/app/not-a-workspace/companies');

    expect($target)->toBe(route('app.home', $user->currentWorkspace));
});

it('falls back to the dashboard for a workspace the user was removed from', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $revokedWorkspace = Workspace::factory()->create();
    $revokedWorkspace->users()->attach($user, ['role' => 'member']);
    $revokedWorkspace->removeUser($user);

    $target = destinationAfterSignIn($user, "/app/{$revokedWorkspace->slug}/companies");

    expect($user->fresh()->belongsToWorkspace($revokedWorkspace))->toBeFalse()
        ->and($target)->toBe(route('app.home', $user->currentWorkspace));
});

it('falls back to the app root for an external destination when the user has no workspace', function (): void {
    $user = User::factory()->create();

    $target = destinationAfterSignIn($user, 'https://untrusted.example/collect');

    expect($target)->toBe(route('app.entrance'));
});

it('honors an absolute destination on the exact configured application host', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $appUrl = (string) config('app.url');
    $scheme = parse_url($appUrl, PHP_URL_SCHEME);
    $host = parse_url($appUrl, PHP_URL_HOST);
    $intended = "{$scheme}://{$host}/oauth/authorize?client_id=019fec43";

    $target = destinationAfterSignIn($user, $intended);

    expect($target)->toBe($intended);
});

it('falls back to the dashboard for an arbitrary subdomain of the configured host', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $target = destinationAfterSignIn($user, 'https://evil.'.parse_url((string) config('app.url'), PHP_URL_HOST).'/oauth/authorize');

    expect($target)->toBe(route('app.home', $user->currentWorkspace));
});

it('honors a preserved invitation destination reached before signing in', function (): void {
    $user = User::factory()->create();
    $invitation = WorkspaceInvitation::factory()->create(['email' => $user->email]);
    $rawToken = $invitation->issueToken();
    $invitation->save();

    $target = destinationAfterSignIn($user, route('workspace-invitations.token.accept', ['token' => $rawToken]));

    expect($target)->toBe(route('workspace-invitations.token.accept', ['token' => $rawToken]));
});

it('honors a preserved email-change verification destination reached before signing in', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $intended = URL::temporarySignedRoute('app.email-change.verify', now()->addHour(), ['id' => $user->getKey(), 'email' => encrypt('new-address@example.com')]);

    $target = destinationAfterSignIn($user, $intended);

    expect($target)->toBe($intended);
});

it('honors a preserved email-change block destination reached before signing in', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $intended = URL::temporarySignedRoute('app.email-change.block', now()->addHour(), ['id' => $user->getKey(), 'email' => encrypt('new-address@example.com'), 'verificationSignature' => 'signature']);

    $target = destinationAfterSignIn($user, $intended);

    expect($target)->toBe($intended);
});

describe('login destinations - domain-routed panel', function (): void {
    beforeEach(function (): void {
        $connection = config('database.default');
        $database = config("database.connections.{$connection}.database");

        putenv('APP_PANEL_DOMAIN=app.example.com');
        CachedState::$cachedRoutes = null;
        CachedState::$cachedConfig = null;
        RouteServiceProvider::loadCachedRoutesUsing(null);
        LoadConfiguration::alwaysUse(null);
        $this->refreshApplication();

        // The rebuilt container reads the database name from the environment
        // again, losing the per-worker name, and it resolves the connection
        // during boot, so the restored name only takes effect after a purge.
        config(["database.connections.{$connection}.database" => $database]);
        DB::purge($connection);

        // LazilyRefreshDatabase armed its rollback on the container that was
        // just replaced. Without this the block's writes commit for real.
        $this->beginDatabaseTransaction();
    });

    afterEach(function (): void {
        putenv('APP_PANEL_DOMAIN');
        CachedState::$cachedRoutes = null;
        CachedState::$cachedConfig = null;
    });

    it('honors a relative destination into a workspace the user belongs to', function (): void {
        $user = User::factory()->withWorkspace()->create();
        $workspace = $user->currentWorkspace;

        $target = destinationAfterSignIn($user, "/{$workspace->slug}/companies");

        expect($target)->toEndWith("/{$workspace->slug}/companies");
    });

    it('falls back to the dashboard for a foreign workspace on the app domain', function (): void {
        $user = User::factory()->withWorkspace()->create();
        $otherWorkspace = Workspace::factory()->create();

        $target = destinationAfterSignIn($user, url()->getAppUrl($otherWorkspace->slug.'/companies'));

        expect($target)->toBe(route('app.home', $user->currentWorkspace));
    });

    it('falls back to the dashboard for a workspace the user was removed from on the app domain', function (): void {
        $user = User::factory()->withWorkspace()->create();
        $revokedWorkspace = Workspace::factory()->create();
        $revokedWorkspace->users()->attach($user, ['role' => 'member']);
        $revokedWorkspace->removeUser($user);

        $target = destinationAfterSignIn($user, url()->getAppUrl($revokedWorkspace->slug.'/companies'));

        expect($target)->toBe(route('app.home', $user->currentWorkspace));
    });
});
