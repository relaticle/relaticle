<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Relaticle\Sequences\Enums\SequenceAccess;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

/** @property SequenceAccess $access */
#[Fillable(['workspace_id', 'sequence_id', 'user_id', 'access'])]
final class SequenceMember extends Model
{
    use ScopedToWorkspace;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['access' => SequenceAccess::class];
    }
}
