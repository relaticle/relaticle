<?php

declare(strict_types=1);

namespace App\Web\Account\Controllers;

use App\Models\User;
use App\Support\Auth\AuthenticationSession;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

final readonly class PasswordController
{
    // Without a proof of identity the action refuses a good password with `identity`, and the page asks for one.
    public function update(Request $request, #[CurrentUser] User $user, UpdatesUserPasswords $update): RedirectResponse
    {
        $update->update($user, $request->only(['password', 'password_confirmation']));
        AuthenticationSession::keepAfterPasswordChange($user);

        Inertia::flash('toast', ['status' => 'success', 'title' => __('Saved')]);

        return back();
    }
}
