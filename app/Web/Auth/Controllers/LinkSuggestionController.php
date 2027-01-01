<?php

declare(strict_types=1);

namespace App\Web\Auth\Controllers;

use App\Enums\SocialiteProvider;
use App\Models\User;
use App\Support\Auth\AuthenticationSession;
use App\Support\Auth\LoginDestination;
use App\Web\Auth\ViewModels\LinkSuggestionViewModel;
use App\Web\Frame\Support\StandalonePage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final readonly class LinkSuggestionController implements StandalonePage
{
    public function show(#[CurrentUser] User $user, LoginDestination $destination): Response|RedirectResponse
    {
        $suggestion = AuthenticationSession::linkSuggestionFor($user);

        return $suggestion === null
            ? redirect()->to($destination->afterLinkSuggestion($user))
            : Inertia::render('Steps/LinkSuggestion', new LinkSuggestionViewModel(SocialiteProvider::from($suggestion['provider']), $suggestion['email']));
    }
}
