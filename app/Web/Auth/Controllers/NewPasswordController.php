<?php

declare(strict_types=1);

namespace App\Web\Auth\Controllers;

use App\Data\Notice;
use App\Domain\Auth\Actions\ResetPassword;
use App\Domain\Auth\Exceptions\TooManyAttempts;
use App\Models\User;
use App\Web\Auth\Requests\NewPasswordRequest;
use App\Web\Auth\ViewModels\NewPasswordViewModel;
use App\Web\Frame\Support\StandalonePage;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

final readonly class NewPasswordController implements StandalonePage
{
    public function create(Request $request): Response|RedirectResponse
    {
        return $request->user() instanceof User
            ? redirect()->intended(Filament::getUrl())
            : Inertia::render('Auth/ResetPassword', resolve(NewPasswordViewModel::class));
    }

    public function store(NewPasswordRequest $request, ResetPassword $reset): JsonResponse
    {
        try {
            $status = $reset->execute($request->email(), $request->token(), $request->password(), (string) $request->ip());
        } catch (TooManyAttempts $exception) {
            return response()->json(['notice' => new Notice(
                'danger',
                __('filament-panels::auth/pages/password-reset/reset-password.notifications.throttled.title', ['seconds' => $exception->seconds]),
                __('filament-panels::auth/pages/password-reset/reset-password.notifications.throttled.body', ['seconds' => $exception->seconds]),
            )]);
        }

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json(['notice' => new Notice('danger', __($status))]);
        }

        // The sign-in page tells the visitor itself.
        Notification::make()->title(__($status))->success()->send();

        return response()->json(['url' => Filament::getLoginUrl()]);
    }
}
