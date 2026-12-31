<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Filament\Resources\CompanyResource;
use App\Models\Company;
use App\Models\People;
use App\Models\User;
use Relaticle\EmailIntegration\Enums\AttendeeResponseStatus;
use Relaticle\EmailIntegration\Exceptions\MeetingResponseFailed;
use Relaticle\EmailIntegration\Http\Controllers\MeetingController;
use Relaticle\EmailIntegration\Http\Controllers\MeetingLinkController;
use Relaticle\EmailIntegration\Http\Controllers\MeetingResponseController;
use Relaticle\EmailIntegration\Http\Controllers\RecordMeetingController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Models\MeetingAttendee;
use Relaticle\EmailIntegration\Queries\RecordMeetingsQuery;
use Relaticle\EmailIntegration\Services\Contracts\CalendarServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\Contracts\CalendarServiceInterface;
use Relaticle\EmailIntegration\Services\MeetingPresenter;

mutates(RecordMeetingController::class, MeetingController::class, MeetingLinkController::class, MeetingResponseController::class, MeetingPresenter::class, RecordMeetingsQuery::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-10 10:00:00');
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->getKey(), 'user_id' => $this->user->getKey(), 'email_address' => 'me@example.com',
        'capabilities' => ['email' => true, 'calendar' => true],
    ]));
    $this->company = Company::factory()->for($this->workspace)->create();
    $this->meeting = function (array $attributes = []): Meeting {
        $meeting = Meeting::factory()->create(['workspace_id' => $this->workspace->getKey(), 'connected_account_id' => $this->account->getKey(), ...$attributes]);
        $this->company->meetings()->attach($meeting->getKey());

        return $meeting;
    };
    $this->url = CompanyResource::getUrl(panel: 'app', tenant: $this->workspace)."/{$this->company->getKey()}/meetings";
});

it('lists the meetings of the company, newest first, and searches, filters and turns them round', function (): void {
    ($this->meeting)(['title' => 'Kickoff call', 'starts_at' => now()->subWeek(), 'ends_at' => now()->subWeek()->addHour()]);
    ($this->meeting)(['title' => 'Renewal 100% review', 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHour()]);
    Meeting::factory()->create(['workspace_id' => $this->workspace->getKey(), 'connected_account_id' => $this->account->getKey(), 'title' => 'Another company']);
    $titles = fn (string $query): array => $this->getJson("{$this->url}?{$query}")->assertOk()->json('data.*.title');

    expect($titles(''))->toBe(['Renewal 100% review', 'Kickoff call'])
        ->and($titles('sort=starts_at:asc'))->toBe(['Kickoff call', 'Renewal 100% review'])
        ->and($titles('when=upcoming'))->toBe(['Renewal 100% review'])
        ->and($titles('when=past'))->toBe(['Kickoff call'])
        ->and($titles('search=call+KICK'))->toBe(['Kickoff call'])
        ->and($titles('search='.urlencode('0% r')))->toBe(['Renewal 100% review'])
        ->and($titles('search=%25+call'))->toBe([]);

    $this->getJson("{$this->url}?sort=title:asc")->assertJsonValidationErrorFor('sort');
});

it('shows the time in the zone of the reader', function (): void {
    $this->user->forceFill(['timezone' => 'Asia/Yerevan'])->save();
    $meeting = ($this->meeting)(['starts_at' => '2026-11-11 21:30:00', 'ends_at' => '2026-11-11 22:00:00']);

    $this->getJson($this->url)->assertJsonPath('data.0.time', 'Nov 12, 2026 · 1:30 AM');
    $this->getJson("{$this->url}/{$meeting->getKey()}")->assertJsonPath('month', 'NOV')->assertJsonPath('day', '12')->assertJsonPath('isPast', false);
});

it('opens a meeting with its people, its records and a description without scripts', function (): void {
    $meeting = ($this->meeting)([
        'title' => 'Pricing', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour(),
        'join_url' => 'https://meet.example.com/abc', 'location' => 'https://maps.example.com/office', 'html_link' => null,
        'description' => '<p>Bring the quote</p><script>alert(1)</script>',
    ]);
    $person = People::factory()->for($this->workspace)->create(['name' => 'Hannah Brooks']);
    MeetingAttendee::factory()->for($meeting)->create(['name' => 'Guest', 'email_address' => 'guest@example.com']);
    MeetingAttendee::factory()->for($meeting)->create(['name' => 'Hannah', 'email_address' => 'hannah@example.com', 'contact_id' => $person->getKey(), 'is_organizer' => true]);

    $this->getJson("{$this->url}/{$meeting->getKey()}")
        ->assertOk()
        ->assertJsonPath('joinUrl', 'https://meet.example.com/abc')
        ->assertJsonPath('place', ['location' => 'https://maps.example.com/office', 'location_url' => 'https://maps.example.com/office', 'calendar_url' => null])
        ->assertJsonPath('attendees.*.email', ['hannah@example.com', 'guest@example.com'])
        ->assertJsonPath('attendees.*.isHost', [true, false])
        ->assertJsonPath('linked.*.id', [$this->company->getKey()])
        ->assertJsonPath('canLink', true)
        ->assertJsonPath('description', '<p>Bring the quote</p>');
});

