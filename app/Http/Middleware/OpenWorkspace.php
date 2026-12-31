<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opens the workspace the address names. A workspace of others answers like one that does not exist.
 */
final readonly class OpenWorkspace
{
    public function __construct(private CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $named = $request->route('workspace');
        $workspace = $named instanceof Workspace ? $named : Workspace::query()->where('slug', $named)->first();

        abort_unless($user instanceof User && $workspace instanceof Workspace && $user->switchWorkspace($workspace), 404);

        $this->current->set($workspace);
        User::addGlobalScope(User::WORKSPACE_SCOPE, fn (Builder $query): Builder => $query->memberOf($workspace));

        // A link inside the app needs no workspace of its own.
        URL::defaults(['workspace:slug' => $workspace->slug]);
        $request->route()?->setParameter('workspace', $workspace);

        return $next($request);
    }
}
