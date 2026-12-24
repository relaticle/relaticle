<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\AcceptLinkSuggestion;
use App\Enums\SocialiteProvider;
use App\Http\Controllers\Auth\Concerns\ResolvesConfirmingUser;
use App\Support\Auth\AuthenticationSession;
use App\Support\Auth\LoginDestination;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final readonly class LinkSuggestionController
{
    use ResolvesConfirmingUser;

    public function __construct(private LoginDestination $destination) {}

    public function show(Request $request): View|RedirectResponse
    {
        $user = $this->user($request);
        $suggestion = AuthenticationSession::linkSuggestionFor($user);

        if ($suggestion === null) {
            return $this->proceed($request);
        }

        return view('auth.link-suggestion', [
            'provider' => SocialiteProvider::from($suggestion['provider']),
            'email' => $suggestion['email'],
        ]);
    }

    public function store(Request $request, AcceptLinkSuggestion $acceptLinkSuggestion): RedirectResponse
    {
        try {
            $account = $acceptLinkSuggestion->execute($this->user($request));

            Notification::make()
                ->title(__('auth.link.suggestion.connected', ['email' => $account->email]))
                ->success()
                ->send();
        } catch (ValidationException $exception) {
            Notification::make()
                ->title($exception->validator->errors()->first())
                ->danger()
                ->send();
        }

        return $this->proceed($request);
    }

    public function destroy(Request $request): RedirectResponse
    {
        return $this->proceed($request);
    }

    private function proceed(Request $request): RedirectResponse
    {
        AuthenticationSession::forgetLinkSuggestion();

        return redirect()->to($this->destination->resolve($this->user($request), AuthenticationSession::linkDestination()));
    }
}
