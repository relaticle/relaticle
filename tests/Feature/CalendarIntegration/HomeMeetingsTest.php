<?php

declare(strict_types=1);

use App\Models\People;
use App\Models\User;
use App\Web\Home\ViewModels\HomeViewModel;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Relaticle\EmailIntegration\Enums\AttendeeResponseStatus;
use Relaticle\EmailIntegration\Http\Controllers\MeetingController;
use Relaticle\EmailIntegration\Http\Controllers\MeetingDayController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailBlocklist;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Models\MeetingAttendee;
use Relaticle\EmailIntegration\Services\ListMeetingsForDay;
use Relaticle\EmailIntegration\Services\MailboxDisplayNameDirectory;
use Relaticle\EmailIntegration\Services\MailboxHistoryImportService;
use Relaticle\EmailIntegration\Services\MailboxSyncTracker;
use Relaticle\EmailIntegration\Services\MeetingAttendeePresenter;
use Relaticle\EmailIntegration\Services\MeetingDayPresenter;
use Relaticle\EmailIntegration\Services\MeetingTemporalState;
use Relaticle\EmailIntegration\Services\WorkspaceMemberDirectory;

mutates(
    MeetingDayController::class,
    MeetingController::class,
    MeetingDayPresenter::class,
    HomeViewModel::class,
    ListMeetingsForDay::class,
    MeetingAttendeePresenter::class,
    MeetingTemporalState::class,
    WorkspaceMemberDirectory::class,
    MailboxDisplayNameDirectory::class,
);

beforeEach(function (): void {
    $this->travelTo(Date::parse('2026-09-09 15:00:00'));

    $this->user = User::factory()->withWorkspace()->create(['timezone' => 'UTC']);
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;

    $this->account = ConnectedAccount::withoutEvents(
        fn (): ConnectedAccount => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
            'sync_cursor' => 'done',
            'calendar_sync_cursor' => 'done',
            'last_synced_at' => now(),
        ])
    );
});

it('shows an empty today on home', function (): void {
    homeMeetings()
        ->assertJsonPath('items', [])
        ->assertJsonPath('prefix', __('filament/pages/dashboard.meetings.date.today'))
        ->assertJsonPath('connect', null)
        ->assertJsonPath('import', null);
});

it('shows mailbox sync progress in place of the meetings', function (): void {
    $this->account->update([
        'capabilities' => ['email' => true, 'calendar' => true],
        'sync_cursor' => null,
        'calendar_sync_cursor' => null,
        'initial_sync_imported' => 12,
        'initial_sync_estimated' => 40,
    ]);

    homeMeetings()
        ->assertJsonPath('import.title', __('filament/pages/dashboard.meetings.syncing.title'))
        ->assertJsonPath('import.description', __('filament/pages/dashboard.meetings.syncing.description_initial'))
        ->assertJsonPath('import.counts', [trans_choice('filament/pages/dashboard.meetings.syncing.emails_processed', 12, ['count' => 12])])
        ->assertJsonPath('import.percent', null)
        ->assertJsonPath('items', null);
});

it('shows calendar meetings count from initial import during active calendar sync tracker', function (): void {
    MailboxSyncTracker::markCalendarStarted($this->account);

    $this->account->update([
        'capabilities' => ['email' => true, 'calendar' => true],
        'sync_cursor' => 'history-done',
        'calendar_sync_cursor' => null,
        'initial_calendar_sync_imported' => 42,
        'initial_sync_imported' => 100,
        'initial_sync_estimated' => 100,
    ]);

    expect(homeMeetings()->json('import.counts'))->toContain(trans_choice('filament/pages/dashboard.meetings.syncing.meetings_processed', 42, ['count' => 42]));
});

