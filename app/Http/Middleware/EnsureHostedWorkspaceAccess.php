<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Contracts\Billing;
use App\Contracts\Entitlements;
use App\Models\User;
use App\Models\Workspace;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class EnsureHostedWorkspaceAccess
{
    /** @var list<string> */
    private const array SELF_SERVICE_ROUTES = [
        'filament.app.pages.billing',
        'filament.app.settings.pages.profile',
        'filament.app.settings.pages.security',
        'filament.app.settings.pages.access-tokens',
        'filament.app.tenant.profile',
    ];

    /**
     * What the React pages above and the frame around them send, and the way out of the pause.
     *
     * @var list<string>
     */
    private const array SELF_SERVICE_REQUESTS = [
        'filament.app.checkout',
        'filament.app.frame.account.destroy',
        'filament.app.frame.account.apps.*',
        'filament.app.frame.account.email.*',
        'filament.app.frame.account.identity.*',
        'filament.app.frame.account.passkeys.*',
        'filament.app.frame.account.password.*',
        'filament.app.frame.account.photo.*',
        'filament.app.frame.account.profile.*',
        'filament.app.frame.account.recovery-codes.*',
        'filament.app.frame.account.sessions.*',
        'filament.app.frame.account.sign-in-accounts.*',
        'filament.app.frame.account.tokens.*',
        'filament.app.frame.account.two-factor.*',
        'filament.app.frame.billing.*',
        'filament.app.frame.chat',
        'filament.app.frame.deletion.*',
        'filament.app.frame.inbox.*',
        'filament.app.frame.pending-invitations.*',
        'filament.app.frame.workspace.update',
        'filament.app.frame.workspace.assistant.*',
        'filament.app.frame.workspace.logo.*',
        'filament.app.frame.workspace.membership.*',
        'filament.app.frame.workspace.slug.*',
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

    public function __construct(private Entitlements $entitlements) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $workspace = $this->resolveWorkspace($request);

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

    private function resolveWorkspace(Request $request): ?Workspace
    {
        $tenant = Filament::getTenant();

        if ($tenant instanceof Workspace) {
            return $tenant;
        }

        $user = $request->user();

        if (! $user instanceof User) {
            return null;
        }

        return $user->currentWorkspace;
    }
}
