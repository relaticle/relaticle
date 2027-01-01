<?php

declare(strict_types=1);

namespace App\Web\Auth\Requests;

use App\Support\EmailAddress;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

final class SignInMethodRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['email' => EmailAddress::canonicalize($this->string('email')->value())]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['email' => ['required', 'string', 'email', 'max:255']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['email' => Str::lcfirst(__('filament-panels::auth/pages/login.form.email.label'))];
    }

    public function email(): string
    {
        return $this->string('email')->value();
    }

    public function address(): string
    {
        return (string) $this->ip();
    }
}