it('shows calendar meetings processed while email store jobs run after listing finishes', function (): void {
    $batch = resolve(MailboxHistoryImportService::class)->startBatch($this->account);

    $this->account->update([
        'capabilities' => ['email' => true, 'calendar' => true],
        'sync_cursor' => 'history-done',
        'calendar_sync_cursor' => null,
        'history_import_batch_id' => $batch->id,
        'initial_calendar_sync_imported' => 12,
        'initial_sync_imported' => 57,
    ]);

    DB::table('job_batches')->where('id', $batch->id)->update([
        'total_jobs' => 100,
        'pending_jobs' => 25,
        'failed_jobs' => 0,
        'finished_at' => null,
    ]);

    expect(homeMeetings()->json('import.counts'))->toContain(
        trans_choice('filament/pages/dashboard.meetings.syncing.meetings_processed', 12, ['count' => 12]),
        trans_choice('filament/pages/dashboard.meetings.syncing.emails_processed', 75, ['count' => 75]),
    );
});

it('keeps mailbox sync at 100% while calendar history continues after email listing finishes', function (): void {
    $batch = resolve(MailboxHistoryImportService::class)->startBatch($this->account);

    $this->account->update([
        'capabilities' => ['email' => true, 'calendar' => true],
        'sync_cursor' => 'history-done',
        'calendar_sync_cursor' => null,
        'history_import_batch_id' => $batch->id,
        'initial_calendar_sync_imported' => 12,
        'initial_sync_imported' => 100,
    ]);

    DB::table('job_batches')->where('id', $batch->id)->update([
        'total_jobs' => 100,
        'pending_jobs' => 0,
        'failed_jobs' => 0,
        'finished_at' => now()->getTimestamp(),
    ]);

    MailboxSyncTracker::markCalendarStarted($this->account);

    homeMeetings()
        ->assertJsonPath('import.title', __('filament/pages/dashboard.meetings.syncing.title_with_percent', ['percent' => 100]))
        ->assertJsonPath('import.percent', 100);
});

it('shows mailbox sync progress during email-only history import', function (): void {
    $this->account->update([
        'capabilities' => ['email' => true, 'calendar' => false],
        'sync_cursor' => null,
        'initial_sync_imported' => 0,
        'initial_sync_estimated' => 100,
    ]);

    homeMeetings()
        ->assertJsonPath('import.title', __('filament/pages/dashboard.meetings.syncing.title'))
        ->assertJsonPath('import.percent', null)
        ->assertJsonPath('items', null);
});

it('hides meetings while mailbox sync is in progress', function (): void {
    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Board review',
        'starts_at' => Date::parse('2026-09-09 16:00:00'),
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
    ]);

    $this->account->update([
        'sync_cursor' => null,
        'initial_sync_imported' => 8,
        'initial_sync_estimated' => 100,
    ]);

    homeMeetings()
        ->assertJsonPath('import.title', fn (string $title): bool => $title !== '')
        ->assertJsonPath('items', null)
        ->assertDontSee('Board review');
});

it('hides meetings while calendar sync is in progress', function (): void {
    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Board review',
        'starts_at' => Date::parse('2026-09-09 16:00:00'),
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
    ]);

    $this->account->update([
        'capabilities' => ['email' => true, 'calendar' => true],
        'calendar_sync_cursor' => null,
    ]);

    homeMeetings()
        ->assertJsonPath('import.title', fn (string $title): bool => $title !== '')
        ->assertJsonPath('items', null)
        ->assertDontSee('Board review');
});

it('keeps meetings visible during background incremental sync', function (): void {
    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Board review',
        'starts_at' => Date::parse('2026-09-09 16:00:00'),
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
    ]);

    $this->account->update([
        'capabilities' => ['email' => true, 'calendar' => true],
        'sync_cursor' => 'done',
        'calendar_sync_cursor' => 'done',
    ]);

    MailboxSyncTracker::markEmailStarted($this->account);
    MailboxSyncTracker::setEmailRunTotal($this->account, 10);
    MailboxSyncTracker::bumpEmailProcessed($this->account);
    MailboxSyncTracker::bumpEmailProcessed($this->account);

    MailboxSyncTracker::markCalendarStarted($this->account);
    MailboxSyncTracker::setCalendarRunTotal($this->account, 4);
    MailboxSyncTracker::bumpCalendarProcessed($this->account);

    homeMeetings()
        ->assertJsonPath('import', null)
        ->assertJsonPath('items.*.title', ['Board review']);
});

