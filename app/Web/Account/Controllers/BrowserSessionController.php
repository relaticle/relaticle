<?php

declare(strict_types=1);

namespace App\Web\Account\Controllers;

use App\Actions\Profile\DestroyOtherBrowserSessions;
use App\Models\User;
use App\Support\Auth\AuthenticationSession;
use App\Support\Auth\IdentityConfirmation;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final readonly class BrowserSessionController
{
    public function destroy(Request $request, #[CurrentUser] User $user, DestroyOtherBrowserSessions $destroy): RedirectResponse
    {
        if (! IdentityConfirmation::satisfied()) {
            throw ValidationException::withMessages(['identity' => __('profile.notifications.identity_confirmation_failed.title')]);
        }

        $areOthersFound = $destroy->execute($user, $request->session()->getId());
        AuthenticationSession::keepAfterPasswordChange($user);

        Inertia::flash('toast', ['status' => 'success', 'title' => $areOthersFound
            ? __('profile.notifications.logged_out_other_sessions.success')
            : __('profile.notifications.logged_out_other_sessions.remembered_only', ['minutes' => config('session.lifetime')])]);

        return back();
    }
}
