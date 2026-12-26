<?php

declare(strict_types=1);

use App\Features\EmailIntegration;
use App\Livewire\App\CommandMenu;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Enums\AttendeeResponseStatus;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Models\MeetingAttendee;
use Relaticle\EmailIntegration\Services\ListMeetingsForDay;

mutates(CommandMenu::class, ListMeetingsForDay::class);

beforeEach(function (): void {
    $this->travelTo('2026-09-09 15:00:00');
    $this->user = User::factory()->withWorkspace()->create(['timezone' => 'UTC']);
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $this->account = mailboxFor($this->user);
    $this->menu = fn (): CommandMenu => livewire(CommandMenu::class)->instance();
});

function mailboxFor(User $user): ConnectedAccount
{
    return ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => test()->workspace->id,
        'user_id' => $user->id,
    ]));
}

/** @param array<string, mixed> $attributes */
function meetingAt(string $startsAt, string $endsAt, string $title, array $attributes = []): Meeting
{
    return Meeting::factory()->create([
        'workspace_id' => test()->workspace->id,
        'connected_account_id' => test()->account->id,
        'title' => $title,
        'starts_at' => Date::parse($startsAt),
        'ends_at' => Date::parse($endsAt),
        ...$attributes,
    ]);
}

it('lists three upcoming meetings, soonest first, and three recent, latest first', function (): void {
    foreach ([13, 11, 10, 12] as $day) {
        meetingAt("2026-09-{$day} 09:00", "2026-09-{$day} 10:00", "Upcoming {$day}");
    }
    foreach ([5, 8, 6, 7] as $day) {
        meetingAt("2026-09-0{$day} 09:00", "2026-09-0{$day} 10:00", "Recent {$day}");
    }

    $rows = ($this->menu)()->meetings();

    expect(array_column($rows, 'name'))->toBe(['Upcoming 10', 'Upcoming 11', 'Upcoming 12', 'Recent 8', 'Recent 7', 'Recent 6'])
        ->and(array_column($rows, 'isPast'))->toBe([false, false, false, true, true, true])
        ->and($rows[0])->toMatchArray(['kind' => 'meeting', 'type' => 'meeting', 'key' => "meeting:{$rows[0]['id']}"])
        ->and($rows[0]['hint'])->toContain('Sep 10', '9:00 AM');
});

it('reaches past the last month when a member has met less often', function (): void {
    meetingAt('2026-09-07 09:00', '2026-09-07 10:00', 'Review');
    meetingAt('2026-05-04 09:00', '2026-05-04 10:00', 'Kickoff');
    meetingAt('2025-11-03 09:00', '2025-11-03 10:00', 'Intro');

    expect(array_column(($this->menu)()->meetings(), 'name'))->toBe(['Review', 'Kickoff', 'Intro']);
});

it('counts a meeting in progress and an all-day meeting today as upcoming', function (): void {
    $this->user->update(['timezone' => 'America/Los_Angeles']);
    meetingAt('2026-09-09 14:30', '2026-09-09 15:30', 'In progress');
    meetingAt('2026-09-09 00:00', '2026-09-09 00:00', 'Conference', ['all_day' => true]);
    meetingAt('2026-09-08 00:00', '2026-09-08 00:00', 'Offsite', ['all_day' => true]);
    meetingAt('2026-09-09 14:00', '2026-09-09 15:00', 'Just ended');

    expect(collect(($this->menu)()->meetings())->groupBy('isPast')->map->pluck('name')->all())->toEqual([
        0 => collect(['Conference', 'In progress']),
        1 => collect(['Just ended', 'Offsite']),
    ]);
});

it('lists a meeting synced from two mailboxes once, from the member own mailbox', function (): void {
    $teammate = User::factory()->create();
    $copies = [];
    foreach ([mailboxFor($teammate), $this->account] as $account) {
        $copies[] = $meeting = meetingAt('2026-09-10 09:00', '2026-09-10 10:00', 'Halden kickoff', ['connected_account_id' => $account->id, 'ical_uid' => 'kickoff@halden.test']);
        MeetingAttendee::factory()->create(['meeting_id' => $meeting->id, 'email_address' => $this->user->email]);
    }

    expect(array_column(($this->menu)()->meetings(), 'id'))->toBe([(string) $copies[1]->id]);
});

it('lists three meetings when each one is synced from many mailboxes', function (): void {
    $mailboxes = collect(range(1, 9))->map(fn (): ConnectedAccount => mailboxFor(User::factory()->create()));

    foreach (['Kickoff' => 10, 'Review' => 11, 'Retro' => 12] as $title => $day) {
        foreach ([$this->account, ...$mailboxes] as $mailbox) {
            $copy = meetingAt("2026-09-{$day} 09:00", "2026-09-{$day} 10:00", $title, ['ical_uid' => "{$title}@test", 'connected_account_id' => $mailbox->id]);
            MeetingAttendee::factory()->create(['meeting_id' => $copy->id, 'email_address' => $this->account->email_address]);
        }
    }

    expect(array_column(($this->menu)()->meetings(), 'name'))->toBe(['Kickoff', 'Review', 'Retro']);
});

it('hides a meeting the member may not see', function (): void {
    $hidden = meetingAt('2026-09-10 09:00', '2026-09-10 10:00', 'Board review', ['connected_account_id' => mailboxFor(User::factory()->create())->id]);

    expect(($this->menu)()->meetings())->toBe([])
        ->and(($this->menu)()->preview('meeting', (string) $hidden->id))->toBeNull();
});

it('shows the time, the reply and the guests in the side panel', function (): void {
    $meeting = meetingAt('2026-09-10 09:00', '2026-09-10 10:00', 'Halden <b>kickoff</b>', ['response_status' => AttendeeResponseStatus::TENTATIVE]);
    MeetingAttendee::factory()->create(['meeting_id' => $meeting->id, 'name' => 'Maya Patel', 'email_address' => 'maya@halden.test', 'response_status' => AttendeeResponseStatus::ACCEPTED]);

    expect(($this->menu)()->preview('meeting', (string) $meeting->id))
        ->toContain('Halden &lt;b&gt;kickoff', '9:00 AM', '10:00 AM', 'Maya Patel', 'maya@halden.test', AttendeeResponseStatus::TENTATIVE->getLabel(), AttendeeResponseStatus::ACCEPTED->getLabel());
});

it('lists no meetings while the email feature is off', function (): void {
    $meeting = meetingAt('2026-09-10 09:00', '2026-09-10 10:00', 'Halden kickoff');
    Feature::define(EmailIntegration::class, false);

    expect(($this->menu)()->meetings())->toBe([])
        ->and(($this->menu)()->preview('meeting', (string) $meeting->id))->toBeNull();
});

it('lists no meetings without a connected mailbox', function (): void {
    $meeting = meetingAt('2026-09-10 09:00', '2026-09-10 10:00', 'Halden kickoff', ['connected_account_id' => mailboxFor(User::factory()->create())->id]);
    MeetingAttendee::factory()->create(['meeting_id' => $meeting->id, 'email_address' => $this->user->email]);
    $this->account->delete();

    expect(($this->menu)()->meetings())->toBe([]);
});
