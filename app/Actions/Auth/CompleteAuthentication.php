<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\AuthMethod;
use App\Models\User;
use App\Support\Auth\AuthenticationSession;
use App\Support\Auth\LoginDestination;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class CompleteAuthentication
{
    private const array PRESERVED_SESSION_KEYS = [
        'fathom',
        'analytics.acquisition',
        'mcp.oauth.workspace_id',
        'promptedForLogin',
        'auth.link_suggestion',
    ];

    public function __construct(private LoginDestination $loginDestination) {}

    public function execute(): string
    {
        $pending = AuthenticationSession::pending();
        $user = $pending === [] ? null : User::query()->find($pending['user_id']);

        if (! $user instanceof User) {
            AuthenticationSession::clear();

            throw $this->expired();
        }

        $pending = AuthenticationSession::consume($user);

        if ($pending === []) {
            AuthenticationSession::clear();

            throw $this->expired();
        }

        $startedAt = $pending['method'] === AuthMethod::REMEMBERED->value ? AuthenticationSession::startedAt() : null;
        $session = resolve(Session::class);
        $intended = $session->get('url.intended');
        $preserved = $this->capturePreservedSessionValues($session);

        $session->invalidate();
        $session->put($preserved);

        Auth::guard('web')->login($user);
        $session->regenerateToken();

        if (! $user->hasPassword()) {
            // AuthenticateSession stores no hash without a password, so a later reset could not end this session.
            $session->put('password_hash_web', Auth::guard('web')->hashPasswordForCookie(''));
        }

        AuthenticationSession::markComplete($user);
        AuthenticationSession::markStarted($startedAt);

        if ($pending['method'] !== AuthMethod::REMEMBERED->value) {
            $session->put('fathom.track_login_completed', (string) Str::uuid());
        }

        // A guest who opened the offer page holds it as the destination, and it would lead back to itself.
        $intended = is_string($intended) && $intended !== route('auth.link-suggestion.show') ? $intended : null;
        $destination = $this->loginDestination->resolve($user, $intended);

        if ($pending['method'] === AuthMethod::REMEMBERED->value || AuthenticationSession::linkSuggestionFor($user) === null) {
            return $destination;
        }

        AuthenticationSession::rememberLinkDestination($destination);

        return route('auth.link-suggestion.show');
    }

    // These are dotted session paths (`fathom.track_signup` nests under `fathom`),
    // so each is read and later restored through the session's dot-aware accessors.
    /**
     * @return array<string, mixed>
     */
    private function capturePreservedSessionValues(Session $session): array
    {
        $preserved = [];

        foreach (self::PRESERVED_SESSION_KEYS as $key) {
            if ($session->has($key)) {
                $preserved[$key] = $session->get($key);
            }
        }

        return $preserved;
    }

    private function expired(): ValidationException
    {
        return ValidationException::withMessages([
            'code' => [__('auth.mfa.expired')],
        ]);
    }
}
