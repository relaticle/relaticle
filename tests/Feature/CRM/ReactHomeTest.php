<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Features\OnboardSeed;
use App\Models\Company;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Frame\Support\ReactAddresses;
use App\Web\Home\Controllers\HomeController;
use App\Web\Home\Presenters\Greeting;
use App\Web\Home\ViewModels\HomeViewModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Enums\AttendeeResponseStatus;
use Relaticle\EmailIntegration\Http\Controllers\MeetingController;
use Relaticle\EmailIntegration\Http\Controllers\MeetingDayController;
use Relaticle\EmailIntegration\Http\Controllers\MeetingLinkController;
use Relaticle\EmailIntegration\Http\Controllers\MeetingResponseController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Queries\OpenedMeetingQuery;
use Relaticle\EmailIntegration\Services\Contracts\CalendarServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\Contracts\CalendarServiceInterface;
use Relaticle\EmailIntegration\Services\MeetingDayPresenter;
use Relaticle\OnboardSeed\OnboardSeedManager;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(HomeController::class, HomeViewModel::class, Greeting::class, ReactAddresses::class, MeetingDayController::class, MeetingController::class, MeetingLinkController::class, MeetingResponseController::class, MeetingDayPresenter::class, OpenedMeetingQuery::class);

beforeEach(function (): void {
    Feature::define(OnboardSeed::class, false);
    Feature::for(null)->activate(EmailIntegration::class);
    $this->travelTo('2026-11-13 10:00:00');

    $this->user = User::factory()->withWorkspace()->create(['name' => 'Dana Reed', 'timezone' => 'America/New_York']);
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    $this->url = route('app.home', $this->workspace);
    $this->meetings = "{$this->url}/frame/meetings";

    $this->mailbox = fn (array $attributes = []): ConnectedAccount => ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->getKey(),
        'user_id' => $this->user->getKey(),
        'email_address' => 'dana@example.com',
        'capabilities' => ['email' => true, 'calendar' => true],
        'sync_cursor' => 'done',
        'calendar_sync_cursor' => 'done',
        'last_synced_at' => now(),
        ...$attributes,
    ]));
    $this->meeting = fn (ConnectedAccount $account, string $title, string $start, string $end, array $attributes = []): Meeting => Meeting::factory()->create([
        'workspace_id' => $account->workspace_id, 'connected_account_id' => $account->getKey(), 'title' => $title, 'starts_at' => $start, 'ends_at' => $end, ...$attributes,
    ]);
    $this->task = function (string $title, ?string $due, ?User $assignee = null): Task {
        $task = Task::factory()->for($this->workspace)->create(['title' => $title, 'custom_attributes' => ['due_date' => $due]]);
        $task->assignees()->attach($assignee ?? $this->user);

        return $task;
    };
});

it('greets the member by the clock of their own time zone', function (?string $zone, string $greeting): void {
    $this->user->forceFill(['timezone' => $zone])->save();

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('Home/Index')->where('greeting', $greeting));
})->with([
    'five in the morning' => ['America/New_York', 'Good morning, Dana.'],
    'two in the afternoon' => ['Asia/Yerevan', 'Good afternoon, Dana.'],
    'six in the evening' => ['Asia/Singapore', 'Good evening, Dana.'],
    'not known yet' => [null, 'Welcome, Dana.'],
]);

it('greets a freshly seeded workspace by the clock, with no assistant message in its place', function (): void {
    $this->travelTo(new DateTimeImmutable('2026-08-25 08:00:00', new DateTimeZone('UTC')));
    $owner = User::factory()->withPersonalWorkspace()->create(['name' => 'Dana Reed', 'timezone' => 'UTC']);
    expect(resolve(OnboardSeedManager::class)->generateFor($owner, $owner->currentWorkspace, 'sales'))->toBeTrue();

    $this->actingAs($owner)->get(route('app.home', $owner->currentWorkspace))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Home/Index')
        ->where('greeting', 'Good morning, Dana.'));
});

it('lists the open tasks of the member, the most pressing first', function (): void {
    $colleague = User::factory()->create();
    $this->workspace->users()->attach($colleague, ['role' => WorkspaceRole::Member->value]);
    ($this->task)('Without a date', null);
    ($this->task)('Next year', '2027-01-05 15:00:00');
    ($this->task)('Late', '2026-11-12 15:00:00')->companies()->attach(Company::factory()->for($this->workspace)->create(['name' => 'Acme']));
    ($this->task)('Today, but tomorrow in London', '2026-11-14 03:30:00');
    ($this->task)('Of a colleague', '2026-11-13 15:00:00', $colleague);
    $done = WorkspaceCustomAttribute::byCode($this->workspace->id, 'task', 'status')->load('options')->options->firstWhere('name', 'Done');
    ($this->task)('Done', '2026-11-13 15:00:00')->update(['custom_attributes' => ['status' => (string) $done->getKey()]]);

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('tasks.items', fn (Collection $tasks): bool => $tasks->pluck('title')->all() === ['Late', 'Today, but tomorrow in London', 'Next year', 'Without a date']
            && $tasks->pluck('due.text')->all() === ['Nov 12', 'Nov 13', 'Jan 5, 2027', null]
            && $tasks->pluck('due.isPressing')->all() === [true, true, false, null]
            && $tasks->pluck('company')->all() === ['Acme', null, null, null])
        ->where('tasks.canTick', true)
        ->where('tasks.canUpdate', true)
        ->where('tasks.canCreate', true));
});

