<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Enums\CrmEntity;
use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Enums\AttendeeResponseStatus;
use Relaticle\EmailIntegration\Enums\CalendarEventStatus;
use Relaticle\EmailIntegration\Enums\MeetingLinkedRecordType;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Models\MeetingAttendee;

/**
 * What a reader sees of a meeting, for the Filament window and the React one.
 *
 * @phpstan-import-type MeetingTime from MeetingTimePresenter
 *
 * @phpstan-type MeetingBadge array{label: string, tone: string}
 * @phpstan-type LinkedRecord array{id: string, name: string, type: MeetingLinkedRecordType, url: string|null}
 */
final readonly class MeetingPresenter
{
    public function __construct(
        private MeetingTemporalState $temporalState,
        private MeetingTimePresenter $times,
        private MeetingAttendeePresenter $attendees,
        private MeetingParticipantStackPresenter $stacks,
        private MeetingRespondentResolver $respondents,
        private MailboxDisplayNameDirectory $names,
        private CanonicalRecordUrl $urls,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function row(User $viewer, Meeting $meeting): array
    {
        $stack = $this->stacks->forMeeting($meeting);

        return [
            'id' => $meeting->id,
            'title' => $meeting->title,
            'time' => $meeting->starts_at->timezone($viewer->effectiveTimezone())->isoFormat('ll · LT'),
            'attendees' => ['shown' => $stack['avatars'], 'more' => $stack['overflow'], 'moreNames' => $stack['overflow_tooltip']],
            'status' => $this->badge($meeting->status),
            'response' => $this->badge($this->respondents->viewerResponseStatus($viewer, $meeting)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(User $viewer, Workspace $workspace, Meeting $meeting): array
    {
        $this->prepare($viewer, $meeting);
        $when = $this->when($viewer, $meeting);

        return [
            'id' => $meeting->id,
            'title' => $meeting->title,
            'isPast' => $this->isPast($viewer, $meeting),
            'month' => $when['month'],
            'day' => $when['day'],
            'time' => $when['time'],
            'response' => [...$this->badge($when['response_status']), 'value' => $when['response_status']],
            'canRespond' => $when['can_respond'],
            'joinUrl' => $this->joinUrl($viewer, $meeting),
            'place' => $this->place($meeting),
            'attendees' => array_values($meeting->attendees->map(function (MeetingAttendee $attendee) use ($workspace): array {
                $person = $this->attendee($workspace, $attendee);

                return [
                    'name' => $person['name'],
                    'email' => $person['email'] !== '' && mb_strtolower($person['name']) !== $person['email'] ? $person['email'] : null,
                    'image' => $person['avatar'],
                    'isHost' => $person['is_organizer'],
                    'response' => $person['response_status'] instanceof AttendeeResponseStatus ? $this->badge($person['response_status']) : null,
                    'url' => $person['url'],
                ];
            })->all()),
            'linked' => array_map(static fn (array $record): array => [
                'id' => $record['id'],
                'entity' => $record['type'],
                'name' => $record['name'],
                'kind' => $record['type']->getLabel(),
                'icon' => CrmEntity::from($record['type']->value)->iconPath(),
                'url' => $record['url'],
            ], $this->linkedRecords($workspace, $meeting)),
            'canLink' => $viewer->hasWorkspaceCapability($meeting->workspace_id, WorkspaceCapability::RecordsUpdate),
            'description' => filled($meeting->description) ? $this->descriptionHtml($meeting->description) : null,
        ];
    }

    public function prepare(User $viewer, Meeting $meeting): void
    {
        $meeting->loadMissing(['attendees.contact', 'people', 'companies', 'opportunities', 'connectedAccount.user']);
        $meeting->setRelation('attendees', $meeting->attendees->sortByDesc('is_organizer')->values());
        $meeting->attendees->each(static fn (MeetingAttendee $attendee): MeetingAttendee => $attendee->setRelation('meeting', $meeting));
        $this->names->primeFromMeetings($viewer, [$meeting]);
    }

    /**
     * @return array{month: string, day: string, response_status: AttendeeResponseStatus, can_respond: bool, time: MeetingTime}
     */
    public function when(User $viewer, Meeting $meeting): array
    {
        $zone = $viewer->effectiveTimezone();
        $start = $meeting->all_day ? Date::parse($meeting->starts_at) : Date::parse($meeting->starts_at)->timezone($zone);

        return [
            'month' => mb_strtoupper(rtrim($start->isoFormat('MMM'), '.')),
            'day' => $start->format('j'),
            'response_status' => $this->respondents->viewerResponseStatus($viewer, $meeting),
            'can_respond' => $viewer->can('respond', $meeting),
            'time' => $this->times->present($meeting, $zone),
        ];
    }

    public function isPast(User $viewer, Meeting $meeting): bool
    {
        return $this->temporalState->isPast($meeting, $viewer->effectiveTimezone());
    }

    public function joinUrl(User $viewer, Meeting $meeting): ?string
    {
        return str_starts_with((string) $meeting->join_url, 'https://') && ! $this->isPast($viewer, $meeting) ? $meeting->join_url : null;
    }

    /**
     * @return array{location: string|null, location_url: string|null, calendar_url: string|null}
     */
    public function place(Meeting $meeting): array
    {
        $location = filled($meeting->location) ? $meeting->location : null;

        return [
            'location' => $location,
            'location_url' => str_starts_with((string) $location, 'http') && filter_var($location, FILTER_VALIDATE_URL) !== false ? $location : null,
            'calendar_url' => filled($meeting->html_link) ? $meeting->html_link : null,
        ];
    }

    /**
     * @return array{name: string, email: string, avatar: string, has_name: bool, is_organizer: bool, response_status: AttendeeResponseStatus|null, url: string|null}
     */
    public function attendee(Workspace $workspace, MeetingAttendee $attendee): array
    {
        return [
            ...$this->attendees->present($attendee),
            'url' => $attendee->contact_id === null ? null : $this->urls->build(CrmEntity::People, (string) $attendee->contact_id, $workspace),
        ];
    }

    /**
     * @return list<LinkedRecord>
     */
    public function linkedRecords(Workspace $workspace, Meeting $meeting): array
    {
        $item = fn (MeetingLinkedRecordType $type): callable => fn (Model $record): array => [
            'id' => (string) $record->getKey(),
            'name' => (string) $record->getAttribute('name'),
            'type' => $type,
            'url' => $this->urls->build(CrmEntity::from($type->value), (string) $record->getKey(), $workspace),
        ];

        return [
            ...$meeting->people->map($item(MeetingLinkedRecordType::People))->all(),
            ...$meeting->companies->map($item(MeetingLinkedRecordType::Company))->all(),
            ...$meeting->opportunities->map($item(MeetingLinkedRecordType::Opportunity))->all(),
        ];
    }

    public function descriptionHtml(string $description): string
    {
        if ($description !== strip_tags($description)) {
            return Str::sanitizeHtml($description);
        }

        $lines = array_filter(
            preg_split('/\R/', $description) ?: [],
            static fn (string $line): bool => preg_match('/^[\s_\-=*]{5,}$/', $line) !== 1,
        );

        return nl2br(e(trim(implode("\n", $lines))));
    }

    /**
     * @return MeetingBadge
     */
    private function badge(AttendeeResponseStatus|CalendarEventStatus $status): array
    {
        return ['label' => $status->getLabel(), 'tone' => $status->getColor()];
    }
}
