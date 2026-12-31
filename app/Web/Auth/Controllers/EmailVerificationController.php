<?php

declare(strict_types=1);

namespace App\Web\Auth\Controllers;

use App\Data\Notice;
use App\Domain\Auth\Actions\ResendVerificationEmail;
use App\Domain\Auth\Exceptions\TooManyAttempts;
use App\Models\User;
use App\Web\Auth\ViewModels\EmailVerificationViewModel;
use App\Web\Frame\Support\StandalonePage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final readonly class EmailVerificationController implements StandalonePage
{
    public function show(#[CurrentUser] User $user): Response|RedirectResponse
    {
        return $user->hasVerifiedEmail()
            ? redirect()->intended(route('app.entrance'))
            : Inertia::render('Auth/VerifyEmail', resolve(EmailVerificationViewModel::class));
    }

    public function store(Request $request, #[CurrentUser] User $user, ResendVerificationEmail $resend): JsonResponse
    {
        try {
            if (! $resend->execute($user, (string) $request->ip())) {
                return response()->json(['url' => redirect()->intended(route('app.entrance'))->getTargetUrl()]);
            }

            $notice = new Notice('success', __('filament-panels::auth/pages/email-verification/email-verification-prompt.notifications.notification_resent.title'));
        } catch (TooManyAttempts $exception) {
            $notice = new Notice(
                'danger',
                __('filament-panels::auth/pages/email-verification/email-verification-prompt.notifications.notification_resend_throttled.title', ['seconds' => $exception->seconds]),
                __('filament-panels::auth/pages/email-verification/email-verification-prompt.notifications.notification_resend_throttled.body', ['seconds' => $exception->seconds]),
            );
        }

        return response()->json(['notice' => $notice, 'wait' => $user->verificationEmailCooldown()]);
    }

    public function update(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();

        return redirect()->intended(route('app.entrance'));
    }
}
