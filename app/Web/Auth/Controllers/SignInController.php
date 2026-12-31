<?php

declare(strict_types=1);

namespace App\Web\Auth\Controllers;

use App\Data\Notice;
use App\Domain\Auth\Actions\SignInWithPassword;
use App\Domain\Auth\Exceptions\TooManyAttempts;
use App\Models\User;
use App\Web\Auth\Requests\SignInMethodRequest;
use App\Web\Auth\Support\SignInMethods;
use App\Web\Auth\ViewModels\SignInAnswerViewModel;
use App\Web\Auth\ViewModels\SignInViewModel;
use App\Web\Frame\Support\StandalonePage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final readonly class SignInController implements StandalonePage
{
    public function index(Request $request): Response|RedirectResponse
    {
        return $request->user() instanceof User
            ? redirect()->intended(route('app.entrance'))
            : Inertia::render('Auth/SignIn', resolve(SignInViewModel::class));
    }

    public function store(SignInMethodRequest $request, SignInMethods $methods, SignInWithPassword $signIn): JsonResponse
    {
        if (! $methods->hasAnsweredFor($request->email())) {
            return response()->json($methods->answer($request->email(), $request->address()));
        }

        ['password' => $password] = $request->validate(
            ['password' => ['required', 'string']],
            attributes: ['password' => Str::lcfirst(__('filament-panels::auth/pages/login.form.password.label'))],
        );

        try {
            return response()->json(SignInAnswerViewModel::leaveFor($signIn->execute($request->email(), $password, $request->address())));
        } catch (TooManyAttempts $exception) {
            return response()->json(SignInAnswerViewModel::wait(new Notice(
                'danger',
                __('filament-panels::auth/pages/login.notifications.throttled.title', ['seconds' => $exception->seconds]),
                __('filament-panels::auth/pages/login.notifications.throttled.body', ['seconds' => $exception->seconds]),
            )));
        }
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('app.login');
    }
}
