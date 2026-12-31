<?php

declare(strict_types=1);

namespace App\Web\Account\Controllers;

use App\Actions\Passkeys\DeletePasskey;
use App\Actions\Passkeys\RenamePasskey;
use App\Models\User;
use App\Support\Auth\AuthenticationSession;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

final readonly class PasskeyController
{
    public function update(Request $request, #[CurrentUser] User $user, #[RouteParameter('key')] string $key, RenamePasskey $rename): RedirectResponse
    {
        ['name' => $name] = $request->validate(['name' => ['required', 'string', 'max:255']], attributes: ['name' => mb_strtolower(__('profile.sections.passkeys.name_label'))]);
        $rename->execute($user, $user->passkeys()->findOrFail($key), $name);

        Inertia::flash('toast', ['status' => 'success', 'title' => __('profile.notifications.passkey_renamed.success')]);

        return back();
    }

    public function destroy(#[CurrentUser] User $user, #[RouteParameter('key')] string $key, DeletePasskey $delete): RedirectResponse
    {
        AuthenticationSession::consumeOperation($user, 'delete_passkey', $key);
        $delete($user, $user->passkeys()->findOrFail($key));

        Inertia::flash('toast', ['status' => 'success', 'title' => __('profile.notifications.passkey_removed.success')]);

        return back();
    }
}
