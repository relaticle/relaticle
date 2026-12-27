<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

/**
 * @property self::REPLY|self::MEETING|self::STAGE|self::BOUNCE|self::ENTRY|self::SENT $kind
 * @property array<string, mixed> $data
 * @property array<string, string>|null $outcomes
 * @property CarbonImmutable $occurred_at
 */
#[Table('sequence_signals', timestamps: false)]
#[Fillable(['workspace_id', 'kind', 'event_id', 'source', 'actor_id', 'data', 'attempts', 'occurred_at', 'attempted_at', 'processed_at', 'created_at', 'outcomes'])]
final class SequenceSignal extends Model
{
    use ScopedToWorkspace;

    public const string REPLY = 'reply';

    public const string MEETING = 'meeting';

    public const string STAGE = 'stage';

    public const string BOUNCE = 'bounce';

    public const string ENTRY = 'entry';

    public const string SENT = 'sent';

    public const int MAX_ATTEMPTS = 5;

    // What a member is asked about an incoming email or meeting that may belong to a run.
    public static function question(string $kind, string $doubt): string
    {
        return (string) __($doubt === 'new_email' ? 'sequences::endings.new_email_hint' : "sequences::progress.match_{$kind}_$doubt");
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'array', 'outcomes' => 'array', 'occurred_at' => 'immutable_datetime', 'attempted_at' => 'immutable_datetime', 'processed_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
