<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth\Concerns;

use App\Filament\Pages\Security;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

trait ResolvesConfirmingUser
{
    private function user(Request $request): User
    {
        $user = $request->user();

        assert($user instanceof User);

        return $user;
    }

    private function nullableString(Request $request, string $key): ?string
    {
        $value = $request->input($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function security(User $user): RedirectResponse
    {
        return $user->currentWorkspace === null
            ? to_route('dashboard')
            : redirect()->to(Security::getUrl(['tenant' => $user->currentWorkspace], panel: 'app'));
    }

    private function destination(): Response
    {
        return redirect()->intended(Fortify::redirects('password-confirmation'));
    }
}
