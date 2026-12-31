<?php

declare(strict_types=1);

namespace App\Web\Auth\Controllers;

use App\Actions\Auth\CreateAccount;
use App\Data\Notice;
use App\Domain\Auth\Actions\StartSignup;
use App\Domain\Auth\Enums\SignupRefusal;
use App\Domain\Auth\Exceptions\SignupRefused;
use App\Domain\Auth\Exceptions\TooManyAttempts;
use App\Support\Auth\LoginDestination;
use App\Web\Auth\Requests\SignInMethodRequest;
use App\Web\Auth\Requests\SignUpRequest;
use App\Web\Auth\Support\IntendedInvitation;
use App\Web\Auth\Support\SignInMethods;
use App\Web\Auth\ViewModels\SignInAnswerViewModel;
use Illuminate\Http\JsonResponse;

final readonly class SignUpController
{
    public function __construct(
        private SignInMethods $methods,
        private StartSignup $start,
        private CreateAccount $create,
        private IntendedInvitation $invitation,
        private LoginDestination $destination,
    ) {}

    public function store(SignInMethodRequest $request): JsonResponse
    {
        return response()->json($this->answer($request->email(), $request));
    }

    private function answer(string $email, SignInMethodRequest $request): SignInAnswerViewModel
    {
        if (! $this->methods->hasAnsweredFor($email)) {
            return $this->methods->answer($email, $request->address());
        }

        try {
            $this->start->execute($email, $request->address());

            $form = resolve(SignUpRequest::class);
            $user = $this->create->execute($form->email(), $form->password(), $request->address(), $request->userAgent(), $this->invitation->find());
        } catch (TooManyAttempts $exception) {
            return SignInAnswerViewModel::wait(
                new Notice('danger', __('auth.login.signup_throttled_title'), __('auth.login.signup_throttled_body', ['seconds' => $exception->seconds])),
                'throttled',
            );
        } catch (SignupRefused $refused) {
            return $refused->refusal() === SignupRefusal::ExistingAccount
                ? $this->methods->answer($email, $request->address(), $refused)
                : SignInAnswerViewModel::refuse($refused);
        }

        return SignInAnswerViewModel::leaveFor($this->destination->resolve($user, $request->session()->pull('url.intended')));
    }
}
