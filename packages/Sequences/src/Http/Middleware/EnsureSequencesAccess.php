<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Http\Middleware;

use App\Contracts\Billing;
use App\Contracts\Entitlements;
use App\Models\User;
use App\Models\Workspace;
use Closure;
use Illuminate\Http\Request;
use Relaticle\Sequences\Models\Sequence;
use Symfony\Component\HttpFoundation\Response;

final readonly class EnsureSequencesAccess
{
    public function __construct(private Entitlements $entitlements, private Billing $billing) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $workspace = $user instanceof User ? $user->currentWorkspace : null;

        // A stop is one command of the run update, so that route decides per record.
        $staysOpen = $request->isMethodSafe() || $request->routeIs('sequences.update');
        if (! $workspace instanceof Workspace || $this->entitlements->allowsSequences($workspace)
            || ($staysOpen && $user->can('viewAny', Sequence::class))) {
            return $next($request);
        }

        return response()->json([
            'error' => 'workspace_subscription_required',
            'message' => __('sequences::subscribe.required'),
            'upgrade_url' => $this->billing->url($workspace),
        ], Response::HTTP_PAYMENT_REQUIRED);
    }
}
