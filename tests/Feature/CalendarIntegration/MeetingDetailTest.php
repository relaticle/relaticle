<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Route;
use Relaticle\EmailIntegration\Enums\AttendeeResponseStatus;
use Relaticle\EmailIntegration\Http\Controllers\MeetingController;
use Relaticle\EmailIntegration\Http\Controllers\RecordMeetingController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Models\MeetingAttendee;
use Relaticle\EmailIntegration\Services\MailboxDisplayNameDirectory;
use Relaticle\EmailIntegration\Services\MeetingAttendeePresenter;
use Relaticle\EmailIntegration\Services\MeetingPresenter;
use Relaticle\EmailIntegration\Services\MeetingTimePresenter;
use Relaticle\EmailIntegration\Services\WorkspaceMemberDirectory;

mutates(
    MeetingController::class,
    RecordMeetingController::class,
    MeetingPresenter::class,
    MeetingTimePresenter::class,
    MeetingAttendeePresenter::class,
    WorkspaceMemberDirectory::class,
    MailboxDisplayNameDirectory::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;

    $this->account = ConnectedAccount::withoutEvents(
        fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
        ])
    );
});

it('removes the standalone meetings route', function (): void {
    expect(Route::has('app.meetings.index'))->toBeFalse();
});

it('lists meetings for the current team', function (): void {
    $mine = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);

    expect($this->getJson(meetingDetailsUrl([$mine]))->assertOk()->json('data.*.id'))->toBe([$mine->id]);
});

it('shows title, time range, duration and answer of a meeting', function (): void {
    $starts = Date::parse('2026-09-30 05:30:00');
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'New Meeting',
        'starts_at' => $starts,
        'ends_at' => $starts->copy()->addHour(),
        'all_day' => false,
        'response_status' => AttendeeResponseStatus::ACCEPTED,
        'html_link' => 'https://meet.example.test/abc',
        'location' => 'HQ',
        'description' => '<p>Agenda</p>',
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('title', 'New Meeting')
        ->assertJsonPath('time.start_date', 'Wed, Sep 30')
        ->assertJsonPath('time.start_time', '5:30 AM')
        ->assertJsonPath('time.end_time', '6:30 AM')
        ->assertJsonPath('time.duration', '1h')
        ->assertJsonPath('response.label', AttendeeResponseStatus::ACCEPTED->getLabel())
        ->assertJsonPath('place', ['location' => 'HQ', 'location_url' => null, 'calendar_url' => 'https://meet.example.test/abc'])
        ->assertJsonPath('description', '<p>Agenda</p>');
});

it('shows all-day meetings without a clock range', function (): void {
    $starts = Date::parse('2026-09-30 00:00:00', 'UTC');
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Offsite',
        'starts_at' => $starts,
        'ends_at' => $starts,
        'all_day' => true,
        'response_status' => AttendeeResponseStatus::TENTATIVE,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('title', 'Offsite')
        ->assertJsonPath('time.all_day', true)
        ->assertJsonPath('time.start_time', null)
        ->assertJsonPath('time.end_time', null)
        ->assertJsonPath('time.end_date', null);
});

it('shows the end date when a timed meeting spans days', function (): void {
    $starts = Date::parse('2026-09-10 05:45:00');
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Overnight sync',
        'starts_at' => $starts,
        'ends_at' => $starts->addDay(),
        'all_day' => false,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('time.start_date', 'Thu, Sep 10')
        ->assertJsonPath('time.start_time', '5:45 AM')
        ->assertJsonPath('time.end_date', 'Fri, Sep 11')
        ->assertJsonPath('time.duration', '1d');
});

it('shows both dates for a multi-day all-day meeting', function (): void {
    $starts = Date::parse('2026-09-10 00:00:00', 'UTC');
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Summit',
        'starts_at' => $starts,
        'ends_at' => Date::parse('2026-09-11 00:00:00', 'UTC'),
        'all_day' => true,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('time.all_day', true)
        ->assertJsonPath('time.start_date', 'Thu, Sep 10')
        ->assertJsonPath('time.end_date', 'Fri, Sep 11')
        ->assertJsonPath('time.start_time', null);
});

it('does not convert an all-day midnight into a clock time in Asia/Kathmandu', function (): void {
    $this->user->forceFill(['timezone' => 'Asia/Kathmandu'])->save();
    $starts = Date::parse('2026-09-10 00:00:00', 'UTC');
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Dashain holiday',
        'starts_at' => $starts,
        'ends_at' => $starts,
        'all_day' => true,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('time.all_day', true)
        ->assertJsonPath('time.start_date', 'Thu, Sep 10')
        ->assertJsonPath('time.start_time', null)
        ->assertJsonPath('time.end_date', null);
});

