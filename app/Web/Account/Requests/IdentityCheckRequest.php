<?php

declare(strict_types=1);

namespace App\Web\Account\Requests;

use App\Enums\SocialiteProvider;
use App\Models\User;
use App\Web\Account\Enums\GuardedChange;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class IdentityCheckRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(#[CurrentUser] User $user): array
    {
        $asksForCode = $this->has('password') && $user->hasEnabledTwoFactorAuthentication();

        return [
            'change' => ['required', Rule::enum(GuardedChange::class)],
            'target' => ['nullable', 'string', 'max:255'],
            'password' => ['sometimes', 'required', 'string'],
            'code' => [$asksForCode ? 'required_without:recovery_code' : 'nullable', 'nullable', 'string'],
            'recovery_code' => [$asksForCode ? 'required_without:code' : 'nullable', 'nullable', 'string'],
            'provider' => ['sometimes', Rule::enum(SocialiteProvider::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'password' => mb_strtolower(__('profile.form.password.label')),
            'code' => mb_strtolower(__('auth.mfa.code')),
            'recovery_code' => mb_strtolower(__('auth.mfa.recovery_code')),
        ];
    }

    public function change(): GuardedChange
    {
        return GuardedChange::from($this->validated('change'));
    }

    public function target(): ?string
    {
        return $this->validated('target');
    }
}
