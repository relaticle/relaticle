<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

/**
 * @property self::REPLY|self::MEETING|self::STAGE|self::BOUNCE $kind
 * @property array<string, mixed> $data
 */
#[Table('sequence_signals', timestamps: false)]
#[Fillable(['workspace_id', 'kind', 'event_id', 'source', 'actor_id', 'data', 'attempts', 'occurred_at', 'attempted_at', 'processed_at', 'created_at'])]
final class SequenceSignal extends Model
{
    use ScopedToWorkspace;

    public const string REPLY = 'reply';

    public const string MEETING = 'meeting';

    public const string STAGE = 'stage';

    public const string BOUNCE = 'bounce';

    public const int MAX_ATTEMPTS = 5;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'array', 'occurred_at' => 'immutable_datetime', 'attempted_at' => 'immutable_datetime', 'processed_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
