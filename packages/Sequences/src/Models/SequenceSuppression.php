<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models;

use App\Casts\AsCanonicalEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

/**
 * @property self::UNSUBSCRIBED|self::OPTED_OUT|self::BOUNCED $reason
 */
#[Table('sequence_suppressions', timestamps: false)]
#[Fillable(['workspace_id', 'address', 'reason', 'event_id', 'recorded_by', 'created_at', 'lifted_by', 'lifted_at'])]
final class SequenceSuppression extends Model
{
    use ScopedToWorkspace;

    public const string UNSUBSCRIBED = 'unsubscribed';

    public const string OPTED_OUT = 'opted_out';

    public const string BOUNCED = 'bounced';

    /** @param Builder<self> $query */
    #[Scope]
    protected function live(Builder $query): void
    {
        $query->whereNull('lifted_at');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['address' => AsCanonicalEmail::class, 'created_at' => 'immutable_datetime', 'lifted_at' => 'immutable_datetime'];
    }
}