it('shows mailbox sync progress in the meetings of the home page', function (): void {
    $this->account->update([
        'capabilities' => ['email' => true, 'calendar' => true],
        'sync_cursor' => null,
        'calendar_sync_cursor' => null,
        'initial_sync_imported' => 4,
        'initial_sync_estimated' => 100,
    ]);

    $this->get("/app/{$this->workspace->slug}")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('meetings.import.title', __('filament/pages/dashboard.meetings.syncing.title'))
        ->where('meetings.import.percent', null)
        ->where('meetings.items', null));
});

it('loads the day chosen in the calendar', function (): void {
    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Board review',
        'starts_at' => Date::parse('2026-09-21 16:00:00'),
        'ends_at' => Date::parse('2026-09-21 17:00:00'),
    ]);

    homeMeetings()->assertJsonPath('items', []);
    homeMeetings('2026-09-21')->assertJsonPath('items.*.title', ['Board review']);
});

it('jumps to the next day that has a meeting', function (): void {
    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Renewal call',
        'starts_at' => Date::parse('2026-09-12 16:00:00'),
        'ends_at' => Date::parse('2026-09-12 17:00:00'),
    ]);

    homeMeetings()->assertJsonPath('items', [])->assertJsonPath('next', '2026-09-12');
    homeMeetings('2026-09-12')->assertJsonPath('items.*.title', ['Renewal call']);
});

it('offers no next day when no later meeting exists', function (): void {
    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Past sync',
        'starts_at' => Date::parse('2026-09-01 16:00:00'),
        'ends_at' => Date::parse('2026-09-01 17:00:00'),
    ]);

    homeMeetings()->assertJsonPath('items', [])->assertJsonPath('next', null);
});

it('shows a meeting that starts on the selected local day', function (): void {
    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Call',
        'starts_at' => Date::parse('2026-09-09 16:00:00'),
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
        'all_day' => false,
    ]);

    homeMeetings()
        ->assertJsonPath('items.*.title', ['Call'])
        ->assertJsonPath('items.0.time', __('filament/pages/dashboard.meetings.time_range', ['start' => '4:00 PM', 'end' => '5:00 PM']));
});

it('does not show a meeting that starts on another day', function (): void {
    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Tomorrow standup',
        'starts_at' => Date::parse('2026-09-10 16:00:00'),
        'ends_at' => Date::parse('2026-09-10 17:00:00'),
        'all_day' => false,
    ]);

    homeMeetings()->assertJsonPath('items', []);
});

it('shows an all-day event on its calendar date for a viewer west of UTC', function (): void {
    $this->user->forceFill(['timezone' => 'America/Los_Angeles'])->save();

    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Company offsite',
        'starts_at' => Date::parse('2026-09-10 00:00:00', 'UTC'),
        'ends_at' => Date::parse('2026-09-10 00:00:00', 'UTC'),
        'all_day' => true,
    ]);

    homeMeetings('2026-09-10')
        ->assertJsonPath('items.*.title', ['Company offsite'])
        ->assertJsonPath('items.0.time', __('filament/pages/dashboard.meetings.all_day'))
        ->assertJsonPath('items.0.isAllDay', true);
});

it('shows a multi-day all-day event on every day in its range', function (): void {
    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Company offsite',
        'starts_at' => Date::parse('2026-09-10 00:00:00', 'UTC'),
        'ends_at' => Date::parse('2026-09-12 00:00:00', 'UTC'),
        'all_day' => true,
    ]);

    foreach (['2026-09-10', '2026-09-11', '2026-09-12'] as $day) {
        homeMeetings($day)->assertJsonPath('items.*.title', ['Company offsite']);
    }
    homeMeetings('2026-09-13')->assertJsonPath('items', []);
});

