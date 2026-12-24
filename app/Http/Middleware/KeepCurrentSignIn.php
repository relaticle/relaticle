<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\SocialiteProvider;
use App\Models\User;
use App\Support\Auth\LoginDestination;
use Closure;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class KeepCurrentSignIn
{
    public function __construct(private LoginDestination $destination) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');

        if (! $user instanceof User) {
            return $next($request);
        }

        $provider = $request->route('provider');
        $provider = $provider instanceof SocialiteProvider ? $provider : SocialiteProvider::from((string) $provider);

        Notification::make()
            ->title(__('auth.provider.already_signed_in_title'))
            ->body(__('auth.provider.already_signed_in', ['email' => $user->email, 'provider' => $provider->label()]))
            ->warning()
            ->persistent()
            ->send();

        return redirect()->to($this->destination->resolve($user, null));
    }
}
