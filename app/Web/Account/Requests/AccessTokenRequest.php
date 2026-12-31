<?php

declare(strict_types=1);

namespace App\Web\Account\Requests;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AccessTokenRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(#[CurrentUser] User $user): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('personal_access_tokens', 'name')->where('tokenable_type', $user->getMorphClass())->where('tokenable_id', $user->getKey())],
            'workspace_id' => ['required', 'string'],
            'expiration' => ['required', Rule::in(array_map(strval(...), array_keys((array) __('access-tokens.expirations'))))],
            'permissions' => ['required', 'array', 'list'],
            'permissions.*' => ['string', Rule::in($user->grantableTokenPermissions($this->string('workspace_id')->toString()))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => mb_strtolower(__('access-tokens.form.name')),
            'workspace_id' => mb_strtolower(__('access-tokens.form.workspace')),
            'expiration' => mb_strtolower(__('access-tokens.form.expiration')),
            'permissions' => mb_strtolower(__('access-tokens.form.permissions')),
            'permissions.*' => mb_strtolower(__('access-tokens.form.permissions')),
        ];
    }
}