it('does not mark todays all-day event as past for a viewer west of UTC', function (): void {
    $this->travelTo(Date::parse('2026-09-10 17:00:00', 'UTC'));
    $this->user->forceFill(['timezone' => 'America/Los_Angeles'])->save();

    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Company offsite',
        'starts_at' => Date::parse('2026-09-10 00:00:00', 'UTC'),
        'ends_at' => Date::parse('2026-09-10 00:00:00', 'UTC'),
        'all_day' => true,
    ]);

    homeMeetings()
        ->assertJsonPath('items.*.title', ['Company offsite'])
        ->assertJsonPath('items.0.isPast', false);
});

it('does not show an all-day event on the previous local day for a viewer west of UTC', function (): void {
    $this->user->forceFill(['timezone' => 'America/Los_Angeles'])->save();

    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Company offsite',
        'starts_at' => Date::parse('2026-09-10 00:00:00', 'UTC'),
        'ends_at' => Date::parse('2026-09-10 00:00:00', 'UTC'),
        'all_day' => true,
    ]);

    homeMeetings()->assertJsonPath('items', []);
});

it('jumps to the calendar date of a later all-day event for a viewer west of UTC', function (): void {
    $this->user->forceFill(['timezone' => 'America/Los_Angeles'])->save();

    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Company offsite',
        'starts_at' => Date::parse('2026-09-10 00:00:00', 'UTC'),
        'ends_at' => Date::parse('2026-09-10 00:00:00', 'UTC'),
        'all_day' => true,
    ]);

    homeMeetings()->assertJsonPath('next', '2026-09-10');
    homeMeetings('2026-09-10')->assertJsonPath('items.*.title', ['Company offsite']);
});

it('lists a late-evening timed meeting on the local day for a viewer west of UTC', function (): void {
    $this->user->forceFill(['timezone' => 'America/Los_Angeles'])->save();

    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'West coast standup',
        'starts_at' => Date::parse('2026-09-10 04:00:00', 'UTC'),
        'ends_at' => Date::parse('2026-09-10 05:00:00', 'UTC'),
        'all_day' => false,
    ]);

    homeMeetings()->assertJsonPath('items.*.title', ['West coast standup']);
    homeMeetings('2026-09-10')->assertJsonPath('items', []);
});

it('shows one copy when two calendars share an ical uid', function (): void {
    $teammate = User::factory()->create();
    $otherAccount = ConnectedAccount::withoutEvents(
        fn (): ConnectedAccount => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $teammate->id,
        ])
    );
    $starts = Date::parse('2026-09-09 16:00:00');

    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $otherAccount->id,
        'title' => 'Shared weekly',
        'ical_uid' => 'weekly@example.test',
        'starts_at' => $starts,
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
    ]);
    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Shared weekly',
        'ical_uid' => 'weekly@example.test',
        'starts_at' => $starts,
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
    ]);

    homeMeetings()->assertJsonPath('items.*.title', ['Shared weekly']);
});

it('asks the user to sync a calendar when no mailbox is connected', function (): void {
    config()->set('services.azure.client_id');
    $this->account->delete();

    homeMeetings()
        ->assertJsonPath('items', null)
        ->assertJsonPath('connect.*.provider', ['gmail'])
        ->assertJsonPath('connect.0.url', fn (string $url): bool => str_contains($url, 'email-accounts/redirect/gmail') && str_contains($url, (string) $this->workspace->getKey()));
});

it('offers a Microsoft mailbox on Home once a Microsoft mailbox client is configured', function (): void {
    config()->set('services.azure.client_id', 'azure-client');
    $this->account->delete();

    homeMeetings()
        ->assertJsonPath('connect.*.provider', ['gmail', 'azure'])
        ->assertJsonPath('connect.1.label', __('filament/pages/email-accounts.actions.connect_azure'))
        ->assertJsonPath('connect.1.url', fn (string $url): bool => str_contains($url, 'email-accounts/redirect/azure'));
});

