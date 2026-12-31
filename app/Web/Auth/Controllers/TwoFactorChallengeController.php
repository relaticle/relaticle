<?php

declare(strict_types=1);

namespace App\Web\Auth\Controllers;

use App\Actions\Auth\OpenMfaChallenge;
use App\Web\Auth\ViewModels\CodeChallengeViewModel;
use App\Web\Frame\Support\StandalonePage;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final readonly class TwoFactorChallengeController implements StandalonePage
{
    public function show(OpenMfaChallenge $open): Response|RedirectResponse
    {
        $challenge = $open->execute();

        if ($challenge === null) {
            return to_route('login');
        }

        return Inertia::render('Steps/CodeChallenge', new CodeChallengeViewModel(
            heading: __('auth.mfa.heading'),
            account: $challenge['account'],
            expired: $challenge['expired'] ? (string) __('auth.mfa.expired') : null,
            action: route('two-factor.login.store'),
            exit: ['url' => route('two-factor.cancel'), 'label' => __($challenge['expired'] ? 'auth.mfa.restart' : 'auth.mfa.switch_account')],
        ));
    }
}
