<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Actions\Fortify\CreateNewUser;
use App\Domain\Auth\Enums\SignupRefusal;
use App\Domain\Auth\Exceptions\SignupRefused;
use App\Enums\AuthMethod;
use App\Features\SignupChallenge;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Rules\TurnstileChallenge;
use App\Support\Auth\SignupCeiling;
use Filament\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Laravel\Pennant\Feature;
use SensitiveParameter;

/**
 * Makes the account and signs its owner in. `StartSignup` and the validation of the form come first.
 */
final readonly class CreateAccount
{
    public function __construct(
        private CreateNewUser $createUser,
        private SignupCeiling $ceiling,
        private RecordSignup $recordSignup,
        private Session $session,
    ) {}

    public function execute(string $email, #[SensitiveParameter] string $password, string $ip, ?string $userAgent, ?WorkspaceInvitation $invitation): User
    {
        try {
            $user = $this->createUser->execute($email, Hash::make($password));
        } catch (UniqueConstraintViolationException) {
            throw SignupRefused::because(SignupRefusal::ExistingAccount, __('auth.login.account_exists'));
        }

        if (Feature::active(SignupChallenge::class)) {
            $this->ceiling->recordSignup($ip);
        }

        $this->recordSignup->execute($user, AuthMethod::PASSWORD, $ip, $userAgent, TurnstileChallenge::isEnabled());

        // The link of the invitation reached this address, so it needs no second mail.
        if ($invitation instanceof WorkspaceInvitation && ! $invitation->isExpired() && $invitation->email === $email && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        $this->session->put('fathom.track_signup', true);

        event(new Registered($user));

        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        Auth::guard('web')->login($user);
        $this->session->regenerate();

        return $user;
    }
}
