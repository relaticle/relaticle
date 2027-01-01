<?php

declare(strict_types=1);

use App\Enums\CustomAttributes\PeopleField;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Testing\TestResponse;
use Relaticle\EmailIntegration\Enums\AttendeeResponseStatus;
use Relaticle\EmailIntegration\Http\Controllers\MeetingController;
use Relaticle\EmailIntegration\Http\Controllers\RecordMeetingController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailBlocklist;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Models\MeetingAttendee;
use Relaticle\EmailIntegration\Queries\RecordMeetingsQuery;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;
use Relaticle\EmailIntegration\Services\MeetingParticipantStackPresenter;
use Relaticle\EmailIntegration\Services\MeetingPresenter;

mutates(RecordMeetingController::class, MeetingController::class, RecordMeetingsQuery::class, MeetingPresenter::class, EmailVisibilityService::class, MeetingParticipantStackPresenter::class);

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

function recordMeetingsUrl(Model $record, ?Meeting $meeting = null): string
{
    $records = match (true) {
        $record instanceof Company => 'companies',
        $record instanceof Opportunity => 'opportunities',
        default => 'people',
    };
    $parameters = ['workspace' => $record->workspace, 'records' => $records, 'record' => $record->getKey()];

    return $meeting instanceof Meeting
        ? route('app.records.meetings.show', [...$parameters, 'meeting' => $meeting->getKey()])
        : route('app.records.meetings.index', $parameters);
}

function recordMeetingsOf(Model $record): TestResponse
{
    return test()->getJson(recordMeetingsUrl($record))->assertOk();
}

it('shows meetings linked to this person only', function (): void {
    $person = People::factory()->for($this->workspace)->create();

    $linked = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);
    $linked->people()->attach($person, ['link_source' => 'manual']);

    $other = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);

    expect(recordMeetingsOf($person)->json('data.*.id'))->toBe([$linked->id]);
});

it('shows one copy per occurrence and prefers the viewers calendar', function (string $type): void {
    $person = match ($type) {
        'company' => Company::factory()->for($this->workspace)->create(),
        'opportunity' => Opportunity::factory()->for($this->workspace)->create(),
        default => People::factory()->for($this->workspace)->create(),
    };
    $teammate = User::factory()->create();
    $otherAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
    ]));
    $starts = now()->startOfHour();
    $otherCopy = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $otherAccount->id,
        'ical_uid' => 'weekly@example.test',
        'starts_at' => $starts,
    ]);
    $ownCopy = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'ical_uid' => 'weekly@example.test',
        'starts_at' => $starts,
    ]);
    $nextWeek = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'ical_uid' => 'weekly@example.test',
        'starts_at' => $starts->addWeek(),
    ]);
    foreach ([$otherCopy, $ownCopy, $nextWeek] as $meeting) {
        $person->meetings()->attach($meeting, ['link_source' => 'manual']);
    }

    expect(recordMeetingsOf($person)->json('data.*.id'))->toEqualCanonicalizing([$ownCopy->id, $nextWeek->id]);
})->with(['person', 'company', 'opportunity']);

it('does not merge meetings without a shared calendar identity', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $meetings = Meeting::factory()->count(2)->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Same title and time',
        'starts_at' => now()->startOfHour(),
        'ical_uid' => null,
    ]);
    $person->meetings()->attach($meetings->modelKeys(), ['link_source' => 'manual']);

    expect(recordMeetingsOf($person)->json('data.*.id'))->toEqualCanonicalizing($meetings->modelKeys());
});

