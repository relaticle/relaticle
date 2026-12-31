<?php

declare(strict_types=1);

namespace Relaticle\Chat\Http\Middleware;

use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The address of a chat names no workspace, so a React page says which one it shows. Another tab may have opened another one since.
 */
final readonly class OpenWorkspaceOfPage
{
    public const string HEADER = 'X-Workspace';

    public function __construct(private CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $shown = $request->header(self::HEADER);
        $user = $request->user();

        if (! is_string($shown) || $shown === '' || ! $user instanceof User || $shown === $user->current_workspace_id) {
            return $next($request);
        }

        $workspace = Workspace::query()->find($shown);

        abort_unless($workspace instanceof Workspace && $user->switchWorkspace($workspace), 404);

        $this->current->set($workspace);

        return $next($request);
    }
}
