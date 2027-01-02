<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

#[Table('sequence_run_messages', timestamps: false)]
#[Fillable(['workspace_id', 'run_id', 'step_id', 'email_id', 'source', 'actor_id', 'created_at'])]
final class RunMessage extends Model
{
    use ScopedToWorkspace;

    public const string LINKED = 'linked';

    public const string SENT = 'sent';

    /** @return BelongsTo<Email, $this> */
    public function email(): BelongsTo
    {
        return $this->belongsTo(Email::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
