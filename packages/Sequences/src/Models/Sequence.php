<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models;

use App\Models\Concerns\HasWorkspace;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Policies\SequencePolicy;

/** @property Definition $draft */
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

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['draft' => Definition::class, 'enabled' => 'boolean', 'archived_at' => 'immutable_datetime'];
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
}