it('offers a viewer nothing to make or change', function (): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);

    $this->actingAs($viewer)->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Home/Index')
        ->where('tasks.canUpdate', false)
        ->where('tasks.canCreate', false)
        ->where('creatable', []));
});

it('offers each type of record a member may make, on its own list', function (): void {
    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('creatable', fn (Collection $rows): bool => $rows->pluck('url')->map(fn (string $url): string => Str::after($url, "{$this->url}/"))->all() === ['people?action=create', 'companies?action=create', 'opportunities?action=create', 'tasks?action=create', 'notes?action=create'])
        ->where('urls.chat', "{$this->url}/chats"));
});

it('brings the meetings of the member of today along, in their own time zone', function (): void {
    $account = ($this->mailbox)();
    ($this->meeting)($account, 'Yesterday evening', '2026-11-13 04:00:00', '2026-11-13 04:30:00');
    ($this->meeting)($account, 'Breakfast', '2026-11-13 09:00:00', '2026-11-13 09:30:00');
    ($this->meeting)($account, 'Standup', '2026-11-13 09:45:00', '2026-11-13 10:15:00', ['response_status' => AttendeeResponseStatus::TENTATIVE]);
    ($this->meeting)($account, 'Late call', '2026-11-14 04:30:00', '2026-11-14 04:30:00');
    ($this->meeting)($account, 'Offsite', '2026-11-13 00:00:00', '2026-11-13 00:00:00', ['all_day' => true]);

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('meetings.day', '2026-11-13')
        ->where('meetings.prefix', 'Today,')
        ->where('meetings.date', 'Nov 13')
        ->where('meetings.connect', null)
        ->where('meetings.import', null)
        ->where('meetings.items', fn (Collection $items): bool => $items->pluck('time', 'title')->all() === ['Offsite' => 'All day', 'Breakfast' => '4:00 AM to 4:30 AM', 'Standup' => '4:45 AM to 5:15 AM', 'Late call' => '11:30 PM']
            && $items->pluck('isPast')->all() === [false, true, false, false]
            && $items->firstWhere('title', 'Standup')['isNow'] === true
            && $items->firstWhere('title', 'Standup')['tone'] === 'warning'));
});

it('shows another day and the next one that has a meeting', function (): void {
    ($this->meeting)(($this->mailbox)(), 'Renewal', '2026-11-20 15:00:00', '2026-11-20 16:00:00');

    $this->getJson($this->meetings)->assertOk()->assertJsonPath('items', [])->assertJsonPath('next', '2026-11-20');
    $this->getJson("{$this->meetings}?day=2026-11-20")->assertJsonPath('items.*.title', ['Renewal'])->assertJsonPath('prefix', 'Fri,')->assertJsonPath('next', null);
    $this->getJson("{$this->meetings}?day=2026-11-14")->assertJsonPath('prefix', 'Tomorrow,');
    $this->getJson("{$this->meetings}?day=2026-11-12")->assertJsonPath('prefix', 'Yesterday,');
    $this->getJson("{$this->meetings}?day=20-11-2026")->assertJsonValidationErrorFor('day');
});

it('asks a member without a mailbox of their own to connect one', function (): void {
    ($this->mailbox)(['user_id' => User::factory()->create()->getKey()]);
    config()->set(['services.gmail.client_id' => 'id', 'services.gmail.client_secret' => 'secret', 'services.azure.client_id' => null, 'services.azure.client_secret' => null]);

    $this->getJson($this->meetings)
        ->assertJsonPath('connect.*.provider', ['gmail'])
        ->assertJsonPath('items', null)
        ->assertJsonPath('next', null);
});

it('shows how far the first import is in place of the meetings', function (): void {
    ($this->meeting)(($this->mailbox)(['sync_cursor' => null, 'initial_sync_imported' => 12, 'initial_sync_estimated' => 40]), 'Hidden so far', '2026-11-13 15:00:00', '2026-11-13 16:00:00');

    $this->getJson($this->meetings)
        ->assertJsonPath('import.title', __('filament/pages/dashboard.meetings.syncing.title'))
        ->assertJsonPath('import.counts', ['12 emails synced'])
        ->assertJsonPath('import.percent', null)
        ->assertJsonPath('items', null)
        ->assertJsonPath('connect', null);
});