it('still asks to sync when the only mailbox is disconnected', function (): void {
    $this->account->delete();

    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->disconnected()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));

    homeMeetings()->assertJsonPath('connect.0.provider', 'gmail')->assertJsonPath('items', null);
});

it('does not treat a mailbox of another member as the calendar of this member', function (): void {
    $this->account->delete();
    $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
    ]));

    homeMeetings()->assertJsonPath('connect.0.provider', 'gmail')->assertJsonPath('items', null);
});

it('drops the sync prompt once a mailbox is connected', function (): void {
    homeMeetings()->assertJsonPath('connect', null)->assertJsonPath('items', []);
});

it('colours the row by the answer of the member without showing the label', function (string $status, string $expectedTone, string $unexpectedLabel): void {
    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Call',
        'starts_at' => Date::parse('2026-09-09 16:00:00'),
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
        'response_status' => $status,
    ]);

    homeMeetings()
        ->assertJsonPath('items.0.tone', $expectedTone)
        ->assertDontSee($unexpectedLabel);
})->with([
    'accepted is green' => ['accepted', 'success', 'Accepted'],
    'declined is red' => ['declined', 'danger', 'Declined'],
    'maybe is orange' => ['tentative', 'warning', 'Maybe'],
    'pending is grey' => ['needsAction', 'gray', 'Pending'],
]);

it('does not list attendees on the home meeting row', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Staff call',
        'starts_at' => Date::parse('2026-09-09 16:00:00'),
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
    ]);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => 'Maya Chen',
        'email_address' => 'maya@example.test',
    ]);

    homeMeetings()
        ->assertJsonPath('items.*.title', ['Staff call'])
        ->assertDontSee('Maya Chen')
        ->assertDontSee('maya@example.test');
});

it('names a linked person in the home meeting', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Call',
        'starts_at' => Date::parse('2026-09-09 16:00:00'),
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
    ]);
    $person = People::factory()->for($this->workspace)->create(['name' => 'Maya Chen']);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => 'maya@example.test',
        'email_address' => 'maya@example.test',
        'contact_id' => $person->id,
        'is_organizer' => true,
    ]);

    homeMeetings()->assertDontSee('Maya Chen');
    homeMeeting($meeting)
        ->assertJsonPath('attendees.0.name', 'Maya Chen')
        ->assertJsonPath('attendees.0.email', 'maya@example.test')
        ->assertJsonPath('attendees.0.image', '');
});

it('names a guest of the home meeting from mailbox history without a person record', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Call',
        'starts_at' => Date::parse('2026-09-09 16:00:00'),
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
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
    ]);

    homeMeetings()->assertDontSee('Asmit Nepali');
    homeMeeting($meeting)
        ->assertJsonPath('attendees.0.name', 'Asmit Nepali')
        ->assertJsonPath('attendees.0.email', 'mail2asmitnepali@gmail.com')
        ->assertJsonPath('attendees.0.image', '');
});

it('names a guest of the home meeting from the own private email of the member', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Call',
        'starts_at' => Date::parse('2026-09-09 16:00:00'),
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
    ]);
    $mail = Email::factory()->private()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $this->account->id,
    ]);
    EmailParticipant::factory()->from()->create([
        'email_id' => $mail->id,
        'email_address' => 'own.private@example.test',
        'name' => 'Own Private Guest',
    ]);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => null,
        'email_address' => 'own.private@example.test',
        'is_organizer' => false,
    ]);

    homeMeeting($meeting)
        ->assertJsonPath('attendees.0.name', 'Own Private Guest')
        ->assertJsonPath('attendees.0.email', 'own.private@example.test');
});