it('shows the timed meeting in the viewer timezone', function (): void {
    $this->user->update(['timezone' => 'America/New_York']);
    $starts = Date::parse('2026-09-30 05:30:00');
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Early standup',
        'starts_at' => $starts,
        'ends_at' => $starts->addHour(),
        'all_day' => false,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('time.start_time', '1:30 AM')
        ->assertJsonPath('time.end_time', '2:30 AM')
        ->assertJsonPath('time.duration', '1h');
});

it('reports no answer when the mailbox has none', function (): void {
    $starts = Date::parse('2026-09-30 05:30:00');
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'No RSVP Meeting',
        'starts_at' => $starts,
        'ends_at' => $starts->copy()->addHour(),
        'all_day' => false,
        'response_status' => null,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('response.value', AttendeeResponseStatus::NEEDS_ACTION->value);
});

it('hides link, location, and description when they are empty', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'html_link' => null,
        'location' => null,
        'description' => null,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('place', ['location' => null, 'location_url' => null, 'calendar_url' => null])
        ->assertJsonPath('description', null);
});

it('shows location without a calendar link when only location is filled', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'html_link' => null,
        'location' => 'Boardroom A',
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('place.location', 'Boardroom A')
        ->assertJsonPath('place.calendar_url', null);
});

it('shows the calendar link without location when only html_link is filled', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'html_link' => 'https://meet.example.test/solo',
        'location' => null,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('place.calendar_url', 'https://meet.example.test/solo')
        ->assertJsonPath('place.location', null);
});

it('lists attendees with the host and their answers', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => 'Asmit Magan',
        'email_address' => 'asmit@example.test',
        'is_organizer' => true,
        'response_status' => AttendeeResponseStatus::ACCEPTED,
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => 'Asmit Nepali',
        'email_address' => 'guest@example.test',
        'is_organizer' => false,
        'response_status' => AttendeeResponseStatus::NEEDS_ACTION,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('attendees.*.name', ['Asmit Magan', 'Asmit Nepali'])
        ->assertJsonPath('attendees.*.email', ['asmit@example.test', 'guest@example.test'])
        ->assertJsonPath('attendees.*.isHost', [true, false])
        ->assertJsonPath('attendees.*.response.label', [AttendeeResponseStatus::ACCEPTED->getLabel(), AttendeeResponseStatus::NEEDS_ACTION->getLabel()]);
});

it('lists no attendees when the meeting has none', function (): void {
    $starts = Date::parse('2026-09-15 11:11:00');
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'starts_at' => $starts,
        'ends_at' => $starts->copy()->addMinutes(75),
        'all_day' => false,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()->assertJsonPath('attendees', []);
});

it('names the member themselves when they are a self attendee', function (): void {
    $this->user->forceFill([
        'name' => 'Oliver Workspace',
        'email' => 'oliver@relaticle.test',
    ])->save();
    $this->account->forceFill(['email_address' => 'oliver@relaticle.test'])->save();

    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => 'Calendar Oliver',
        'email_address' => 'oliver@relaticle.test',
        'is_self' => true,
        'is_organizer' => false,
        'response_status' => AttendeeResponseStatus::ACCEPTED,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('attendees.0.name', 'Oliver Workspace')
        ->assertJsonPath('attendees.0.email', 'oliver@relaticle.test')
        ->assertJsonPath('attendees.0.image', fn (string $image): bool => $image !== '')
        ->assertJsonPath('attendees.0.response.label', AttendeeResponseStatus::ACCEPTED->getLabel());
});

it('does not name a self attendee from the workspace user when the mailbox address differs', function (): void {
    $this->user->forceFill([
        'name' => 'Oliver Workspace',
        'email' => 'oliver@relaticle.test',
    ])->save();
    $this->account->forceFill([
        'email_address' => 'whiteshark.devs@example.test',
        'display_name' => 'Whiteshark',
    ])->save();

    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => null,
        'email_address' => 'whiteshark.devs@example.test',
        'is_self' => true,
        'is_organizer' => false,
        'response_status' => AttendeeResponseStatus::NEEDS_ACTION,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('attendees.0.name', 'whiteshark.devs@example.test')
        ->assertJsonPath('attendees.0.email', null);
});

it('keeps the calendar name for a guest on a different connected mailbox', function (): void {
    $this->user->forceFill([
        'name' => 'Oliver Workspace',
        'email' => 'oliver@relaticle.test',
    ])->save();
    $this->account->forceFill([
        'email_address' => 'whiteshark.devs@example.test',
        'display_name' => 'Whiteshark',
    ])->save();

    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => 'Whiteshark Devs',
        'email_address' => 'whiteshark.devs@example.test',
        'is_self' => false,
        'is_organizer' => false,
        'response_status' => AttendeeResponseStatus::NEEDS_ACTION,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('attendees.0.name', 'Whiteshark Devs')
        ->assertJsonPath('attendees.0.email', 'whiteshark.devs@example.test');
});

