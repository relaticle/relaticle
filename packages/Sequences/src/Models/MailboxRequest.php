<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

/**
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable $created_at
 */
#[Table('sequence_mailbox_requests')]
#[Fillable(['workspace_id', 'sequence_id', 'connected_account_id', 'owner_id', 'requester_id', 'status', 'decided_at', 'decided_by'])]
final class MailboxRequest extends Model
{
    use ScopedToWorkspace;

    public const string PENDING = 'pending';

    public const string ALLOWED = 'allowed';

    public const string DENIED = 'denied';

    /** @return BelongsTo<Sequence, $this> */
    public function sequence(): BelongsTo
    {
        return $this->belongsTo(Sequence::class);
    }

    /** @return BelongsTo<ConnectedAccount, $this> */
    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(ConnectedAccount::class, 'connected_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['decided_at' => 'immutable_datetime'];
    }
}