it('does not name a guest of the home meeting from a private email of another member', function (): void {
    $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $teammateAccount = ConnectedAccount::withoutEvents(
        fn (): ConnectedAccount => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $teammate->id,
        ])
    );
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Call',
        'starts_at' => Date::parse('2026-09-09 16:00:00'),
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
    ]);
    $mail = Email::factory()->private()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
        'connected_account_id' => $teammateAccount->id,
    ]);
    EmailParticipant::factory()->from()->create([
        'email_id' => $mail->id,
        'email_address' => 'secret.guest@example.test',
        'name' => 'Secret Guest',
    ]);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => null,
        'email_address' => 'secret.guest@example.test',
        'is_organizer' => false,
    ]);

    homeMeeting($meeting)
        ->assertJsonPath('attendees.0.name', 'secret.guest@example.test')
        ->assertDontSee('Secret Guest');
});

it('does not name a guest of the home meeting from a mailbox-blocked email', function (): void {
    $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $teammateAccount = ConnectedAccount::withoutEvents(
        fn (): ConnectedAccount => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $teammate->id,
        ])
    );
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Call',
        'starts_at' => Date::parse('2026-09-09 16:00:00'),
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
    ]);
    $mail = Email::factory()->full()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
        'connected_account_id' => $teammateAccount->id,
        'is_internal' => false,
    ]);
    EmailParticipant::factory()->from()->create([
        'email_id' => $mail->id,
        'email_address' => 'spam@badactor.test',
        'name' => 'Blocked Sender',
    ]);
    EmailBlocklist::factory()->email('spam@badactor.test')->create([
        'user_id' => $teammate->id,
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $teammateAccount->id,
    ]);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => null,
        'email_address' => 'spam@badactor.test',
        'is_organizer' => false,
    ]);

    homeMeeting($meeting)
        ->assertJsonPath('attendees.0.name', 'spam@badactor.test')
        ->assertDontSee('Blocked Sender');
});

it('names a guest of the home meeting from a workspace-visible email of another member', function (): void {
    $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $teammateAccount = ConnectedAccount::withoutEvents(
        fn (): ConnectedAccount => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $teammate->id,
        ])
    );
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Call',
        'starts_at' => Date::parse('2026-09-09 16:00:00'),
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
    ]);
    $mail = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
        'connected_account_id' => $teammateAccount->id,
        'is_internal' => false,
    ]);
    EmailParticipant::factory()->from()->create([
        'email_id' => $mail->id,
        'email_address' => 'shared.guest@acme.test',
        'name' => 'Shared Guest',
    ]);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => null,
        'email_address' => 'shared.guest@acme.test',
        'is_organizer' => false,
    ]);

    homeMeeting($meeting)
        ->assertJsonPath('attendees.0.name', 'Shared Guest')
        ->assertJsonPath('attendees.0.email', 'shared.guest@acme.test');
});

it('does not name a guest of the home meeting after the member for a different connected mailbox', function (): void {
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
        'title' => 'Call',
        'starts_at' => Date::parse('2026-09-09 16:00:00'),
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
    ]);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => 'Whiteshark Devs',
        'email_address' => 'whiteshark.devs@example.test',
        'is_self' => false,
        'is_organizer' => false,
    ]);

    homeMeeting($meeting)
        ->assertJsonPath('attendees.0.name', 'Whiteshark Devs')
        ->assertDontSee('Oliver Workspace');
});

it('shows a guest of the home meeting without a name by their address and no picture', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Call',
        'starts_at' => Date::parse('2026-09-09 16:00:00'),
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
    ]);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => null,
        'email_address' => 'only@example.test',
        'is_organizer' => false,
    ]);

    homeMeetings()->assertDontSee('only@example.test');
    homeMeeting($meeting)
        ->assertJsonPath('attendees.0.name', 'only@example.test')
        ->assertJsonPath('attendees.0.image', '');
});

