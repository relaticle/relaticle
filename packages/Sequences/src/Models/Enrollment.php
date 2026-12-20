<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models;

use App\Casts\AsCanonicalEmail;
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
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Data\EnrollmentInput;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

/**
 * @property array<string, string>|null $assignments
 * @property array<string, array<string, mixed>> $overrides
 * @property array<string, string|null> $protected_values
 */
#[Table('sequence_enrollments')]
#[Fillable([
    'workspace_id', 'sequence_id', 'run_id', 'source_type', 'source_id', 'target_type', 'target_id', 'recipient_id',
    'owner_id', 'address', 'overrides', 'protected_values', 'ended_at', 'assignments',
])]
final class Enrollment extends Model
{
    use ScopedToWorkspace;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['address' => AsCanonicalEmail::class, 'overrides' => 'array', 'protected_values' => 'array', 'ended_at' => 'immutable_datetime', 'assignments' => 'array'];
    }

    /** @return HasMany<SequenceTask, $this> */
    public function reminders(): HasMany
    {
        return $this->hasMany(SequenceTask::class, 'run_id', 'run_id');
    }

    public function assignee(Step $step): ?string
    {
        return $this->assignments[$step->id] ?? $step->assigneeId ?? $this->owner_id;
    }

    public function expiryAt(Step $step, ?Step $next): ?CarbonImmutable
    {
        return $step->canExpire() && $next instanceof Step ? $this->run->steps()->where('step_id', $next->id)->sole()->planned_at : null;
    }

    public function pauseForDeparture(): void
    {
        $this->run->transition('paused');
        $this->run->events()->create([
            'workspace_id' => $this->workspace_id, 'step_id' => $this->run->step_id, 'event_key' => 'departed:'.Str::ulid(),
            'source' => 'system', 'reason' => 'departed', 'occurred_at' => now(),
        ]);
    }

    public function definition(): Definition
    {
        return SequenceVersion::query()->where('sequence_id', $this->sequence_id)->findOrFail($this->run->version_id)->definition;
    }

    /** @return non-empty-list<Step> */
    public function remaining(Definition $definition): array
    {
        $steps = $this->input()->steps($definition);
        $index = array_search($this->run->step_id, array_column($steps, 'id'), true);
        abort_if($index === false, 409);

        return [$steps[$index], ...array_slice($steps, $index + 1)];
    }

    /** @return BelongsTo<Run, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class);
    }

    /** @return MorphTo<Model, $this> */
    public function target(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return MorphTo<Model, $this> */
    public function source(): MorphTo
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
        $workspaceId = $user->currentWorkspace->id;
        $bound = static fn (Builder $query): Builder => $query->withoutGlobalScope(WorkspaceScope::class)->where($query->qualifyColumn('workspace_id'), $workspaceId);
        $bound($query)->whereHasMorph('target', array_column(CrmEntity::linkable(), 'value'), $bound)
            ->where(static fn (Builder $query): Builder => $query->whereNull('recipient_id')->orWhereHas('recipient', $bound))
            ->whereHas('run', $bound);
    }

    public function input(): EnrollmentInput
    {
        return new EnrollmentInput(CrmEntity::from($this->target_type), $this->target_id, "$this->target_type:$this->target_id",
            $this->recipient_id, $this->address, $this->owner_id, $this->overrides);
    }
}
