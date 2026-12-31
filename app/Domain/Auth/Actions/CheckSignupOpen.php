<?php

declare(strict_types=1);

namespace App\Domain\Auth\Actions;

use App\Domain\Auth\Enums\SignupRefusal;
use App\Domain\Auth\Exceptions\SignupRefused;
use App\Enums\SocialiteProvider;
use App\Features\SignupChallenge;
use App\Support\Auth\SignupCeiling;
use App\Support\Http\TorExitNodes;
use Laravel\Pennant\Feature;

final readonly class CheckSignupOpen
{
    public function __construct(private TorExitNodes $torExitNodes, private SignupCeiling $ceiling) {}

    public function execute(string $ip): void
    {
        if (! Feature::active(SignupChallenge::class)) {
            return;
        }

        if ($this->torExitNodes->contains($ip)) {
            throw SignupRefused::because(SignupRefusal::Tor, __('auth.login.signup_over_tor'));
        }

        if ($this->ceiling->isReached($ip)) {
            $providers = SocialiteProvider::availableLabels();

            throw SignupRefused::because(SignupRefusal::Ceiling, $providers === null
                ? __('auth.login.signup_paused')
                : __('auth.login.signup_paused_with_providers', ['providers' => $providers]));
        }
    }
}