it('shows the linked person name above the attendee email', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);
    $person = People::factory()->for($this->workspace)->create(['name' => 'Maya Chen']);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => 'maya@example.test',
        'email_address' => 'maya@example.test',
        'contact_id' => $person->id,
        'is_organizer' => false,
        'response_status' => AttendeeResponseStatus::ACCEPTED,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('attendees.0.name', 'Maya Chen')
        ->assertJsonPath('attendees.0.email', 'maya@example.test')
        ->assertJsonPath('attendees.0.image', '');
});

it('shows the address itself rather than inventing a name from the email', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => 'only@example.test',
        'email_address' => 'only@example.test',
        'is_organizer' => false,
        'response_status' => AttendeeResponseStatus::NEEDS_ACTION,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('attendees.0.name', 'only@example.test')
        ->assertJsonPath('attendees.0.email', null)
        ->assertJsonPath('attendees.0.image', '');
});

it('names a guest from mailbox history without a person record', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);
    $mail = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $this->account->id,
    ]);
    EmailParticipant::factory()->from()->create([
        'email_id' => $mail->id,
        'email_address' => 'mail2asmitnepali@gmail.com',
        'name' => 'Asmit Nepali',
    ]);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => null,
        'email_address' => 'mail2asmitnepali@gmail.com',
        'is_organizer' => false,
        'response_status' => AttendeeResponseStatus::NEEDS_ACTION,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('attendees.0.name', 'Asmit Nepali')
        ->assertJsonPath('attendees.0.email', 'mail2asmitnepali@gmail.com')
        ->assertJsonPath('attendees.0.image', '');
});

it('ignores a linked person whose name is the email and uses the mailbox name', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);
    $person = People::factory()->for($this->workspace)->create([
        'name' => 'mail2asmitnepali@gmail.com',
    ]);
    $mail = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $this->account->id,
    ]);
    EmailParticipant::factory()->from()->create([
        'email_id' => $mail->id,
        'email_address' => 'mail2asmitnepali@gmail.com',
        'name' => 'Asmit Nepali',
    ]);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => null,
        'email_address' => 'mail2asmitnepali@gmail.com',
        'contact_id' => $person->id,
        'is_organizer' => false,
        'response_status' => AttendeeResponseStatus::ACCEPTED,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('attendees.0.name', 'Asmit Nepali')
        ->assertJsonPath('attendees.0.email', 'mail2asmitnepali@gmail.com')
        ->assertJsonPath('attendees.0.image', '');
});

it('does not use a mailbox name from another workspace for a guest', function (): void {
    $stranger = User::factory()->withWorkspace()->create();
    $strangerAccount = ConnectedAccount::withoutEvents(
        fn (): ConnectedAccount => ConnectedAccount::factory()->create([
            'workspace_id' => $stranger->currentWorkspace->id,
            'user_id' => $stranger->id,
        ]),
    );
    $mail = Email::factory()->create([
        'workspace_id' => $stranger->currentWorkspace->id,
        'user_id' => $stranger->id,
        'connected_account_id' => $strangerAccount->id,
    ]);
    EmailParticipant::factory()->from()->create([
        'email_id' => $mail->id,
        'email_address' => 'guest@example.test',
        'name' => 'Secret Tenant Name',
    ]);

    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => null,
        'email_address' => 'guest@example.test',
        'is_organizer' => false,
        'response_status' => AttendeeResponseStatus::NEEDS_ACTION,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('attendees.0.name', 'guest@example.test')
        ->assertDontSee('Secret Tenant Name');
});

it('uses the most common mailbox name for a guest', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);

    foreach (['Rare Guest', 'Asmit Nepali', 'Asmit Nepali'] as $name) {
        $mail = Email::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'connected_account_id' => $this->account->id,
        ]);
        EmailParticipant::factory()->from()->create([
            'email_id' => $mail->id,
            'email_address' => 'guest@example.test',
            'name' => $name,
        ]);
    }

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => null,
        'email_address' => 'guest@example.test',
        'is_organizer' => false,
        'response_status' => AttendeeResponseStatus::NEEDS_ACTION,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()->assertJsonPath('attendees.0.name', 'Asmit Nepali');
});

it('shows link, location, and description when they are filled', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'html_link' => 'https://meet.example.test/abc',
        'location' => 'Rooftop Terrace 7B',
        'description' => '<p>Kickoff notes</p>',
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('place', ['location' => 'Rooftop Terrace 7B', 'location_url' => null, 'calendar_url' => 'https://meet.example.test/abc'])
        ->assertJsonPath('description', '<p>Kickoff notes</p>');
});

