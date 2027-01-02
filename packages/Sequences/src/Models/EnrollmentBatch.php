<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Sequences\Data\BatchInput;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

/**
 * @property BatchInput $input
 * @property int $total
 * @property int $started
 * @property int $review
 * @property int $skipped
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $finished_at
 */
#[Table('sequence_enrollment_batches')]
#[Fillable(['id', 'workspace_id', 'sequence_id', 'version_id', 'user_id', 'input', 'total', 'started', 'review', 'skipped', 'finished_at'])]
final class EnrollmentBatch extends Model
{
    use ScopedToWorkspace;

    public const int MAX_RECORDS = 1000;

    public const int GROUP = 25;

    /** The days a batch asks for the choices that are left. */
    public const int REVIEW_DAYS = 14;

    // The same record of the same batch always asks under the same id, so a job that runs again starts nobody twice.
    public function requestId(string $recordId): string
    {
        return "batch:$this->id:$recordId";
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['input' => BatchInput::class, 'finished_at' => 'immutable_datetime'];
    }
}
