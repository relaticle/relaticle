<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Task;
use App\Models\User;
use App\Support\CurrentSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\EmailIntegrationServiceProvider;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Services\MicrosoftGraphMailService;
use Relaticle\Sequences\Jobs\ProcessSignalJob;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\RunMessage;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceSignal;
use Relaticle\Sequences\Queries\LinkableMessagesQuery;

final readonly class LinkRunMessage
{
    public function __construct(private LinkableMessagesQuery $messages) {}

    public function execute(User $user, Enrollment $enrollment, string $emailId): void
    {
        abort_unless(EmailIntegrationServiceProvider::enabled(), 404);
        DB::transaction(function () use ($user, $enrollment, $emailId): void {
            $workspace = $user->currentWorkspace;
            $actor = User::query()->memberOf($workspace)->find($user->id);
            $actor?->setRelation('currentWorkspace', $workspace);
            abort_unless($actor && $actor->can('create', Task::class), 403);
            $seen = Enrollment::query()->visibleTo($actor)->findOrFail($enrollment->id);
            $email = $seen->address ? $this->messages->find($actor, $seen, $emailId) : null;
            if (! $email instanceof Email) {
                throw ValidationException::withMessages(['link' => __('sequences::progress.link_refused')]);
            }

            $row = Enrollment::query()->visibleTo($actor)->lockForUpdate()->findOrFail($enrollment->id);
            abort_unless($row->owner_id === $actor->id && $actor->can('update', Sequence::query()->findOrFail($row->sequence_id)), 403);
            $run = $row->run()->lockForUpdate()->firstOrFail();
            if ($row->ended_at || $run->state === 'pending' || $row->address !== $seen->address) {
                throw ValidationException::withMessages(['stale' => __('sequences::work.stale')]);
            }

            $link = RunMessage::query()->firstOrCreate(['run_id' => $run->id, 'email_id' => $email->id], [
                'workspace_id' => $workspace->id, 'step_id' => $run->step_id, 'source' => RunMessage::LINKED, 'actor_id' => $actor->id, 'created_at' => now(),
            ]);
            if ($link->wasRecentlyCreated) {
                $run->events()->create([
                    'workspace_id' => $workspace->id, 'step_id' => $run->step_id, 'event_key' => "link:$email->id", 'actor_id' => $actor->id,
                    'source' => CurrentSource::get()->value, 'reason' => 'linked', 'detail' => $email->id, 'occurred_at' => now(),
                ]);
            }
            // A worker locks this run before it reads links, so each reply it finished without this link is visible by now.
            foreach ($this->reopenReplies($row, $email) as $id) {
                ProcessSignalJob::push($workspace->id, $id);
            }
        });
    }

    /** @return list<string> */
    private function reopenReplies(Enrollment $row, Email $email): array
    {
        if (blank($email->thread_id) || str_starts_with($email->thread_id, MicrosoftGraphMailService::PENDING_THREAD_ID_PREFIX)) {
            return [];
        }

        $replies = SequenceSignal::query()->where('workspace_id', $row->workspace_id)->where('kind', SequenceSignal::REPLY)->whereNotNull('processed_at');
        $ids = (clone $replies)->where('data->thread_id', $email->thread_id)->where('data->account_id', $email->connected_account_id)
            ->where('data->from', $row->address)->where('occurred_at', '>', $email->sent_at)->where('occurred_at', '>=', $row->created_at)->pluck('id')->all();
        $replies->whereKey($ids)->update(['processed_at' => null, 'attempts' => 0, 'attempted_at' => null]);

        return array_values($ids);
    }
}
