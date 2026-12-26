<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models;

use App\Enums\CrmEntity;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

/**
 * @property array{event: string, field: ?string, from: ?string, to: ?string, source: string, actor_id: ?string, reasons?: list<string>} $detail
 * @property CarbonImmutable $matched_at
 * @property CarbonImmutable|null $resolved_at
 */
#[Table('sequence_proposals')]
#[Fillable([
    'workspace_id', 'sequence_id', 'version_id', 'signal_id', 'target_type', 'target_id', 'recipient_id', 'state', 'unclear',
    'detail', 'enrollment_id', 'resolved_by', 'resolved_at', 'matched_at',
])]
final class Proposal extends Model
{
    use ScopedToWorkspace;

    public const string OPEN = 'open';

    public const string ACCEPTED = 'accepted';

    public const string DISMISSED = 'dismissed';

    public const string STARTED = 'started';

    /** @var list<string> */
    public const array UNCLEAR = ['recipient', 'preview', 'overlap', 'restart', 'filter', 'changed'];

    /** @return MorphTo<Model, $this> */
    public function target(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<People, $this> */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(People::class);
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        abort_unless($user->can('viewAny', Sequence::class), 403);
        $query->withoutGlobalScope(WorkspaceScope::class)->where('sequence_proposals.workspace_id', $user->currentWorkspace->id)
            ->whereIn('sequence_proposals.sequence_id', Sequence::query()->visibleTo($user)->select('sequences.id'))
            ->whereHasMorph('target', array_column(CrmEntity::linkable(), 'value'), static fn (Builder $record): Builder => $record
                ->withoutGlobalScope(WorkspaceScope::class)->whereColumn($record->qualifyColumn('workspace_id'), 'sequence_proposals.workspace_id'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['detail' => 'array', 'matched_at' => 'immutable_datetime', 'resolved_at' => 'immutable_datetime'];
    }
}
