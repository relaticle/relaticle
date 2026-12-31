<?php

declare(strict_types=1);

namespace App\Web\Account\Controllers;

use App\Actions\Jetstream\ScheduleUserDeletion;
use App\Models\User;
use App\Support\Auth\AuthenticationSession;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final readonly class AccountController
{
    public function destroy(Request $request, #[CurrentUser] User $user, ScheduleUserDeletion $deletion): Response
    {
        $request->validate(['confirm_email' => ['required', 'string', static function (string $attribute, string $value, Closure $fail) use ($user): void {
            if (mb_strtolower(trim($value)) !== mb_strtolower($user->email)) {
                $fail(__('profile.sections.delete_account.confirm_email_mismatch'));
            }
        }]], attributes: ['confirm_email' => mb_strtolower(__('profile.form.email.label'))]);

        AuthenticationSession::consumeOperation($user, 'delete_account', null);

        try {
            $deletion->schedule($user);
        } catch (ValidationException $exception) {
            Inertia::flash('toast', ['status' => 'danger', 'title' => __('profile.notifications.delete_account_blocked.title'), 'body' => $exception->getMessage(), 'time' => 0]);

            return back();
        }

        Auth::guard('web')->logout();

        return Inertia::location((string) Filament::getLoginUrl());
    }
}
