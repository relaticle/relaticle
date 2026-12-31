<?php

declare(strict_types=1);

namespace App\Domain\Account\Actions;

use App\Models\User;
use Illuminate\Validation\ValidationException;

final readonly class CreateAccessToken
{
    /**
     * @param  list<string>  $permissions
     * @return string the token, which is readable only now
     */
    public function execute(User $user, string $name, string $workspaceId, array $permissions, int $days): string
    {
        if ($user->allWorkspaces()->doesntContain('id', $workspaceId)) {
            throw ValidationException::withMessages(['workspace_id' => __('access-tokens.notifications.workspace_not_member')]);
        }

        $token = $user->createToken(
            $name,
            array_values(array_intersect($permissions, $user->grantableTokenPermissions($workspaceId))),
            $days > 0 ? now()->addDays($days) : null,
            $workspaceId,
        );

        return explode('|', $token->plainTextToken, 2)[1];
    }
}