it('names a guest of the home meeting whose address the calendar lists twice', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Call',
        'starts_at' => Date::parse('2026-09-09 16:00:00'),
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
    ]);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => 'Maya Chen',
        'email_address' => 'maya@example.test',
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => 'maya@example.test',
        'email_address' => 'maya@example.test',
    ]);

    homeMeeting($meeting)
        ->assertJsonPath('attendees.0.name', 'Maya Chen')
        ->assertJsonPath('attendees.0.email', 'maya@example.test');
});

it('marks an in-progress meeting as happening now', function (): void {
    $this->travelTo(Date::parse('2026-09-09 16:30:00'));

    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Call',
        'starts_at' => Date::parse('2026-09-09 16:00:00'),
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
        'all_day' => false,
    ]);

    homeMeetings()->assertJsonPath('items.0.isNow', true);
});

it('marks a meeting in the past', function (): void {
    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Morning sync',
        'starts_at' => Date::parse('2026-09-09 10:00:00'),
        'ends_at' => Date::parse('2026-09-09 10:30:00'),
        'all_day' => false,
    ]);

    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Afternoon review',
        'starts_at' => Date::parse('2026-09-09 16:00:00'),
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
        'all_day' => false,
    ]);

    homeMeetings()
        ->assertJsonPath('items.*.title', ['Morning sync', 'Afternoon review'])
        ->assertJsonPath('items.*.isPast', [true, false]);
});

it('marks an opened meeting in the past', function (): void {
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Morning sync',
        'starts_at' => Date::parse('2026-09-09 10:00:00'),
        'ends_at' => Date::parse('2026-09-09 10:30:00'),
    ]);

    homeMeeting($meeting)->assertJsonPath('title', 'Morning sync')->assertJsonPath('isPast', true);
});

it('does not mark a later meeting as happening now', function (): void {
    Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Call',
        'starts_at' => Date::parse('2026-09-09 16:00:00'),
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
        'all_day' => false,
    ]);

    homeMeetings()->assertJsonPath('items.0.title', 'Call')->assertJsonPath('items.0.isNow', false);
});

it('names a self attendee from the meeting mailbox when viewing the copy of another member', function (): void {
    $this->user->forceFill(['name' => 'Alice Viewer'])->save();

    $bob = User::factory()->create([
        'name' => 'Bob Owner',
        'email' => 'bob@example.com',
    ]);
    $bob->workspaces()->attach($this->workspace, ['role' => 'admin']);
    $bob->forceFill(['current_workspace_id' => $this->workspace->id])->save();

    $bobAccount = ConnectedAccount::withoutEvents(
        fn (): ConnectedAccount => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $bob->id,
            'email_address' => 'bob@example.com',
        ])
    );

    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $bobAccount->id,
        'title' => 'Shared standup',
        'starts_at' => Date::parse('2026-09-09 16:00:00'),
        'ends_at' => Date::parse('2026-09-09 17:00:00'),
    ]);

    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => 'Calendar Bob',
        'email_address' => 'bob@example.com',
        'is_self' => true,
        'is_organizer' => true,
        'response_status' => AttendeeResponseStatus::ACCEPTED,
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => 'Alice Viewer',
        'email_address' => strtolower((string) $this->user->email),
        'is_self' => false,
        'response_status' => AttendeeResponseStatus::ACCEPTED,
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => 'Guest',
        'email_address' => 'guest@acme.test',
        'is_self' => false,
    ]);

    homeMeetings()->assertJsonPath('items.*.title', ['Shared standup']);
    homeMeeting($meeting)
        ->assertJsonPath('attendees.0.name', 'Bob Owner')
        ->assertJsonPath('attendees.0.isHost', true);
});

function homeMeetings(?string $day = null): TestResponse
{
    $query = $day === null ? '' : "?day={$day}";

    return test()->getJson('/app/'.test()->workspace->slug."/frame/meetings{$query}")->assertOk();
}

function homeMeeting(Meeting $meeting): TestResponse
{
    return test()->getJson('/app/'.test()->workspace->slug."/frame/meetings/{$meeting->getKey()}")->assertOk();
}
