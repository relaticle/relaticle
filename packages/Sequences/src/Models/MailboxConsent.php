<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

/**
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable $created_at
 */
#[Table('sequence_mailbox_consents')]
#[Fillable(['workspace_id', 'sequence_id', 'connected_account_id', 'user_id', 'revoked_at', 'revoked_by'])]
final class MailboxConsent extends Model
{
    use ScopedToWorkspace;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['revoked_at' => 'immutable_datetime'];
    }
}
