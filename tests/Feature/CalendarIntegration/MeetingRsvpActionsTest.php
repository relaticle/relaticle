<?php

declare(strict_types=1);

use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Relaticle\EmailIntegration\Enums\AttendeeResponseStatus;
use Relaticle\EmailIntegration\Http\Controllers\MeetingController;
use Relaticle\EmailIntegration\Http\Controllers\MeetingResponseController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Models\MeetingAttendee;
use Relaticle\EmailIntegration\Policies\MeetingPolicy;
use Relaticle\EmailIntegration\Services\Contracts\CalendarServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\Contracts\CalendarServiceInterface;
use Relaticle\EmailIntegration\Services\MeetingRespondentResolver;

mutates(MeetingController::class, MeetingResponseController::class, MeetingPolicy::class, MeetingRespondentResolver::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;

    $this->account = ConnectedAccount::withoutEvents(
        fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'email_address' => 'me@example.com',
            'capabilities' => ['email' => true, 'calendar' => true],
        ])
    );
});

/** @param  array<string, mixed>  $overrides */
function meetingRsvpInvitation(ConnectedAccount $account, array $overrides = []): Meeting
{
    $meeting = Meeting::factory()->create([
        'workspace_id' => $account->workspace_id,
        'connected_account_id' => $account->getKey(),
        'provider_event_id' => 'evt-list-1',
        'response_status' => $overrides['response_status'] ?? AttendeeResponseStatus::NEEDS_ACTION,
        'organizer_email' => 'host@example.com',
    ]);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => strtolower($account->email_address),
        'is_self' => $overrides['is_self'] ?? true,
        'is_organizer' => $overrides['is_organizer'] ?? false,
        'response_status' => AttendeeResponseStatus::NEEDS_ACTION,
    ]);

    return $meeting;
}

it('reports the answer as pending when the mailbox has not answered', function (): void {
    $meeting = meetingRsvpInvitation($this->account);

    $this->getJson(meetingRsvpOnRecord($meeting))
        ->assertOk()
        ->assertJsonPath('response.value', AttendeeResponseStatus::NEEDS_ACTION->value)
        ->assertJsonPath('response.label', AttendeeResponseStatus::NEEDS_ACTION->getLabel());
});

it('reports the current answer after the mailbox answers', function (): void {
    $meeting = meetingRsvpInvitation($this->account, [
        'response_status' => AttendeeResponseStatus::ACCEPTED,
    ]);

    $this->getJson(meetingRsvpOnRecord($meeting))
        ->assertOk()
        ->assertJsonPath('response.value', AttendeeResponseStatus::ACCEPTED->value)
        ->assertJsonPath('response.label', AttendeeResponseStatus::ACCEPTED->getLabel());
});

it('lets the mailbox owner answer an invitation', function (): void {
    $meeting = meetingRsvpInvitation($this->account);

    $this->getJson(meetingRsvpOnRecord($meeting))->assertOk()->assertJsonPath('canRespond', true);
});

it('lets the host answer even without a self attendee', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->account->workspace_id,
        'connected_account_id' => $this->account->getKey(),
        'provider_event_id' => 'evt-host-1',
        'response_status' => AttendeeResponseStatus::ACCEPTED,
        'organizer_email' => $this->account->email_address,
    ]);

    $this->getJson(meetingRsvpOnRecord($meeting))->assertOk()->assertJsonPath('canRespond', true);
});

it('lets the host answer', function (): void {
    $meeting = meetingRsvpInvitation($this->account, ['is_organizer' => true]);

    $this->getJson(meetingRsvpOnRecord($meeting))->assertOk()->assertJsonPath('canRespond', true);
});

it('refuses an answer from a member who is not on the guest list', function (): void {
    $meeting = meetingRsvpInvitation($this->account);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'buyer@acme-buyer.test',
        'is_self' => false,
        'is_organizer' => false,
    ]);

    $teammate = User::factory()->create();
    $this->workspace->users()->attach($teammate, ['role' => 'admin']);
    $teammate->switchWorkspace($this->workspace);
    $this->actingAs($teammate);
    resolve(CurrentWorkspace::class)->set($this->workspace);

    $url = meetingRsvpOnRecord($meeting);

    $this->getJson($url)->assertOk()->assertJsonPath('canRespond', false);
    $this->putJson("{$url}/answer", ['answer' => 'accepted'])->assertForbidden();
    expect($meeting->fresh()?->response_status)->toBe(AttendeeResponseStatus::NEEDS_ACTION);
});

