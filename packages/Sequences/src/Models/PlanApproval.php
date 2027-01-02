<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Sequences\Data\PlanTerms;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

/**
 * @property array<string, mixed> $terms
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable $created_at
 */
#[Table('sequence_plan_approvals')]
#[Fillable(['workspace_id', 'sequence_id', 'version_id', 'activated_by', 'digest', 'terms', 'revoked_at', 'revoked_by'])]
final class PlanApproval extends Model
{
    use ScopedToWorkspace;

    public function reviewed(): PlanTerms
    {
        return PlanTerms::fromArray($this->terms);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['terms' => 'array', 'revoked_at' => 'immutable_datetime'];
    }
}
