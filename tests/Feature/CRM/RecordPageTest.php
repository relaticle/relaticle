<?php

declare(strict_types=1);

use App\Enums\CreationSource;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\TaskField;
use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Web\Records\Controllers\RecordFormController;
use App\Web\Records\Controllers\RecordPageController;
use App\Web\Records\Presenters\RecordPageDetails;
use App\Web\Records\Presenters\RecordPageProps;
use App\Web\Records\Presenters\RecordSummary;
use App\Web\Records\Presenters\RecordTabs;
use App\Web\Records\Presenters\RelatedTables;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\EmailIntegration\Actions\LinkMeetingToRecordAction;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;

mutates(RecordPageController::class, RecordFormController::class, RecordPageProps::class, RecordPageDetails::class, RecordSummary::class, RecordTabs::class, RelatedTables::class);

beforeEach(function (): void {
    Feature::define(EmailIntegration::class, true);
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
});

function recordPageOf(Company|Opportunity|People $record): string
{
    return route('app.'.$record->getTable().'.view', ['workspace' => test()->workspace, 'record' => $record]);
}

function recordPageProps(Company|Opportunity|People $record): array
{
    $props = [];
    $read = function (AssertableInertia $page) use (&$props): AssertableInertia {
        $props = $page->toArray()['props'];

        return $page;
    };

    $readLate = function (AssertableInertia $late) use (&$props): AssertableInertia {
        $props = [...$props, ...$late->toArray()['props']];

        return $late;
    };

    test()->get(recordPageOf($record))->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $read($page)->loadDeferredProps($readLate));

    return $props;
}

function recordPageSection(array $props, string $label): array
{
    return collect($props['related'])->firstWhere('label', $label);
}

function recordPageTab(array $props, string $name): array
{
    return collect($props['tabs'])->firstWhere('name', $name);
}

function recordPageMember(): User
{
    $member = User::factory()->create();
    test()->workspace->users()->attach($member, ['role' => 'admin']);

    return $member;
}

function recordPageTask(Company|Opportunity $record, string $title, ?CarbonImmutable $due = null): Task
{
    $task = Task::factory()->for(test()->workspace)->create(['title' => $title]);

    if ($due instanceof CarbonImmutable) {
        $task->saveCustomAttributeValue(CustomAttribute::query()->forEntity(Task::class)->where('code', TaskField::DUE_DATE->value)->firstOrFail(), $due);
    }

    $record->tasks()->attach($task);

    return $task;
}

function completeRecordPageTask(Task $task): void
{
    $status = CustomAttribute::query()->forEntity(Task::class)->where('code', TaskField::STATUS->value)->with('options')->firstOrFail();
    $task->saveCustomAttributeValue($status, $status->optionsInCategory(OptionCategory::Completed)->firstOrFail()->getKey());
}

dataset('record pages', [
    'company' => [Company::class, 'company', 'Companies'],
    'person' => [People::class, 'people', 'People'],
    'opportunity' => [Opportunity::class, 'opportunity', 'Opportunities'],
]);

it('titles the :dataset page with the record name, its type icon and a link back to its list', function (string $model, string $entity, string $listLabel): void {
    $record = $model::factory()->for($this->workspace)->create(['name' => 'Northwind Traders']);

    $this->get(recordPageOf($record))->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('record.name', 'Northwind Traders')
        ->where('urls.list', route('app.'.$record->getTable().'.index', $this->workspace))
        ->where('icon', CrmEntity::from($entity)->iconPath()));
})->with('record pages');

it('offers edit and delete on the :dataset page', function (string $model): void {
    $record = $model::factory()->for($this->workspace)->create();

    $this->get(recordPageOf($record))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('can.update', true)
        ->where('can.delete', true)
        ->where('can.restore', false));
})->with('record pages');

