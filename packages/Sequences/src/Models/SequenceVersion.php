<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models;

use App\Models\Concerns\HasWorkspace;
use App\Models\Scopes\WorkspaceScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Relaticle\Sequences\Data\Definition;

/** @property Definition $definition */
#[ScopedBy(WorkspaceScope::class)]
#[Fillable(['workspace_id', 'sequence_id', 'publisher_id', 'ordinal', 'definition'])]
final class SequenceVersion extends Model
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    use HasUlids;
    use HasWorkspace;

    protected static function booted(): void
    {
        self::updating(static fn (): never => throw new LogicException('Published sequence versions cannot change.'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['definition' => Definition::class];
    }

    /** @return BelongsTo<Sequence, $this> */
    public function sequence(): BelongsTo
    {
        return $this->belongsTo(Sequence::class);
    }
}
