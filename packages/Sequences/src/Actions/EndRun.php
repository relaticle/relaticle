<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Models\Enrollment;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

final readonly class EndRun
{
    public function __construct(private CancelRunMail $cancel, private CloseReminder $close) {}

    // Ends a run without a person. The caller holds the enrollment and the run row.
    /** @param array{event_key: string, source: string, reason: string, actor_id?: ?string} $event */
    public function execute(Workspace $workspace, Enrollment $row, string $state, array $event): void
    {
        $step = $row->run->step_id;
        $this->cancel->execute($row->run);
        $this->closeReminder($workspace, $row);
        $row->end($state);
        $row->run->events()->create(['workspace_id' => $workspace->id, 'step_id' => $step, 'occurred_at' => now(), ...$event]);
    }

    private function closeReminder(Workspace $workspace, Enrollment $row): void
    {
        $owner = User::query()->memberOf($workspace)->find($row->owner_id);
        try {
            throw_unless($owner, AuthorizationException::class);
            $owner->forceFill(['current_workspace_id' => $workspace->id])->setRelation('currentWorkspace', $workspace);
            Auth::guard('web')->setUser($owner);
            DB::transaction(fn () => Context::scope(fn () => $this->close->execute($owner, $row, false), hidden: [ChangeEnrollment::class => $row->run_id]));
        } catch (Throwable $e) {
            report_unless($e instanceof AuthorizationException || $e instanceof ValidationException || $e instanceof HttpException, $e);
            $row->reminders()->whereNull('closed_at')->where('step_id', $row->run->step_id)->update(['closed_at' => now(), 'cancellation_pending' => true]);
        }
    }
}
