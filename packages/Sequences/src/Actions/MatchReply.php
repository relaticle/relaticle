<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use Illuminate\Database\Eloquent\Collection;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Services\MicrosoftGraphMailService;
use Relaticle\Sequences\Execution\Models\RunEvent;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\RunMessage;
use Relaticle\Sequences\Models\SequenceSignal;

final readonly class MatchReply
{
    public const string NEW_EMAIL = 'new_email';

    public const string AUTOMATIC = 'automatic';

    /** @return array<string, ?string> by enrollment id: null where the email answers the run, else what is unclear about it */
    public function execute(SequenceSignal $signal): array
    {
        $data = $signal->data;
        // Locking the candidates first makes this read wait for a link that is being committed to one of them.
        $rows = Enrollment::query()->listeningAt($signal->occurred_at)->where('address', $data['from'])->orderBy('id')->lockForUpdate()->get()->load('run');
        [$ended, $open] = $rows->partition(static fn (Enrollment $row): bool => $row->ended_at !== null);

        $linked = $this->linked($signal, $open, $data['thread_id']);
        $doubts = $linked->isNotEmpty()
            ? $linked->mapWithKeys(fn (Enrollment $row): array => [$row->id => match (true) {
                $data['automatic'] => self::AUTOMATIC,
                $linked->count() > 1 => 'ambiguous',
                $this->dismissed($row, $signal) => self::NEW_EMAIL,
                default => null,
            }])->all()
            : $this->unlinked($signal, $open);
        if ($doubts !== [] || $data['automatic']) {
            return $doubts;
        }

        // Nobody can be asked about a run that is over, so of several in one conversation the newest counts.
        $late = $this->linked($signal, $ended, $data['thread_id'])->sortBy('ended_at')->last();

        return $late instanceof Enrollment ? [$late->id => null] : [];
    }

    /**
     * An email outside every linked conversation asks only the runs of the person whose mailbox it reached.
     *
     * @param  Collection<int, Enrollment>  $open
     * @return array<string, string>
     */
    private function unlinked(SequenceSignal $signal, Collection $open): array
    {
        $doubt = $signal->data['automatic'] ? self::AUTOMATIC : null;
        $unnamed = $this->linked($signal, $open, MicrosoftGraphMailService::PENDING_THREAD_ID_PREFIX.'%');
        $own = $signal->data['bulk'] ? new Collection : $open->filter(static fn (Enrollment $row): bool => $row->owner_id === $signal->data['user_id'] && $row->run->state !== 'pending');

        return [
            ...$own->mapWithKeys(static fn (Enrollment $row): array => [$row->id => $doubt ?? self::NEW_EMAIL])->all(),
            ...$unnamed->mapWithKeys(static fn (Enrollment $row): array => [$row->id => $doubt ?? 'conversation'])->all(),
        ];
    }

    /**
     * @param  Collection<int, Enrollment>  $rows
     * @return Collection<int, Enrollment>
     */
    private function linked(SequenceSignal $signal, Collection $rows, string $thread): Collection
    {
        $runs = RunMessage::query()->whereIn('run_id', $rows->pluck('run_id'))
            ->whereIn('email_id', Email::query()->select('id')
                ->where('workspace_id', $signal->workspace_id)->where('connected_account_id', $signal->data['account_id'])
                ->where('direction', EmailDirection::OUTBOUND)->where('sent_at', '<', $signal->occurred_at)
                ->where('thread_id', str_ends_with($thread, '%') ? 'like' : '=', $thread))->pluck('run_id');

        return $rows->whereIn('run_id', $runs);
    }

    // The owner said an earlier email of this conversation is not about the run, so a later one asks again.
    private function dismissed(Enrollment $row, SequenceSignal $signal): bool
    {
        $asked = RunEvent::query()->where('run_id', $row->run_id)->where('reason', 'match')->where('detail', self::NEW_EMAIL)
            ->whereIn('event_key', SequenceSignal::query()->selectRaw("'signal:' || id")->where('kind', SequenceSignal::REPLY)->whereKeyNot($signal->id)
                ->where('data->account_id', $signal->data['account_id'])->where('data->thread_id', $signal->data['thread_id']))->min('id');

        return $asked !== null && RunEvent::query()->where('run_id', $row->run_id)->dismissing($asked)->exists();
    }
}
