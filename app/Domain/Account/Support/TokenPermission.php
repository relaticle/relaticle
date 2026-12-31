<?php

declare(strict_types=1);

namespace App\Domain\Account\Support;

use App\Enums\EmailGrant;

final readonly class TokenPermission
{
    public static function label(string $permission): string
    {
        return EmailGrant::tryFrom($permission)?->label() ?? match ($permission) {
            '*' => __('access-tokens.permissions.all'),
            'read' => __('access-tokens.permissions.read'),
            'create' => __('access-tokens.permissions.create'),
            'update' => __('access-tokens.permissions.update'),
            'delete' => __('access-tokens.permissions.delete'),
            default => ucfirst($permission),
        };
    }
}
