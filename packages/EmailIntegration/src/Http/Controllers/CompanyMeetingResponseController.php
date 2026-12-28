<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Models\User;
use App\Services\Companies\CompaniesTable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Relaticle\EmailIntegration\Actions\RespondToMeetingAction;
use Relaticle\EmailIntegration\Enums\AttendeeResponseStatus;
use Relaticle\EmailIntegration\Exceptions\MeetingResponseFailed;
use Relaticle\EmailIntegration\Queries\RecordMeetingsQuery;

final readonly class CompanyMeetingResponseController
{
    public function update(Request $request, #[RouteParameter('company')] string $company, #[RouteParameter('meeting')] string $meeting, #[CurrentUser] User $user, CompaniesTable $table, RecordMeetingsQuery $meetings, RespondToMeetingAction $respond): JsonResponse
    {
        $request->validate(['answer' => ['required', Rule::enum(AttendeeResponseStatus::class)->except(AttendeeResponseStatus::NEEDS_ACTION)]]);
        $answer = AttendeeResponseStatus::from($request->string('answer')->toString());
        $words = 'filament/resources/meeting.notifications.rsvp';

        try {
            $respond->execute($user, $meetings->for($user, $table->company($company))->findOrFail($meeting), $answer);
        } catch (MeetingResponseFailed $failure) {
            report_unless($failure->missingMailboxCopy, $failure);
            $reason = $failure->missingMailboxCopy ? 'not_synced' : 'failed';

            return response()->json(['status' => 'danger', 'title' => __("{$words}.{$reason}.title"), 'body' => __("{$words}.{$reason}.body")]);
        }

        return response()->json(['status' => 'success', 'title' => __("{$words}.{$answer->value}.title")]);
    }
}
