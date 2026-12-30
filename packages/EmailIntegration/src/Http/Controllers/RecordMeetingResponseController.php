<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Queries\RecordsQuery;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Relaticle\EmailIntegration\Actions\RespondToMeetingAction;
use Relaticle\EmailIntegration\Enums\AttendeeResponseStatus;
use Relaticle\EmailIntegration\Exceptions\MeetingResponseFailed;
use Relaticle\EmailIntegration\Queries\RecordMeetingsQuery;

final readonly class RecordMeetingResponseController
{
    public function update(#[RouteParameter('records')] RecordPage $records, Request $request, #[RouteParameter('record')] string $record, #[RouteParameter('meeting')] string $meeting, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RecordsQuery $query, RecordMeetingsQuery $meetings, RespondToMeetingAction $respond): JsonResponse
    {
        $request->validate(['answer' => ['required', Rule::enum(AttendeeResponseStatus::class)->except(AttendeeResponseStatus::NEEDS_ACTION)]]);
        $answer = AttendeeResponseStatus::from($request->string('answer')->toString());
        $words = 'filament/resources/meeting.notifications.rsvp';

        try {
            $respond->execute($user, $meetings->for($user, $query->find($workspace, $records->entity(), $record))->findOrFail($meeting), $answer);
        } catch (MeetingResponseFailed $failure) {
            report_unless($failure->missingMailboxCopy, $failure);
            $reason = $failure->missingMailboxCopy ? 'not_synced' : 'failed';

            return response()->json(['status' => 'danger', 'title' => __("{$words}.{$reason}.title"), 'body' => __("{$words}.{$reason}.body")]);
        }

        return response()->json(['status' => 'success', 'title' => __("{$words}.{$answer->value}.title")]);
    }
}