it('hides a meeting that is not on the company, or on a company of another workspace', function (): void {
    $elsewhere = Meeting::factory()->create(['workspace_id' => $this->workspace->getKey(), 'connected_account_id' => $this->account->getKey()]);
    $foreign = Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create();

    $this->getJson("{$this->url}/{$elsewhere->getKey()}")->assertNotFound();
    $this->postJson("{$this->url}/{$elsewhere->getKey()}/links", ['entity' => 'company', 'id' => $this->company->getKey()])->assertNotFound();
    $this->putJson("{$this->url}/{$elsewhere->getKey()}/answer", ['answer' => 'accepted'])->assertNotFound();
    $this->getJson(str_replace($this->company->getKey(), $foreign->getKey(), $this->url))->assertNotFound();
});

it('links a meeting to a record of the workspace and takes the link away', function (): void {
    $meeting = ($this->meeting)();
    $person = People::factory()->for($this->workspace)->create();
    $foreign = People::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create();
    $links = "{$this->url}/{$meeting->getKey()}/links";

    $this->postJson($links, ['entity' => 'people', 'id' => $person->getKey()])->assertOk()->assertJsonPath('status', 'success');
    expect($meeting->people()->pluck('people.id')->all())->toBe([$person->getKey()]);

    $this->postJson($links, ['entity' => 'people', 'id' => $foreign->getKey()])->assertNotFound();
    $this->postJson($links, ['entity' => 'task', 'id' => $person->getKey()])->assertJsonValidationErrorFor('entity');

    $this->deleteJson($links, ['entity' => 'people', 'id' => $person->getKey()])->assertOk();
    $this->deleteJson($links, ['entity' => 'company', 'id' => $this->company->getKey()])->assertOk();
    expect($meeting->people()->count())->toBe(0)
        ->and($this->getJson($this->url)->json('data'))->toBe([]);
});

it('keeps a viewer from linking and unlinking a meeting', function (): void {
    $meeting = ($this->meeting)();
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer);
    $record = ['entity' => 'company', 'id' => $this->company->getKey()];

    $this->getJson("{$this->url}/{$meeting->getKey()}")->assertOk()->assertJsonPath('canLink', false)->assertJsonPath('canRespond', false);
    $this->postJson("{$this->url}/{$meeting->getKey()}/links", $record)->assertForbidden();
    $this->deleteJson("{$this->url}/{$meeting->getKey()}/links", $record)->assertForbidden();
    expect($meeting->companies()->count())->toBe(1);
});

it('answers an invitation in the calendar and says when the calendar refused', function (): void {
    $meeting = ($this->meeting)(['response_status' => AttendeeResponseStatus::NEEDS_ACTION, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour()]);
    MeetingAttendee::factory()->for($meeting)->create(['email_address' => 'me@example.com', 'is_self' => true, 'response_status' => AttendeeResponseStatus::NEEDS_ACTION]);
    $calendar = Mockery::mock(CalendarServiceInterface::class);
    $calendar->shouldReceive('respondToEvent')->twice()->andReturnUsing(fn (): null => null, fn () => throw MeetingResponseFailed::fromProvider(new RuntimeException('down')));
    $this->mock(CalendarServiceFactoryInterface::class)->shouldReceive('make')->andReturn($calendar);
    $answer = "{$this->url}/{$meeting->getKey()}/answer";

    $this->getJson("{$this->url}/{$meeting->getKey()}")->assertJsonPath('response.value', 'needsAction')->assertJsonPath('canRespond', true);

    $this->putJson($answer, ['answer' => 'tentative'])->assertOk()->assertJsonPath('status', 'success');
    $this->getJson($this->url)->assertJsonPath('data.0.response.label', AttendeeResponseStatus::TENTATIVE->getLabel());

    $this->putJson($answer, ['answer' => 'declined'])->assertOk()->assertJsonPath('status', 'danger');
    $this->putJson($answer, ['answer' => 'needsAction'])->assertJsonValidationErrorFor('answer');
    $this->getJson($this->url)->assertJsonPath('data.0.response.label', AttendeeResponseStatus::TENTATIVE->getLabel());
});
