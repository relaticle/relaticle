<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Contracts\Billing;
use App\Contracts\Entitlements;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class EnsureHostedWorkspaceAccess
{
    /** @var list<string> */
    private const array SELF_SERVICE_ROUTES = [
        'app.billing',
        'app.settings.profile',
        'app.settings.security',
        'app.settings.access-tokens',
        'app.workspace',
    ];

    /**
     * What the React pages above and the frame around them send, and the way out of the pause.
     *
     * @var list<string>
     */
    private const array SELF_SERVICE_REQUESTS = [
        'app.checkout',
        'app.frame.account.destroy',
        'app.frame.account.apps.*',
        'app.frame.account.email.*',
        'app.frame.account.identity.*',
        'app.frame.account.passkeys.*',
        'app.frame.account.password.*',
        'app.frame.account.photo.*',
        'app.frame.account.profile.*',
        'app.frame.account.recovery-codes.*',
        'app.frame.account.sessions.*',
        'app.frame.account.sign-in-accounts.*',
        'app.frame.account.tokens.*',
        'app.frame.account.two-factor.*',
        'app.frame.billing.*',
        'app.frame.chat',
        'app.frame.deletion.*',
        'app.frame.inbox.*',
        'app.frame.pending-invitations.*',
        'app.frame.workspace.update',
        'app.frame.workspace.assistant.*',
        'app.frame.workspace.logo.*',
        'app.frame.workspace.membership.*',
        'app.frame.workspace.slug.*',
    ];

    /**
     * `chat.*` otherwise matches every route in this group with an XHR/JSON
     * response, but these are full-page browser navigations (a transcript
     * citation link, an import handoff redirect), so a paused workspace must
     * redirect them to billing like any other page route instead of
     * returning a raw JSON body.
     *
     * @var list<string>
     */
    private const array BROWSER_NAVIGATION_ROUTES = ['chat.record-redirect', 'chat.attachments.import'];

    public function __construct(private Entitlements $entitlements, private CurrentWorkspace $current) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $workspace = $this->current->get() ?? $this->ownWorkspace($request->user());

        if (! $workspace instanceof Workspace || $this->entitlements->allowsAccess($workspace)) {
            return $next($request);
        }

        if ($request->routeIs(...self::SELF_SERVICE_ROUTES, ...self::SELF_SERVICE_REQUESTS)) {
            return $next($request);
        }

        $billingUrl = resolve(Billing::class)->url($workspace);

        $isXhrChatRoute = $request->routeIs('chat.*') && ! $request->routeIs(...self::BROWSER_NAVIGATION_ROUTES);

        if ($request->expectsJson() || $isXhrChatRoute) {
            return response()->json([
                'error' => 'workspace_subscription_required',
                'message' => __('billing.access.paused_api'),
                'upgrade_url' => $billingUrl,
            ], Response::HTTP_PAYMENT_REQUIRED);
        }

        abort_if($billingUrl === null, Response::HTTP_PAYMENT_REQUIRED);

        return redirect()->to($billingUrl);
    }

    private function ownWorkspace(?Authenticatable $user): ?Workspace
    {
        return $user instanceof User ? $user->currentWorkspace : null;
    }
}
