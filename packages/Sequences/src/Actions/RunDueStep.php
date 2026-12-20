<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Contracts\Entitlements;
use App\Enums\CreationSource;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentSource;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Exceptions\ReminderBlocked;
use Relaticle\Sequences\Execution\Actions\AdvanceRun;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Models\Enrollment;
use Throwable;

final readonly class RunDueStep
{
    public function __construct(
        private CurrentWorkspace $current,
        private Entitlements $entitlements,
        private OpenReminder $open,
        private AdvanceRun $advance,
    ) {}

    public function execute(string $workspaceId, string $runId, string $stepId): void
    {
        $workspace = Workspace::query()->find($workspaceId);
        if (! $workspace) {
            return;
        }

        $this->current->within($workspace, function () use ($workspace, $runId, $stepId): void {
            $default = Auth::getDefaultDriver();
            $guard = Auth::guard('web');
            $previous = $guard->hasUser() ? $guard->user() : null;
            $tenant = Filament::getTenant();
            try {
                Auth::shouldUse('web');
                // Custom attribute value keys prefer the panel tenant over the field's own workspace.
                Filament::setTenant($workspace, isQuiet: true);
                CurrentSource::during(CreationSource::SYSTEM, function () use ($workspace, $runId, $stepId): void {
                    DB::transaction(function () use ($workspace, $runId, $stepId): void {
                        $row = Enrollment::query()->where('run_id', $runId)->whereNull('ended_at')->lockForUpdate()->first();
                        $run = $row?->run()->due()->where('step_id', $stepId)->lockForUpdate()->first();
                        if ($row && $run) {
                            $this->attempt($workspace, $row, $run);
                        }
                    });
                });
            } finally {
                Filament::setTenant($tenant, isQuiet: true);
                Auth::shouldUse($default);
                $previous ? $guard->setUser($previous) : $guard->forgetUser();
            }
        });
    }

    private function attempt(Workspace $workspace, Enrollment $row, Run $run): void
    {
        try {
            // Roll back the whole reminder without releasing the run lock needed to schedule its retry.
            $expiry = DB::transaction(function () use ($workspace, $row, $run): ?CarbonImmutable {
                throw_unless($this->entitlements->allowsAccess($workspace->refresh()->loadMissing('subscriptions')), ReminderBlocked::class, 'workspace');

                $owner = User::query()->memberOf($workspace)->find($row->owner_id);
                throw_unless($owner, AuthorizationException::class);
                $owner->forceFill(['current_workspace_id' => $workspace->id])->setRelation('currentWorkspace', $workspace);
                Auth::guard('web')->setUser($owner);

                return $this->open->execute($owner, $row, $run);
            });
        } catch (AuthorizationException|ValidationException|ReminderBlocked $error) {
            $reason = $error instanceof ReminderBlocked ? $error->reason : 'access';
            $this->advance->execute($run, $run->step_id, "blocked:$reason:".Str::ulid(), 'blocked', now(), null);

            return;
        } catch (Throwable $error) {
            report($error);
            $this->advance->execute($run, $run->step_id, 'attempt:'.Str::ulid(), 'failed', now(), null);

            return;
        }

        $this->advance->execute($run, $run->step_id, "open:$run->step_id", 'opened', now(), $expiry);
    }
}
