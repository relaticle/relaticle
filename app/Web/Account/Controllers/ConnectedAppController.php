<?php

declare(strict_types=1);

namespace App\Web\Account\Controllers;

use App\Actions\Mcp\RevokeOAuthConnector;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final readonly class ConnectedAppController
{
    public function destroy(#[CurrentUser] User $user, #[RouteParameter('app')] string $app, RevokeOAuthConnector $revoke): RedirectResponse
    {
        $revoke->execute($user, $app);

        Inertia::flash('toast', ['status' => 'success', 'title' => __('access-tokens.connectors.notifications.revoked')]);

        return back();
    }
}
