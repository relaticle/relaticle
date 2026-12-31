<?php

declare(strict_types=1);

namespace App\Web\Account\Controllers;

use App\Actions\Profile\RemoveUserProfilePhoto;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final readonly class ProfilePhotoController
{
    public function destroy(#[CurrentUser] User $user, RemoveUserProfilePhoto $remove): RedirectResponse
    {
        $isRemoved = rescue(static function () use ($user, $remove): true {
            $remove->execute($user);

            return true;
        }, false);

        Inertia::flash('toast', $isRemoved
            ? ['status' => 'success', 'title' => __('profile.notifications.photo_removed')]
            : ['status' => 'danger', 'title' => __('profile.notifications.photo_remove_failed')]);

        return back();
    }
}
