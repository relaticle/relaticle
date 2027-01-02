<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Listeners;

use App\Enums\CreationSource;
use App\Models\Scopes\WorkspaceScope;
use App\Support\EmailAddress;
use Relaticle\EmailIntegration\Enums\AttendeeResponseStatus;
use Relaticle\EmailIntegration\Enums\CalendarEventStatus;
use Relaticle\EmailIntegration\Events\MeetingStored;
use Relaticle\EmailIntegration\Models\MeetingAttendee;
use Relaticle\Sequences\Actions\CaptureSignal;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceSignal;

final readonly class CaptureMeetingListener
{
    public function __construct(private CaptureSignal $capture) {}

    public function handle(MeetingStored $event): void
    {
        $meeting = $event->meeting;
        $account = $event->account;
        if (! $event->created || $meeting->status !== CalendarEventStatus::CONFIRMED || $account->last_calendar_synced_at === null
            || $meeting->response_status === AttendeeResponseStatus::DECLINED || ! $meeting->ends_at->isFuture()) {
            return;
        }

        $attendees = $meeting->attendees()->get()->reject(static fn (MeetingAttendee $attendee): bool => $attendee->is_self
            || $attendee->response_status === AttendeeResponseStatus::DECLINED)
            ->map(static fn (MeetingAttendee $attendee): string => EmailAddress::canonicalize($attendee->email_address))->unique()->values()->all();
        $enrolled = $attendees !== [] && Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $meeting->workspace_id)
            ->whereNull('ended_at')->where('owner_id', $account->user_id)->whereIn('address', $attendees)->exists();
        if (! $enrolled) {
            return;
        }

        $this->capture->execute($meeting->workspace_id, SequenceSignal::MEETING, "$account->id:$meeting->provider_event_id",
            CreationSource::MAILBOX->value, now(), ['meeting_id' => $meeting->id, 'owner_id' => $account->user_id, 'attendees' => $attendees]);
    }
}
