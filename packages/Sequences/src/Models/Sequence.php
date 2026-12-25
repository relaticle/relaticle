<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models;

use App\Enums\WorkspaceCapability;
use App\Models\Concerns\HasWorkspace;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Enums\SequenceAccess;
use Relaticle\Sequences\Policies\SequencePolicy;
use Relaticle\Sequences\Queries\AuthorityQuery;

/**
 * @property Definition $draft
 * @property SequenceAccess $access
 */
#[ScopedBy(WorkspaceScope::class)]
#[UsePolicy(SequencePolicy::class)]
#[Fillable(['workspace_id', 'author_id', 'name', 'revision', 'draft', 'published_version_id', 'enabled', 'description', 'archived_at', 'access'])]
final class Sequence extends Model
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    use HasUlids;
    use HasWorkspace;

    public const int NAME_MAX_LENGTH = 255;

    public const int DESCRIPTION_MAX_LENGTH = 1000;

    /** @var array<string, string> */
    protected $attributes = ['access' => SequenceAccess::Edit->value];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['draft' => Definition::class, 'enabled' => 'boolean', 'archived_at' => 'immutable_datetime', 'access' => SequenceAccess::class];
    }

    /** @return BelongsTo<SequenceVersion, $this> */
    public function publishedVersion(): BelongsTo
    {
        return $this->belongsTo(SequenceVersion::class);
    }

    public function hasUnpublishedChanges(): bool
    {
        return $this->publishedVersion?->definition->toArray() !== $this->draft->toArray();
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<SequenceMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(SequenceMember::class)->withoutGlobalScope(WorkspaceScope::class);
    }

    // Owners, admins and the author always edit. A member row only adds to what everyone in the workspace has.
    public function accessFor(User $user): SequenceAccess
    {
        if (! $user->hasWorkspaceCapability($this->workspace_id, WorkspaceCapability::RecordsView)) {
            return SequenceAccess::None;
        }
        if ($this->author_id === $user->getKey() || $user->hasWorkspaceCapability($this->workspace_id, AuthorityQuery::ACTIVATES)) {
            return SequenceAccess::Edit;
        }
        $granted = $this->members->firstWhere('user_id', $user->getKey())->access ?? SequenceAccess::None;

        return $granted->covers($this->access) ? $granted : $this->access;
    }

    /**
     * The sequences of the user's workspace that accessFor() lets them see.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        abort_unless($user->can('viewAny', self::class), 403);
        $workspaceId = $user->currentWorkspace->getKey();
        $query->withoutGlobalScope(WorkspaceScope::class)->where($query->qualifyColumn('workspace_id'), $workspaceId);
        if ($user->hasWorkspaceCapability($workspaceId, AuthorityQuery::ACTIVATES)) {
            return;
        }
        $query->where(static fn (Builder $open): Builder => $open
            ->where($open->qualifyColumn('access'), '!=', SequenceAccess::None)
            ->orWhere($open->qualifyColumn('author_id'), $user->getKey())
            ->orWhereHas('members', static fn (Builder $member): Builder => $member
                ->where('user_id', $user->getKey())->where('access', '!=', SequenceAccess::None)));
    }
}
