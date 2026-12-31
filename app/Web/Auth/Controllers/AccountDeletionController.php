<?php

declare(strict_types=1);

namespace App\Web\Auth\Controllers;

use App\Actions\Jetstream\CancelUserDeletion;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Auth\ViewModels\AccountDeletionViewModel;
use App\Web\Frame\Support\StandalonePage;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final readonly class AccountDeletionController implements StandalonePage
{
    public function show(#[CurrentUser] User $user): Response|RedirectResponse
    {
        return $user->isScheduledForDeletion()
            ? Inertia::render('Auth/ScheduledDeletion', resolve(AccountDeletionViewModel::class))
            : redirect()->to($this->homeOf($user));
    }

    public function destroy(#[CurrentUser] User $user, CancelUserDeletion $cancel): JsonResponse
    {
        $cancel->cancel($user);

        // The next page tells the member itself.
        Notification::make()->title(__('profile.notifications.account_deletion_cancelled'))->success()->send();

        return response()->json(['url' => $this->homeOf($user)]);
    }

    private function homeOf(User $user): string
    {
        $workspace = $user->currentWorkspace;

        if (! $workspace instanceof Workspace) {
            return Filament::getLoginUrl();
        }

        Filament::setTenant($workspace, isQuiet: true);

        return (string) Filament::getHomeUrl();
    }
}