it('does not let a hidden or unrelated copy suppress a linked visible meeting', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $teammate = User::factory()->create();
    $otherAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
    ]));
    $attributes = ['workspace_id' => $this->workspace->id, 'ical_uid' => 'same@example.test', 'starts_at' => now()->startOfHour()];
    $hidden = Meeting::factory()->create([...$attributes, 'connected_account_id' => $this->account->id, 'organizer_email' => 'hidden@example.test']);
    $unrelated = Meeting::factory()->create([...$attributes, 'connected_account_id' => $this->account->id]);
    $visible = Meeting::factory()->create([...$attributes, 'connected_account_id' => $otherAccount->id]);
    $person->meetings()->attach([$hidden->id, $visible->id], ['link_source' => 'manual']);
    EmailBlocklist::factory()->email('hidden@example.test')->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $this->account->id,
    ]);

    expect(recordMeetingsOf($person)->json('data.*.id'))->toBe([$visible->id]);
    $this->getJson(recordMeetingsUrl($person, $hidden))->assertNotFound();
    $this->getJson(recordMeetingsUrl($person, $unrelated))->assertNotFound();
});

it('shows the viewers response on a teammates linked copy', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $teammate = User::factory()->create();
    $otherAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
    ]));
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $otherAccount->id,
        'response_status' => AttendeeResponseStatus::ACCEPTED,
    ]);
    $meeting->people()->attach($person, ['link_source' => 'manual']);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'email_address' => $this->account->email_address,
        'response_status' => AttendeeResponseStatus::DECLINED,
    ]);

    recordMeetingsOf($person)->assertJsonPath('data.0.response.label', AttendeeResponseStatus::DECLINED->getLabel());
    $this->getJson(recordMeetingsUrl($person, $meeting))->assertJsonPath('response.value', AttendeeResponseStatus::DECLINED->value);
});

it('hides meetings on a protected person', function (): void {
    $person = People::factory()->for($this->workspace)->create();

    $emailsField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->id)
        ->where('entity_type', 'people')
        ->where('code', PeopleField::EMAILS->value)
        ->firstOrFail();

    $person->saveCustomAttributeValue($emailsField, [$this->user->email], $this->workspace);

    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Hidden on the protected record',
    ]);
    $meeting->people()->attach($person, ['link_source' => 'manual']);

    recordMeetingsOf($person)
        ->assertJsonPath('hidden.heading', __('filament/pages/record-emails.protected.heading'))
        ->assertJsonPath('data', []);
    $this->getJson(recordMeetingsUrl($person, $meeting))->assertNotFound();
});

it('lists the first attendees of a meeting and counts the rest', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Stacked Attendees Meeting',
    ]);
    $meeting->people()->attach($person, ['link_source' => 'manual']);

    foreach (['Alice Alpha', 'Bob Beta', 'Carol Gamma', 'Dave Delta'] as $name) {
        MeetingAttendee::factory()->create([
            'meeting_id' => $meeting->id,
            'name' => $name,
            'email_address' => mb_strtolower(str_replace(' ', '.', $name)).'@example.test',
        ]);
    }

    recordMeetingsOf($person)
        ->assertJsonCount(3, 'data.0.attendees.shown')
        ->assertJsonPath('data.0.attendees.more', 1)
        ->assertJsonPath('data.0.attendees.moreNames', fn (string $names): bool => str_contains($names, 'Dave Delta'));
});

it('opens a meeting of the person with its host and its linked records', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $starts = now()->startOfHour();
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Shared Detail Meeting',
        'starts_at' => $starts,
        'ends_at' => $starts->copy()->addHour(),
        'response_status' => AttendeeResponseStatus::ACCEPTED,
    ]);
    $meeting->people()->attach($person, ['link_source' => 'manual']);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => 'Host Person',
        'is_organizer' => true,
        'response_status' => AttendeeResponseStatus::ACCEPTED,
    ]);

    $this->getJson(recordMeetingsUrl($person, $meeting))
        ->assertOk()
        ->assertJsonPath('title', 'Shared Detail Meeting')
        ->assertJsonPath('attendees.0.name', 'Host Person')
        ->assertJsonPath('attendees.0.isHost', true)
        ->assertJsonPath('linked.*.name', [$person->name]);
});