it('shows the weekday, the viewer offset, and how far away a timed meeting is', function (): void {
    $this->travelTo(Date::parse('2026-09-28 05:30:00'));
    $this->user->update(['timezone' => 'Asia/Kathmandu']);
    $starts = Date::parse('2026-09-30 05:30:00');
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'starts_at' => $starts,
        'ends_at' => $starts->addHour(),
        'all_day' => false,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('time.start_date', 'Wed, Sep 30')
        ->assertJsonPath('time.timezone', 'GMT+5:45')
        ->assertJsonPath('time.relative', '2 days from now');
});

it('links a participant and the linked records to their CRM pages', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);
    $person = People::factory()->for($this->workspace)->create(['name' => 'Linked Person']);
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Linked Co']);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'contact_id' => $person->id,
        'email_address' => 'linked@example.test',
    ]);
    $meeting->people()->attach($person, ['link_source' => 'manual']);
    $meeting->companies()->attach($company, ['link_source' => 'manual']);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('attendees.0.url', fn (string $url): bool => str_ends_with($url, "/people/{$person->id}"))
        ->assertJsonPath('linked.0.url', fn (string $url): bool => str_ends_with($url, "/people/{$person->id}"))
        ->assertJsonPath('linked.*.url', fn (array $urls): bool => collect($urls)->contains(fn (string $url): bool => str_ends_with($url, "/companies/{$company->id}")));
});

it('lists the host before the guests', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => 'Early Guest',
        'email_address' => 'guest@example.test',
        'is_organizer' => false,
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => 'Late Host',
        'email_address' => 'host@example.test',
        'is_organizer' => true,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()->assertJsonPath('attendees.*.email', ['host@example.test', 'guest@example.test']);
});

it('keeps the line breaks of a plain-text description and drops divider lines', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'description' => "________________\r\nJoin on your computer\r\nMeeting ID: 933 004",
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()->assertJsonPath('description', "Join on your computer<br />\nMeeting ID: 933 004");
});

it('renders a meeting description as a safe html fragment', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'description' => '<p onclick="x()"><b>Bold</b> <a href="javascript:alert(1)">a</a> <a href="https://ok.example">b</a></p><style>body{display:none}</style><script>alert(2)</script>',
    ]);

    $description = $this->getJson(meetingDetailUrl($meeting))->assertOk()->json('description');

    expect($description)->toContain('<b>Bold</b>', 'https://ok.example')
        ->and($description)->not->toContain('onclick')
        ->and($description)->not->toContain('javascript:')
        ->and($description)->not->toContain('<script')
        ->and($description)->not->toContain('<style')
        ->and($description)->not->toContain('display:none');
});

it('offers a join link on an upcoming meeting that has one', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'starts_at' => Date::now()->addDay(),
        'ends_at' => Date::now()->addDay()->addHour(),
        'join_url' => 'https://teams.live.com/meet/123',
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()->assertJsonPath('joinUrl', 'https://teams.live.com/meet/123');
});

it('offers no join link on a past meeting or for a link that is not https', function (string $joinUrl, int $startsInDays): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'starts_at' => Date::now()->addDays($startsInDays),
        'ends_at' => Date::now()->addDays($startsInDays)->addHour(),
        'join_url' => $joinUrl,
    ]);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()->assertJsonPath('joinUrl', null);
})->with([
    'past meeting' => ['https://teams.live.com/meet/123', -2],
    'script link' => ['javascript:alert(1)', 1],
]);

it('lists linked people, companies and opportunities of a meeting', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);
    $person = People::factory()->for($this->workspace)->create(['name' => 'Linked Person']);
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Linked Co']);
    $opportunity = Opportunity::factory()->for($this->workspace)->create(['name' => 'Linked Deal']);

    $meeting->people()->attach($person, ['link_source' => 'manual']);
    $meeting->companies()->attach($company, ['link_source' => 'manual']);
    $meeting->opportunities()->attach($opportunity, ['link_source' => 'manual']);

    $this->getJson(meetingDetailUrl($meeting))->assertOk()
        ->assertJsonPath('linked.*.name', fn (array $names): bool => array_values(array_intersect($names, ['Linked Person', 'Linked Co', 'Linked Deal'])) === ['Linked Person', 'Linked Co', 'Linked Deal'])
        ->assertJsonPath('linked.*.entity', ['people', 'company', 'company', 'opportunity']);
});

/** @param array<int, Meeting> $meetings */
function meetingDetailsUrl(array $meetings): string
{
    $company = Company::factory()->create(['workspace_id' => $meetings[0]->workspace_id]);
    foreach ($meetings as $meeting) {
        $meeting->companies()->attach($company, ['link_source' => 'manual']);
    }

    return route('app.records.meetings.index', ['workspace' => $company->workspace, 'records' => 'companies', 'record' => $company->getKey()]);
}

function meetingDetailUrl(Meeting $meeting): string
{
    return meetingDetailsUrl([$meeting]).'/'.$meeting->getKey();
}
