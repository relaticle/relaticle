<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models\Concerns;

use App\Models\Concerns\HasWorkspace;
use App\Models\Scopes\WorkspaceScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

#[ScopedBy(WorkspaceScope::class)]
trait ScopedToWorkspace
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    use HasUlids;
    use HasWorkspace;
}
