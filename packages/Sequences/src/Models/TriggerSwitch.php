<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Relaticle\Sequences\Data\Trigger;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

/**
 * @property string $owner_id
 * @property string $entity
 * @property string|null $automatic_by
 * @property CarbonImmutable $live_since
 * @property CarbonImmutable|null $automatic_at
 * @property CarbonImmutable|null $off_at
 */
#[Table('sequence_trigger_switches')]
#[Fillable([
    'workspace_id', 'sequence_id', 'version_id', 'entity', 'event', 'field', 'value', 'imports', 'mailbox',
    'owner_id', 'live_since', 'automatic_by', 'automatic_at', 'off_at', 'off_by',
])]
final class TriggerSwitch extends Model
{
    use ScopedToWorkspace;

    public function mode(): string
    {
        return match (true) {
            $this->off_at !== null => Trigger::OFF,
            $this->automatic_by !== null && $this->automatic_at !== null => Trigger::AUTOMATIC,
            default => Trigger::REVIEW,
        };
    }

    // A withdrawn choice keeps who made it and loses its time, until someone chooses to start by itself again.
    public function fellBack(): bool
    {
        return $this->off_at === null && $this->automatic_by !== null && $this->automatic_at === null;
    }

    // On, for the version its sequence publishes, while that sequence accepts starts.
    /** @param Builder<self> $query */
    #[Scope]
    protected function live(Builder $query): void
    {
        $query->whereNull('off_at')->whereExists(static fn (QueryBuilder $sequence): QueryBuilder => $sequence->from('sequences')
            ->whereColumn('sequences.id', 'sequence_trigger_switches.sequence_id')
            ->whereColumn('sequences.published_version_id', 'sequence_trigger_switches.version_id')->where('sequences.enabled', true));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['imports' => 'boolean', 'mailbox' => 'boolean', 'live_since' => 'immutable_datetime', 'automatic_at' => 'immutable_datetime', 'off_at' => 'immutable_datetime'];
    }
}