it('marks custom attribute labels with the same outline icon set as the native details', function (): void {
    $opportunity = Opportunity::factory()->for($this->workspace)->create();
    $iconPath = fn (string $icon): string => Str::match('/ d="([^"]+)"/', svg($icon)->contents());

    $icons = implode(' ', array_column($this->get(recordPageOf($opportunity))->inertiaProps('details.fields'), 'icon'));

    expect($icons)->toContain($iconPath('lucide-circle-check-big'))
        ->not->toContain($iconPath('mdi-form-select'))
        ->not->toContain($iconPath('mdi-calendar'));
});

it('credits a record in the record info to :dataset', function (Closure $make, string $credit): void {
    $company = $make($this->user, $this->workspace);

    $creator = collect($this->get(recordPageOf($company))->inertiaProps('recordInfo'))->firstWhere('name', 'creator');

    expect($creator['cell']['text'])->toBe($credit);
})->with([
    'sample data for a sample record' => [fn (User $user, $workspace): Company => Company::factory()->recycle([$user, $workspace])->create(['creation_source' => CreationSource::SAMPLE]), '⊙ Sample Data'],
    'mailbox sync for a record a mailbox sync created' => [fn (User $user, $workspace): Company => Company::factory()->for($workspace)->create(['creator_id' => null, 'creation_source' => CreationSource::MAILBOX]), '⊙ Mailbox Sync'],
    'a former member when the creator deleted their account' => [fn (User $user, $workspace): Company => tap(Company::factory()->recycle([$user, $workspace])->create(), fn (Company $company) => $company->forceFill(['creator_id' => null])->saveQuietly()), 'Former Member'],
]);

it('orders the :dataset page tabs as activity, tasks, notes, emails, then meetings, with people right after activity on a company', function (string $model): void {
    $record = $model::factory()->for($this->workspace)->create();

    $tabs = $this->get(recordPageOf($record))->inertiaProps('tabs');

    expect(array_column($tabs, 'name'))->toBe($model === Company::class
        ? ['activities', 'people', 'tasks', 'notes', 'emails', 'meetings']
        : ['activities', 'tasks', 'notes', 'emails', 'meetings'])
        ->and($tabs[0]['label'])->toBe('Activity');
})->with('record pages');

it('counts related records on the tabs, omits empty counts and raises a count after a related record is created', function (): void {
    $company = Company::factory()->for($this->workspace)->create();
    People::factory()->count(2)->for($this->workspace)->create(['company_id' => $company->getKey()]);

    $tabs = $this->get(recordPageOf($company))->inertiaProps('tabs');

    expect(recordPageTab(['tabs' => $tabs], 'people')['badge'])->toBe('2')
        ->and(recordPageTab(['tabs' => $tabs], 'tasks')['badge'])->toBeNull()
        ->and(recordPageTab(['tabs' => $tabs], 'notes')['badge'])->toBeNull();

    $this->postJson(route('app.companies.index', $this->workspace).'/forms/note', ['title' => 'Kickoff notes', 'relations' => [], 'owner' => ['entity' => 'company', 'id' => $company->id]])->assertCreated();

    expect(recordPageTab(['tabs' => $this->get(recordPageOf($company))->inertiaProps('tabs')], 'notes')['badge'])->toBe('1');
});

it('lists people on the company page by name, job title and email only', function (): void {
    CustomAttribute::factory()->create(['tenant_id' => $this->workspace->getKey(), 'entity_type' => 'people', 'type' => 'text', 'code' => 'nickname', 'name' => 'Nickname']);
    $company = Company::factory()->for($this->workspace)->create();

    $columns = array_column(recordPageTab(['tabs' => $this->get(recordPageOf($company))->inertiaProps('tabs')], 'people')['table']['columns'], 'name');

    expect($columns)->toEqualCanonicalizing(['name', 'custom_attributes.job_title', 'custom_attributes.emails']);
});

it('lists tasks on the :dataset page by title, status, due date and assignee, and notes by title and creation date only', function (string $model): void {
    $record = $model::factory()->for($this->workspace)->create();
    $tabs = ['tabs' => $this->get(recordPageOf($record))->inertiaProps('tabs')];

    expect(array_column(recordPageTab($tabs, 'tasks')['table']['columns'], 'name'))->toBe(['title', 'custom_attributes.status', 'custom_attributes.due_date', 'assignees.name'])
        ->and(array_column(recordPageTab($tabs, 'notes')['table']['columns'], 'name'))->toBe(['title', 'created_at']);
})->with('record pages');

