<?php

declare(strict_types=1);

namespace App\Web\Auth\Controllers;

use App\Data\Notice;
use App\Domain\Auth\Actions\SendPasswordResetLink;
use App\Domain\Auth\Exceptions\TooManyAttempts;
use App\Models\User;
use App\Web\Auth\Requests\SignInMethodRequest;
use App\Web\Auth\ViewModels\PasswordResetLinkViewModel;
use App\Web\Frame\Support\StandalonePage;
use Filament\Facades\Filament;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

final readonly class PasswordResetLinkController implements StandalonePage
{
    public function create(Request $request): Response|RedirectResponse
    {
        return $request->user() instanceof User
            ? redirect()->intended(Filament::getUrl())
            : Inertia::render('Auth/RequestReset', resolve(PasswordResetLinkViewModel::class));
    }

    public function store(SignInMethodRequest $request, SendPasswordResetLink $send): JsonResponse
    {
        try {
            $send->execute($request->email(), $request->address());
        } catch (TooManyAttempts $exception) {
            return response()->json(['notice' => new Notice(
                'danger',
                __('filament-panels::auth/pages/password-reset/request-password-reset.notifications.throttled.title', ['seconds' => $exception->seconds]),
                __('filament-panels::auth/pages/password-reset/request-password-reset.notifications.throttled.body', ['seconds' => $exception->seconds]),
            )]);
        }

        return response()->json([
            'notice' => new Notice('success', __(Password::RESET_LINK_SENT), __('filament-panels::auth/pages/password-reset/request-password-reset.notifications.sent.body')),
            'sent' => __('auth.reset_sent', ['email' => $request->email()]),
        ]);
    }
}