it('refuses an answer when only the sign-in email is invited and no matching calendar is connected', function (): void {
    $meeting = meetingRsvpInvitation($this->account);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'buyer@acme-buyer.test',
        'is_self' => false,
        'is_organizer' => false,
    ]);

    $teammate = User::factory()->create(['email' => 'mail2asmitnepali@gmail.com']);
    $this->workspace->users()->attach($teammate, ['role' => 'admin']);
    $teammate->switchWorkspace($this->workspace);

    ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
        'email_address' => 'mail2asmitnepali99@gmail.com',
        'capabilities' => ['email' => true, 'calendar' => true],
    ]));

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'mail2asmitnepali@gmail.com',
        'is_self' => false,
        'is_organizer' => false,
        'response_status' => AttendeeResponseStatus::NEEDS_ACTION,
    ]);

    $this->actingAs($teammate);
    resolve(CurrentWorkspace::class)->set($this->workspace);

    $url = meetingRsvpOnRecord($meeting);

    $this->getJson($url)->assertOk()->assertJsonPath('canRespond', false);
    $this->putJson("{$url}/answer", ['answer' => 'accepted'])->assertForbidden();
    expect($meeting->fresh()?->response_status)->toBe(AttendeeResponseStatus::NEEDS_ACTION);
});

it('lets a member answer when the sign-in email is invited and its calendar is connected', function (): void {
    $meeting = meetingRsvpInvitation($this->account);

    $teammate = User::factory()->create(['email' => 'mail2asmitnepali@gmail.com']);
    $this->workspace->users()->attach($teammate, ['role' => 'admin']);
    $teammate->switchWorkspace($this->workspace);

    ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
        'email_address' => 'mail2asmitnepali@gmail.com',
        'capabilities' => ['email' => true, 'calendar' => true],
    ]));

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'mail2asmitnepali@gmail.com',
        'is_self' => false,
        'is_organizer' => false,
        'response_status' => AttendeeResponseStatus::NEEDS_ACTION,
    ]);

    $this->actingAs($teammate);
    resolve(CurrentWorkspace::class)->set($this->workspace);

    $this->getJson(meetingRsvpOnRecord($meeting))->assertOk()->assertJsonPath('canRespond', true);
});

it('lets a member answer when only their connected mailbox is on the guest list', function (): void {
    $meeting = meetingRsvpInvitation($this->account);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'buyer@acme-buyer.test',
        'is_self' => false,
        'is_organizer' => false,
    ]);

    $teammate = User::factory()->create(['email' => 'mail2asmitnepali@gmail.com']);
    $this->workspace->users()->attach($teammate, ['role' => 'admin']);
    $teammate->switchWorkspace($this->workspace);

    ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
        'email_address' => 'mail2asmitnepali99@gmail.com',
        'capabilities' => ['email' => true, 'calendar' => true],
    ]));

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'mail2asmitnepali99@gmail.com',
        'is_self' => false,
        'is_organizer' => false,
    ]);

    $this->actingAs($teammate);
    resolve(CurrentWorkspace::class)->set($this->workspace);

    $this->getJson(meetingRsvpOnRecord($meeting))->assertOk()->assertJsonPath('canRespond', true);
});

it('accepts an invitation and updates the calendar', function (): void {
    $meeting = meetingRsvpInvitation($this->account);

    $service = Mockery::mock(CalendarServiceInterface::class);
    $service->shouldReceive('respondToEvent')
        ->once()
        ->with('evt-list-1', AttendeeResponseStatus::ACCEPTED);

    $factory = Mockery::mock(CalendarServiceFactoryInterface::class);
    $factory->shouldReceive('make')->once()->andReturn($service);

    app()->instance(CalendarServiceFactoryInterface::class, $factory);

    $this->putJson(meetingRsvpOnRecord($meeting).'/answer', ['answer' => 'accepted'])
        ->assertOk()
        ->assertJsonPath('status', 'success');

    expect($meeting->fresh()?->response_status)->toBe(AttendeeResponseStatus::ACCEPTED);
});

function meetingRsvpOnRecord(Meeting $meeting): string
{
    $person = People::factory()->create(['workspace_id' => $meeting->workspace_id]);
    $meeting->people()->attach($person, ['link_source' => 'manual']);

    return route('app.records.meetings.show', ['workspace' => $meeting->workspace, 'records' => 'people', 'record' => $person->getKey(), 'meeting' => $meeting->getKey()]);
}