it('offers compose email, new note and new task on the :dataset page', function (string $model): void {
    $record = $model::factory()->for($this->workspace)->create();

    $this->get(recordPageOf($record))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('compose.settingsUrl', route('app.workspace.email'))
        ->where('can.createNote', true)
        ->where('can.createTask', true));
})->with('record pages');

it('links a note created on the :dataset page to it and shows it in the overview with its activity', function (string $model, string $entity): void {
    $record = activity()->withoutLogging(fn (): Company|Opportunity|People => $model::factory()->for($this->workspace)->create());
    $before = recordPageProps($record);

    expect($before['activity'])->toBe([])
        ->and(recordPageSection($before, 'Notes')['count'])->toBe('0');

    $this->postJson(route('app.notes.index', $this->workspace).'/forms/note', ['title' => 'Discovery call recap', 'relations' => [], 'owner' => ['entity' => $entity, 'id' => $record->id]])->assertCreated();

    $after = recordPageProps($record);

    expect($record->notes()->sole()->title)->toBe('Discovery call recap')
        ->and(recordPageSection($after, 'Notes')['count'])->toBe('1')
        ->and(array_column(recordPageSection($after, 'Notes')['items'], 'title'))->toBe(['Discovery call recap'])
        ->and($after['activity'])->not->toBe([]);
})->with('record pages');

it('links a task created on the :dataset page to it and notifies its assignee', function (string $model, string $entity): void {
    $this->withoutDefer();
    $assignee = recordPageMember();
    $record = $model::factory()->for($this->workspace)->create();

    $this->postJson(route('app.tasks.index', $this->workspace).'/forms/task', ['title' => 'Send the proposal', 'relations' => [], 'assignee_ids' => [$assignee->id], 'owner' => ['entity' => $entity, 'id' => $record->id]])->assertCreated();

    expect($record->tasks()->sole()->title)->toBe('Send the proposal')
        ->and($assignee->notifications()->count())->toBe(1);
})->with('record pages');

it('keeps the :dataset record linked when the note form links another record too', function (string $model, string $entity): void {
    $record = $model::factory()->for($this->workspace)->create();
    $otherCompany = Company::factory()->for($this->workspace)->create();

    $this->postJson(route('app.notes.index', $this->workspace).'/forms/note', ['title' => 'Shared note', 'relations' => ["company:{$otherCompany->id}"], 'owner' => ['entity' => $entity, 'id' => $record->id]])->assertCreated();

    expect($record->notes()->count())->toBe(1)
        ->and($otherCompany->notes()->count())->toBe(1);
})->with([
    'person' => [People::class, 'people'],
    'opportunity' => [Opportunity::class, 'opportunity'],
]);

it('defers the overview activity and related records past the first paint', function (): void {
    $company = Company::factory()->for($this->workspace)->create();
    $company->notes()->attach(Note::factory()->for($this->workspace)->create(['title' => 'Kickoff notes']));

    $this->get(recordPageOf($company))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->has('highlights')
        ->missing('activity')
        ->missing('related')
        ->loadDeferredProps(fn (AssertableInertia $late): AssertableInertia => $late->has('activity')->has('related')));
});

it('says so on each overview section that has nothing in it', function (): void {
    $company = activity()->withoutLogging(fn (): Company => Company::factory()->for($this->workspace)->create());

    $empty = recordPageProps($company);

    expect($empty['activity'])->toBe([])
        ->and(array_column(array_slice($empty['related'], 0, 3), 'empty'))->toBe([
            __('filament/record-page.overview.empty_notes'),
            __('filament/record-page.overview.empty_tasks'),
            __('filament/record-page.overview.empty_emails'),
        ]);

    $company->notes()->attach(Note::factory()->for($this->workspace)->create());

    $filled = recordPageProps($company);

    expect($filled['activity'])->not->toBe([])
        ->and(recordPageSection($filled, 'Notes')['empty'])->toBeNull()
        ->and(recordPageSection($filled, 'Tasks')['empty'])->toBe(__('filament/record-page.overview.empty_tasks'));
});

