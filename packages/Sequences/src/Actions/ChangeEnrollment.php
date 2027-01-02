<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Contracts\Entitlements;
use App\Models\Scopes\WorkspaceScope;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentSource;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Execution\Models\RunEvent;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;

final readonly class ChangeEnrollment
{
    public function __construct(private EnrollmentPreviewQuery $previews, private Entitlements $entitlements, private LockAddress $address) {}

    /** @param Closure(Enrollment, User): void $change */
    public function execute(User $user, Enrollment $enrollment, ?string $stepId, string $requestId, string $event, Closure $change,
        ?int $revision = null, ?string $detail = null, ?CarbonImmutable $attemptedAt = null): void
    {
        $this->address->execute($enrollment->workspace_id, $enrollment->address, fn () => DB::transaction(function () use ($user, $enrollment, $stepId, $requestId, $event, $change, $revision, $detail, $attemptedAt): void {
            $workspace = $user->currentWorkspace;
            $actor = User::query()->memberOf($workspace)->find($user->id);
            $actor?->setRelation('currentWorkspace', $workspace);
            abort_unless($actor instanceof User, 403);
            // An assignee may hold a step of a sequence they cannot see, so changeableBy() decides and not visibleTo().
            $row = Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)
                ->withLiveTarget()->lockForUpdate()->findOrFail($enrollment->id);
            abort_unless($row->changeableBy($actor, $event), 403);
            $run = $row->run()->lockForUpdate()->firstOrFail();
            $row->setRelation('run', $run);
            Validator::make(['request' => $requestId], ['request' => ['required', 'max:255']])->validate();
            $key = RunEvent::commandKey($actor->id, $requestId);
            $intent = hash('sha256', json_encode([$event, $stepId, $detail, $attemptedAt], JSON_THROW_ON_ERROR));
            $prior = $run->events()->where('event_key', $key)->first();
            if ($prior) {
                if ($prior->intent !== $intent) {
                    throw ValidationException::withMessages(['request' => __('sequences::work.stale')]);
                }

                return;
            }
            if ($row->ended_at || ($stepId !== null && $run->step_id !== $stepId)
                || ($revision !== null && $run->events()->count() !== $revision)) {
                throw ValidationException::withMessages(['stale' => __('sequences::work.stale')]);
            }
            if (! in_array($event, ['paused', 'stopped', 'opted_out', 'bounced', RecordContact::EVENT, ...array_values(Enrollment::EXITS)], true)) {
                $this->checkAccess($actor, $row, $event);
            }

            $current = $run->step_id;
            Context::scope(static function () use ($change, $row, $actor): void {
                $change($row, $actor);
            }, hidden: [self::class => $run->id]);
            $run->events()->create([
                'workspace_id' => $workspace->id, 'step_id' => $current, 'event_key' => $key, 'intent' => $intent,
                'actor_id' => $actor->id, 'source' => CurrentSource::get()->value, 'reason' => $event,
                'detail' => $detail, 'occurred_at' => $attemptedAt?->utc() ?? now(),
            ]);
        }));
    }

    private function checkAccess(User $actor, Enrollment $row, string $event): void
    {
        $workspace = $actor->currentWorkspace->fresh()->loadMissing('subscriptions');
        $owner = User::query()->memberOf($workspace)->find($row->owner_id);
        $owner?->setRelation('currentWorkspace', $workspace);
        if (! $this->entitlements->allowsSequences($workspace) || ! $owner?->can('create', Task::class)
            || ! $this->previews->matchesAudience($actor, $row)
            || ($event !== 'reassigned' && ! User::query()->memberOf($workspace)->whereKey($row->assignee($row->remaining($row->definition())[0]))->exists())) {
            throw ValidationException::withMessages(['hold' => __('sequences::work.hold')]);
        }
    }
}
