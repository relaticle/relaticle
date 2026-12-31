<?php

declare(strict_types=1);

namespace App\Web\Auth\Controllers;

use App\Models\User;
use App\Support\Auth\IdentityConfirmation;
use App\Web\Auth\ViewModels\CodeChallengeViewModel;
use App\Web\Frame\Support\StandalonePage;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;

final readonly class IdentityCodeController implements StandalonePage
{
    public function show(#[CurrentUser] User $user): Response
    {
        $isPending = IdentityConfirmation::mfaPendingFor($user);

        return Inertia::render('Steps/CodeChallenge', new CodeChallengeViewModel(
            heading: __('auth.confirm.heading'),
            account: $isPending ? $user->email : null,
            expired: $isPending ? null : (string) __('auth.mfa.confirmation_expired'),
            action: route('identity.confirm.mfa.store'),
            exit: ['url' => route('identity.confirm.mfa.cancel'), 'label' => __('auth.mfa.cancel')],
        ));
    }
}