it('opens the compose window once a mailbox is connected', function (): void {
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['user_id' => $this->user->id, 'workspace_id' => $this->workspace->id]));
    $person = People::factory()->for($this->workspace)->create();

    $this->get(recordPageOf($person))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('compose', ['settingsUrl' => null]));
});

it('hides compose email when email integration is off and keeps new note', function (): void {
    Feature::define(EmailIntegration::class, false);
    $person = People::factory()->for($this->workspace)->create();

    $this->get(recordPageOf($person))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('compose', null)
        ->where('can.createNote', true));
});

it('hides compose email for a person whose mailbox is blocked', function (): void {
    WorkspaceEmailBlocklist::factory()->blocked()->email('blocked@contact.example')->create(['workspace_id' => $this->workspace->id, 'created_by' => $this->user->id]);
    $person = People::factory()->for($this->workspace)->create(['custom_attributes' => ['emails' => ['blocked@contact.example']]]);

    $this->get(recordPageOf($person))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('compose', null));
});

it('opens the :dataset page on an overview of highlights, activity, notes and tasks', function (string $model): void {
    $record = $model::factory()->for($this->workspace)->create();

    $props = recordPageProps($record);

    expect($props['highlights'])->not->toBe([])
        ->and($props)->toHaveKey('activity')
        ->and(array_column(array_slice($props['related'], 0, 2), 'label'))->toBe(['Notes', 'Tasks']);
})->with('record pages');

it('highlights an opportunity by stage, amount, close date, company, contact and next due task', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Northwind Traders']);
    $contact = People::factory()->for($this->workspace)->create(['name' => 'Dana Whitfield']);
    $opportunity = Opportunity::factory()->for($this->workspace)->create(['company_id' => $company->getKey(), 'contact_id' => $contact->getKey()]);

    $page = $this->get(recordPageOf($opportunity));
    $highlights = array_map(fn (array|string $highlight): string => is_array($highlight) ? $highlight['name'] : $highlight, $page->inertiaProps('highlights'));
    $details = collect($page->inertiaProps('details.fields'))->keyBy('name');

    expect($highlights)->toBe(['stage_progress', 'custom_attributes.amount', 'custom_attributes.close_date', 'company.name', 'contact.name', 'next_task'])
        ->and($details['company.name']['label'])->toBe('Company')
        ->and(json_encode($details['company.name']['cell']))->toContain('Northwind Traders')
        ->and($details['contact.name']['label'])->toBe('Point of Contact')
        ->and(json_encode($details['contact.name']['cell']))->toContain('Dana Whitfield')
        ->and($page->inertiaProps('nextTask'))->toBeNull();
});

it('shows the latest meeting that has started as the last interaction', function (array $meetings, ?string $shown): void {
    $this->travelTo('2026-11-13 10:00:00');

    $company = Company::factory()->for($this->workspace)->create(['last_interaction_at' => null]);
    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->getKey(),
        'user_id' => $this->user->getKey(),
        'email_address' => 'owner@getnorthwind.com',
    ]));

    foreach ($meetings as $startsAt) {
        $meeting = Meeting::factory()->create([
            'workspace_id' => $this->workspace->getKey(),
            'connected_account_id' => $account->getKey(),
            'organizer_email' => 'guest@clientcorp.com',
            'starts_at' => $startsAt,
        ]);
        resolve(LinkMeetingToRecordAction::class)->execute($this->user, $meeting, $company);
    }

    $interaction = collect($this->get(recordPageOf($company))->inertiaProps('highlights'))->firstWhere('name', 'last_interaction_at');

    expect($interaction['cell']['text'] ?? null)->toBe($shown);
})->with([
    'only a coming meeting' => [['2026-11-20 10:00:00'], null],
    'a past and a coming meeting' => [['2026-11-10 10:00:00', '2026-11-20 10:00:00'], '3 days ago'],
    'only a past meeting' => [['2026-11-10 10:00:00'], '3 days ago'],
]);

