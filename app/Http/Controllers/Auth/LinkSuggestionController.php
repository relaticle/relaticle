<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\AcceptLinkSuggestion;
use App\Http\Controllers\Auth\Concerns\ResolvesConfirmingUser;
use App\Support\Auth\LoginDestination;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final readonly class LinkSuggestionController
{
    use ResolvesConfirmingUser;

    public function __construct(private LoginDestination $destination) {}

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
        return redirect()->to($this->destination->afterLinkSuggestion($this->user($request)));
    }
}
