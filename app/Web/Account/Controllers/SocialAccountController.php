<?php

declare(strict_types=1);

namespace App\Web\Account\Controllers;

use App\Actions\Auth\UnlinkSocialAccount;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final readonly class SocialAccountController
{
    public function destroy(#[CurrentUser] User $user, #[RouteParameter('account')] string $account, UnlinkSocialAccount $unlink): RedirectResponse
    {
        $unlink->execute($user, $user->socialAccounts()->available()->findOrFail($account));

        Inertia::flash('toast', ['status' => 'success', 'title' => __('profile.notifications.sign_in_account_disconnected')]);

        return back();
    }
}
