<?php

declare(strict_types=1);

namespace App\Web\Auth\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

final class NewPasswordRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', Password::default(), 'same:password_confirmation'],
            'password_confirmation' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'password' => __('filament-panels::auth/pages/password-reset/reset-password.form.password.validation_attribute'),
            'password_confirmation' => Str::lcfirst(__('filament-panels::auth/pages/password-reset/reset-password.form.password_confirmation.label')),
        ];
    }

    /** From the signed link, never from the form. */
    public function email(): string
    {
        return (string) $this->query('email');
    }

    public function token(): string
    {
        return (string) $this->query('token');
    }

    public function password(): string
    {
        return $this->string('password')->value();
    }
}
