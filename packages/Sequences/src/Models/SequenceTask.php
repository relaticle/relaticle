<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Models;

use App\Enums\CustomAttributes\TaskField;
use App\Models\CustomAttribute;
use App\Models\Task;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Context;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\Sequences\Actions\ChangeEnrollment;
use Relaticle\Sequences\Actions\LockAddress;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Models\Concerns\ScopedToWorkspace;

#[Fillable(['workspace_id', 'run_id', 'step_id', 'task_id', 'closed_at', 'cancellation_pending'])]
final class SequenceTask extends Model
{
    use ScopedToWorkspace;

    public static function lockForEdit(Task $task): ?self
    {
        $links = self::query()->where('workspace_id', $task->workspace_id)->where('task_id', $task->getKey());
        $enrollment = Enrollment::query()->whereIn('run_id', (clone $links)->select('run_id'));
        $found = (clone $enrollment)->first(['address', 'run_id']);
        if (! $found) {
            return null;
        }
        $lock = static function () use ($enrollment, $links): self {
            $enrollment->lockForUpdate()->firstOrFail()->run()->lockForUpdate()->firstOrFail();

            return $links->lockForUpdate()->firstOrFail();
        };

        // A change to this run already holds its rows, and the address key is never taken after them.
        return Context::getHidden(ChangeEnrollment::class) === $found->run_id
            ? $lock()
            : resolve(LockAddress::class)->execute($task->workspace_id, $found->address, $lock);
    }

    // One order for every open reminder of a workspace: the addresses, then the enrollments, the runs and the links.
    /** @return list<string> the tasks of the locked reminders */
    public static function lockOpen(string $workspaceId): array
    {
        $links = self::query()->where('workspace_id', $workspaceId)
            ->where(static fn (Builder $open): Builder => $open->whereNull('closed_at')->orWhere('cancellation_pending', true));
        $enrollments = Enrollment::query()->where('workspace_id', $workspaceId)->whereIn('run_id', (clone $links)->select('run_id'));
        foreach ((clone $enrollments)->whereNotNull('address')->distinct()->orderBy('address')->pluck('address') as $address) {
            resolve(LockAddress::class)->execute($workspaceId, $address, static fn (): null => null);
        }
        $runs = $enrollments->orderBy('id')->lockForUpdate()->pluck('run_id');
        Run::query()->where('workspace_id', $workspaceId)->whereKey($runs)->orderBy('id')->lockForUpdate()->pluck('id');

        return array_values($links->whereIn('run_id', $runs)->orderBy('task_id')->lockForUpdate()->pluck('task_id')->all());
    }

    public static function status(Task $task): ?OptionCategory
    {
        $status = CustomAttribute::query()->forEntity(Task::class)->where('code', TaskField::STATUS)->active()->with('options')->first();
        if (! $status) {
            return null;
        }

        return $status->options->firstWhere('id', $task->getCustomAttributeValue($status))?->settings->category;
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['closed_at' => 'immutable_datetime'];
    }
}
