<?php

declare(strict_types=1);

namespace App\Web\Auth\Requests;

use App\Rules\RegistrableEmail;
use App\Rules\TurnstileChallenge;
use App\Support\EmailAddress;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Looks up the mail domain and spends the challenge token, so `StartSignup` counts the attempt before this is resolved.
 */
final class SignUpRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['email' => EmailAddress::canonicalize($this->string('email')->value())]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:255', ...RegistrableEmail::rules(), Rule::unique('users')],
            'password' => ['required', 'string', Password::default()],
            'cf_turnstile_response' => TurnstileChallenge::rules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['cf_turnstile_response.required' => __('auth.turnstile.required')];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'email' => Str::lcfirst(__('filament-panels::auth/pages/login.form.email.label')),
            'password' => Str::lcfirst(__('filament-panels::auth/pages/login.form.password.label')),
        ];
    }

    public function email(): string
    {
        return $this->string('email')->value();
    }

    public function password(): string
    {
        return $this->string('password')->value();
    }
}
