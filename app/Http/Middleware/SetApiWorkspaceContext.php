<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Laravel\Passport\AccessToken as PassportAccessToken;
use Laravel\Passport\TransientToken as PassportTransientToken;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the workspace context for API/MCP requests from the token's own workspace_id.
 *
 * WARNING: the User `tenant` scope and the web guard user are process-wide state that
 * terminate() resets. If terminate() were skipped under Octane, both would leak into the
 * next request. The CRM models' WorkspaceScope reads the request-scoped CurrentWorkspace.
 */
final readonly class SetApiWorkspaceContext
{
    private const string USER_SCOPE = 'tenant';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // The 'sanctum' guard is scoped to the users provider (config/auth.php), so
        // this should be unreachable in practice -- but a caller type mismatch here
        // must fail closed with a clean denial, not the uncaught TypeError a plain
        // `User $user` parameter on resolveWorkspace() below would throw for anything else.
        if (! $user instanceof User) {
            return response()->json(['message' => 'This credential cannot access workspace-scoped resources.'], 403);
        }

        // Passport's cookie guard hands out a TransientToken whose can() is always true and
        // which outlives a password reset, so a browser session could bypass every scope.
        if ($this->isCookieSession($user->currentAccessToken())) {
            return response()->json(['message' => 'This credential cannot access the API.'], 403);
        }

        $workspace = $this->resolveWorkspace($user);

        if (! $workspace instanceof Workspace) {
            return response()->json(['message' => 'This token has no workspace. Create a new token, or connect the app again, and choose a workspace.'], 403);
        }

        if (! $user->belongsToWorkspace($workspace)) {
            return response()->json(['message' => 'You do not belong to this workspace.'], 403);
        }

        // Set workspace in memory only. Do NOT call switchWorkspace(), which persists
        // current_workspace_id to the database, corrupting the web panel's workspace state
        // when API calls target a different workspace than the active web session.
        $user->forceFill(['current_workspace_id' => $workspace->getKey()]);
        $user->setRelation('currentWorkspace', $workspace);

        TenantContextService::setTenantId($workspace->getKey());

        // Override to web guard because Filament policies and observers check
        // auth('web')->user(). Without this, API requests through Sanctum would not be
        // recognized by the existing authorization layer.
        auth()->guard('web')->setUser($user);
        auth()->shouldUse('web');

        User::addGlobalScope(self::USER_SCOPE, fn (Builder $query): Builder => $query->memberOf($workspace));
        resolve(CurrentWorkspace::class)->set($workspace);

        $response = $next($request);
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    public function terminate(): void
    {
        auth()->guard('web')->forgetUser();
        TenantContextService::setTenantId(null);
        resolve(CurrentWorkspace::class)->forget();

        $scopes = Model::getAllGlobalScopes();
        unset($scopes[User::class][self::USER_SCOPE]);
        Model::setAllGlobalScopes($scopes);
    }

    private function isCookieSession(?object $token): bool
    {
        return $token instanceof PassportTransientToken;
    }

    private function resolveWorkspace(User $user): ?Workspace
    {
        $token = $user->currentAccessToken();

        // The holder's open workspace is never a fallback: it changes in the browser, and a script would follow it.
        // @phpstan-ignore-next-line instanceof.alwaysFalse (User::currentAccessToken() is typed as Sanctum token but Passport replaces it at runtime via the api guard)
        if (! $token instanceof PersonalAccessToken && ! $token instanceof PassportAccessToken) {
            return null;
        }

        return Workspace::query()->find($token->workspace_id);
    }
}
