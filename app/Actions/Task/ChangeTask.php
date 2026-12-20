<?php

declare(strict_types=1);

namespace App\Actions\Task;

use App\Models\Task;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Actions\ChangeEnrollment;
use Relaticle\Sequences\Actions\ReconcileTask;
use Relaticle\Sequences\Models\SequenceTask;

final readonly class ChangeTask
{
    /**
     * @template T
     *
     * @param  Closure(Task): T  $change
     * @return T
     */
    public function execute(User $user, Task $task, Closure $change): mixed
    {
        return DB::transaction(static function () use ($user, $task, $change): mixed {
            $link = SequenceTask::lockForEdit($task);
            $locked = Task::query()->whereKey($task->getKey())->lockForUpdate()->firstOrFail();
            if (! $link instanceof SequenceTask || Context::getHidden(ChangeEnrollment::class) === $link->run_id || Context::getHidden(self::class) === $link->task_id) {
                return $change($locked);
            }

            $result = Context::scope(static fn (): mixed => $change($locked), hidden: [self::class => $link->task_id]);
            resolve(ReconcileTask::class)->execute($user, $locked);

            return $result;
        });
    }
}