it('opens, answers and links a meeting of the member', function (): void {
    $meeting = ($this->meeting)(($this->mailbox)(), 'Pricing', '2026-11-13 15:00:00', '2026-11-13 16:00:00', ['response_status' => AttendeeResponseStatus::NEEDS_ACTION]);
    $company = Company::factory()->for($this->workspace)->create();
    $calendar = Mockery::mock(CalendarServiceInterface::class);
    $calendar->shouldReceive('respondToEvent')->once();
    $this->mock(CalendarServiceFactoryInterface::class)->shouldReceive('make')->andReturn($calendar);
    $url = "{$this->meetings}/{$meeting->getKey()}";
    $record = ['entity' => 'company', 'id' => $company->getKey()];

    $this->getJson($url)->assertOk()->assertJsonPath('title', 'Pricing')->assertJsonPath('linked', []);

    $this->putJson("{$url}/answer", ['answer' => 'accepted'])->assertOk()->assertJsonPath('status', 'success');
    expect($meeting->refresh()->response_status)->toBe(AttendeeResponseStatus::ACCEPTED);

    $this->postJson("{$url}/links", $record)->assertOk();
    $this->getJson($url)->assertJsonPath('linked.*.id', [$company->getKey()]);

    $this->deleteJson("{$url}/links", $record)->assertOk();
    $this->getJson($url)->assertJsonPath('linked', []);
});

it('hides the meetings of a colleague and of another workspace', function (): void {
    $colleague = User::factory()->create();
    $this->workspace->users()->attach($colleague, ['role' => WorkspaceRole::Member->value]);
    $stranger = User::factory()->withWorkspace()->create();
    $company = Company::factory()->for($this->workspace)->create();
    ($this->mailbox)();
    $hidden = array_map(
        fn (User $owner, Workspace $workspace): Meeting => ($this->meeting)(($this->mailbox)(['user_id' => $owner->getKey(), 'workspace_id' => $workspace->getKey(), 'email_address' => $owner->email]), 'Private', '2026-11-13 15:00:00', '2026-11-13 16:00:00'),
        [$colleague, $stranger, $this->user],
        [$this->workspace, $stranger->currentWorkspace, $stranger->currentWorkspace],
    );

    $this->getJson($this->meetings)->assertOk()->assertJsonPath('items', []);

    foreach ($hidden as $meeting) {
        $this->getJson("{$this->meetings}/{$meeting->getKey()}")->assertNotFound();
        $this->putJson("{$this->meetings}/{$meeting->getKey()}/answer", ['answer' => 'accepted'])->assertNotFound();
        $this->postJson("{$this->meetings}/{$meeting->getKey()}/links", ['entity' => 'company', 'id' => $company->getKey()])->assertNotFound();
    }
});

it('leaves the meetings out while email is switched off', function (): void {
    Feature::define(EmailIntegration::class, false);

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('Home/Index')->where('meetings', null));
    expect($this->getJson($this->meetings)->status())->toBeGreaterThanOrEqual(400);
});

it('visits the pages React draws without a new document, and loads every other page', function (string $page, bool $isVisit): void {
    $this->get($this->url)->assertInertia(fn (AssertableInertia $inertia): AssertableInertia => $inertia->where(
        'frame.reactPages',
        fn (Collection $patterns): bool => $patterns->contains(fn (string $pattern): bool => preg_match("~{$pattern}~", parse_url($this->url, PHP_URL_PATH).$page) === 1) === $isVisit,
    ));
})->with([
    'Home' => ['', true],
    'a list' => ['/companies', true],
    'a record' => ['/companies/01mb3vqxwndj5dg1d171bwxp3f', true],
    'a board' => ['/tasks/board', true],
    'the search page' => ['/search', true],
    'the records page' => ['/records', true],
    'a new chat' => ['/chats', true],
    'a chat' => ['/chats/01a2c717-68ff-70f9-9571-88da3c1ddec6', true],
    'an import' => ['/companies/import', true],
    'a page below a record' => ['/companies/01mb3vqxwndj5dg1d171bwxp3f/activity', false],
    'the settings' => ['/settings', false],
]);

it('reads Home with a fixed number of queries', function (): void {
    $account = ($this->mailbox)();
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($this->url)->assertOk();

        return count(DB::getQueryLog());
    };
    $add = fn (int $number): array => [($this->task)("Task {$number}", '2026-11-13 15:00:00'), ($this->meeting)($account, "Meeting {$number}", '2026-11-13 15:00:00', '2026-11-13 16:00:00')];

    $add(1);
    $count();
    $few = $count();
    array_map($add, range(2, 5));

    expect($count())->toBeLessThanOrEqual($few);
});