it('names the open task due soonest as the next due task and skips a done one', function (): void {
    $opportunity = Opportunity::factory()->for($this->workspace)->create();
    recordPageTask($opportunity, 'Send the contract', now()->addDays(5));
    recordPageTask($opportunity, 'Book the demo', now()->addDay());
    completeRecordPageTask(recordPageTask($opportunity, 'Kickoff call', now()->subDay()));

    $props = recordPageProps($opportunity);

    expect($props['nextTask']['title'])->toBe('Book the demo')
        ->and(array_column(recordPageSection($props, 'Tasks')['items'], 'title'))->toBe(['Book the demo', 'Send the contract']);
});

it('counts only the open tasks the overview lists and still offers the done ones through view all', function (): void {
    $company = Company::factory()->for($this->workspace)->create();
    recordPageTask($company, 'Book the demo');
    completeRecordPageTask(recordPageTask($company, 'Kickoff call'));

    $tasks = recordPageSection(recordPageProps($company), 'Tasks');

    expect($tasks['count'])->toBe('1')
        ->and($tasks['viewAll'])->not->toBeNull()
        ->and(array_column($tasks['items'], 'title'))->toBe(['Book the demo']);
});

it('lists open tasks on the overview by due date with an undated one last', function (): void {
    $company = Company::factory()->for($this->workspace)->create();
    recordPageTask($company, 'Write the proposal');
    recordPageTask($company, 'Send the contract', now()->addDays(5));
    recordPageTask($company, 'Book the demo', now()->addDay());

    expect(array_column(recordPageSection(recordPageProps($company), 'Tasks')['items'], 'title'))->toBe(['Book the demo', 'Send the contract', 'Write the proposal']);
});

it('offers no overview create button to a member who can only view records', function (): void {
    $company = Company::factory()->for($this->workspace)->create();
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer);

    $related = recordPageProps($company)['related'];

    expect($related)->not->toBe([])
        ->and(array_filter(array_column($related, 'create')))->toBe([]);
});

it('marks a task due earlier today as overdue on the overview, as the tasks board does', function (): void {
    $this->travelTo(now()->setTime(15, 0));
    $company = Company::factory()->for($this->workspace)->create();
    recordPageTask($company, 'Morning call', now()->setTime(9, 0));

    expect(recordPageSection(recordPageProps($company), 'Tasks')['items'][0]['due']['tone'])->toBe('overdue');
});

it('lists the three latest activity entries on the overview', function (): void {
    $company = Company::factory()->for($this->workspace)->create();

    foreach (['Call one', 'Call two', 'Call three', 'Call four'] as $index => $title) {
        $this->travelTo(now()->addMinutes($index + 1));
        $company->tasks()->attach(Task::factory()->for($this->workspace)->create(['title' => $title]));
    }

    $activity = json_encode(recordPageProps($company)['activity']);

    expect(recordPageProps($company)['activity'])->toHaveCount(3)
        ->and($activity)->toContain('Call four')
        ->and($activity)->not->toContain('Call one');
});

it('opens a :dataset linked to the record from its overview', function (string $entity, string $label, Closure $make): void {
    $company = Company::factory()->for($this->workspace)->create();
    $linked = $make($this->workspace);
    $company->{$label === 'Tasks' ? 'tasks' : 'notes'}()->attach($linked);

    $open = recordPageSection(recordPageProps($company), $label)['items'][0]['open'];

    expect($open)->toBe(['entity' => $entity, 'record' => $linked->id]);

    $this->getJson(route('app.'.strtolower($label).'.index', $this->workspace)."/forms/{$entity}/{$linked->id}")->assertOk()->assertJsonPath('values.title', $linked->title);
})->with([
    'task' => ['task', 'Tasks', fn ($workspace): Task => Task::factory()->for($workspace)->create(['title' => 'Book the demo'])],
    'note' => ['note', 'Notes', fn ($workspace): Note => Note::factory()->for($workspace)->create(['title' => 'Kickoff notes'])],
]);
