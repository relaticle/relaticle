<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\Sequences\Data\PreparedStep;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

/**
 * @property self::REVIEW|self::QUEUED|self::SENDING|self::SENT|self::FAILED|self::UNCERTAIN|self::CANCELLED $state
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $handed_at
 */
#[Table('sequence_messages')]
#[Fillable(['workspace_id', 'run_id', 'step_id', 'revision', 'state', 'draft_id', 'email_id', 'approved_by', 'approved_at', 'handed_at', 'resend'])]
final class SequenceMessage extends Model
{
    use ScopedToWorkspace;

    public const string APPROVAL = 'approval';

    public const string OUTBOX = 'outbox';

    public const string REVIEW = 'review';

    public const string QUEUED = 'queued';

    public const string SENDING = 'sending';

    public const string SENT = 'sent';

    public const string FAILED = 'failed';

    public const string UNCERTAIN = 'uncertain';

    public const string CANCELLED = 'cancelled';

    // The approval of a draft is bound to this: the rendered text with its footer, the sender and the recipient.
    public static function revisionOf(PreparedStep $prepared, string $mailboxId, string $address): string
    {
        return hash('sha256', json_encode([$prepared->revision ?? $prepared->digest(), $mailboxId, $address], JSON_THROW_ON_ERROR));
    }

    public const int RECHECK_MINUTES = 15;

    // No run waits on the outbox without a time. The step is looked at again, and a look that finds nothing writes nothing.
    public static function recheckAt(): CarbonImmutable
    {
        return now()->addMinutes(self::RECHECK_MINUTES);
    }

    public function inOutbox(): bool
    {
        return in_array($this->state, [self::QUEUED, self::SENDING], true);
    }

    // An uncertain hold is the owner's to settle in whatever state the message was left, unless mail is on its way or has left.
    public function canBeSettled(): bool
    {
        return ! $this->inOutbox() && $this->state !== self::SENT;
    }

    /** @return BelongsTo<Email, $this> */
    public function email(): BelongsTo
    {
        return $this->belongsTo(Email::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['approved_at' => 'immutable_datetime', 'handed_at' => 'immutable_datetime', 'resend' => 'boolean'];
    }
}
