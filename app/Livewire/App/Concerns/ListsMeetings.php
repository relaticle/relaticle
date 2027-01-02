<?php

declare(strict_types=1);

namespace App\Livewire\App\Concerns;

use App\Features\EmailIntegration;
use App\Support\IconPath;
use Illuminate\Support\Collection;
use Laravel\Pennant\Feature;
use Livewire\Attributes\Async;
use Livewire\Attributes\Renderless;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Models\MeetingAttendee;
use Relaticle\EmailIntegration\Services\ListMeetingsForDay;
use Relaticle\EmailIntegration\Services\MeetingAttendeePresenter;
use Relaticle\EmailIntegration\Services\MeetingRespondentResolver;
use Relaticle\EmailIntegration\Services\MeetingTimePresenter;

/**
 * @phpstan-type MeetingRow array{key: string, kind: 'meeting', type: 'meeting', id: string, name: string, icon: string, hint: string, isPast: bool}
 */
trait ListsMeetings
{
    private const int MEETING_LIMIT = 3;

    /**
     * @return list<MeetingRow>
     */
    #[Async]
    #[Renderless]
    public function meetings(): array
    {
        if (! $this->hasCalendar()) {
            return [];
        }

        $user = $this->authUser();
        $meetings = resolve(ListMeetingsForDay::class);

        return [
            ...$this->meetingRows($meetings->upcoming($user, self::MEETING_LIMIT), isPast: false),
            ...$this->meetingRows($meetings->recent($user, self::MEETING_LIMIT), isPast: true),
        ];
    }

    abstract private function visibleMeeting(string $id): ?Meeting;

    protected function hasCalendar(): bool
    {
        return Feature::active(EmailIntegration::class)
            && ConnectedAccount::hasActiveFor($this->authUser(), $this->authUser()->currentWorkspace);
    }

    /**
     * @param  Collection<int, Meeting>  $meetings
     * @return list<MeetingRow>
     */
    private function meetingRows(Collection $meetings, bool $isPast): array
    {
        /** @var list<MeetingRow> */
        return $meetings->map(function (Meeting $meeting) use ($isPast): array {
            $time = resolve(MeetingTimePresenter::class)->present($meeting, $this->authUser()->effectiveTimezone());

            return [
                'key' => "meeting:{$meeting->getKey()}",
                'kind' => 'meeting',
                'type' => 'meeting',
                'id' => (string) $meeting->getKey(),
                'name' => (string) $meeting->title,
                'icon' => IconPath::for('lucide-calendar'),
                'hint' => implode(' · ', array_filter([$time['start_date'], $time['start_time']])),
                'isPast' => $isPast,
            ];
        })->values()->all();
    }

    private function meetingPreview(string $id): ?string
    {
        $user = $this->authUser();
        $meeting = $this->visibleMeeting($id);

        if (! $meeting instanceof Meeting) {
            return null;
        }

        $guests = $meeting->attendees
            ->sortByDesc('is_organizer')
            ->map(fn (MeetingAttendee $guest): array => resolve(MeetingAttendeePresenter::class)->present($guest->setRelation('meeting', $meeting)));

        return view('email-integration::livewire.partials.meeting-preview', [
            'meeting' => $meeting,
            'time' => resolve(MeetingTimePresenter::class)->present($meeting, $user->effectiveTimezone()),
            'reply' => resolve(MeetingRespondentResolver::class)->viewerResponseStatus($user, $meeting),
            'guests' => $guests,
        ])->render();
    }
}
