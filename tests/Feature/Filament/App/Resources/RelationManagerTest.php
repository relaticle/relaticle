<?php

declare(strict_types=1);

use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Filament\Resources\CompanyResource\RelationManagers\MeetingsRelationManager as CompanyMeetingsRelationManager;
use App\Filament\Resources\CompanyResource\RelationManagers\NotesRelationManager as CompanyNotesRelationManager;
use App\Filament\Resources\CompanyResource\RelationManagers\PeopleRelationManager;
use App\Filament\Resources\CompanyResource\RelationManagers\TasksRelationManager as CompanyTasksRelationManager;
use App\Filament\Resources\OpportunityResource\Pages\ViewOpportunity;
use App\Filament\Resources\OpportunityResource\RelationManagers\NotesRelationManager as OpportunityNotesRelationManager;
use App\Filament\Resources\OpportunityResource\RelationManagers\TasksRelationManager as OpportunityTasksRelationManager;
use App\Filament\Resources\PeopleResource;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Filament\Resources\PeopleResource\RelationManagers\NotesRelationManager as PeopleNotesRelationManager;
use App\Filament\Resources\PeopleResource\RelationManagers\TasksRelationManager as PeopleTasksRelationManager;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\Locales;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
});

/**
 * Filament renders per-row Edit/Delete actions, which authorize each record
 * through its policy. Relation managers query the relationship directly, so
 * nothing eager-loads the record's `workspace`. Two or more rows arm Eloquent's
 * strict lazy-loading guard (Builder::hydrate only sets it for multi-row
 * results), so a policy that resolves `$record->workspace` throws there while a
 * single row silently passes.
 */
it('renders the :dataset relation manager with multiple records', function (string $relationManager, Closure $setUp): void {
    [$ownerRecord, $pageClass] = $setUp($this->user, $this->workspace);

    livewire($relationManager, [
        'ownerRecord' => $ownerRecord,
        'pageClass' => $pageClass,
    ])->assertOk();
})->with([
    'company people' => [
        PeopleRelationManager::class,
        function (User $user, $workspace): array {
            $company = Company::factory()->recycle([$user, $workspace])->create();
            People::factory(4)->recycle([$user, $workspace])->create(['company_id' => $company->getKey()]);

            return [$company, ViewCompany::class];
        },
    ],
    'company notes' => [
        CompanyNotesRelationManager::class,
        function (User $user, $workspace): array {
            $company = Company::factory()->recycle([$user, $workspace])->create();
            $company->notes()->saveMany(Note::factory(4)->recycle([$user, $workspace])->make());

            return [$company, ViewCompany::class];
        },
    ],
    'company tasks' => [
        CompanyTasksRelationManager::class,
        function (User $user, $workspace): array {
            $company = Company::factory()->recycle([$user, $workspace])->create();
            $company->tasks()->saveMany(Task::factory(4)->recycle([$user, $workspace])->make());

            return [$company, ViewCompany::class];
        },
    ],
    'opportunity notes' => [
        OpportunityNotesRelationManager::class,
        function (User $user, $workspace): array {
            $opportunity = Opportunity::factory()->recycle([$user, $workspace])->create();
            $opportunity->notes()->saveMany(Note::factory(4)->recycle([$user, $workspace])->make());

            return [$opportunity, ViewOpportunity::class];
        },
    ],
    'opportunity tasks' => [
        OpportunityTasksRelationManager::class,
        function (User $user, $workspace): array {
            $opportunity = Opportunity::factory()->recycle([$user, $workspace])->create();
            $opportunity->tasks()->saveMany(Task::factory(4)->recycle([$user, $workspace])->make());

            return [$opportunity, ViewOpportunity::class];
        },
    ],
    'people notes' => [
        PeopleNotesRelationManager::class,
        function (User $user, $workspace): array {
            $people = People::factory()->recycle([$user, $workspace])->create();
            $people->notes()->saveMany(Note::factory(4)->recycle([$user, $workspace])->make());

            return [$people, ViewPeople::class];
        },
    ],
    'people tasks' => [
        PeopleTasksRelationManager::class,
        function (User $user, $workspace): array {
            $people = People::factory()->recycle([$user, $workspace])->create();
            $people->tasks()->saveMany(Task::factory(4)->recycle([$user, $workspace])->make());

            return [$people, ViewPeople::class];
        },
    ],
]);

it('links the company people view action to the person view page', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['company_id' => $company->getKey()]);

    livewire(PeopleRelationManager::class, [
        'ownerRecord' => $company,
        'pageClass' => ViewCompany::class,
    ])->assertActionHasUrl(TestAction::make('view')->table($person), PeopleResource::getUrl('view', ['record' => $person]));
});

it('searches the company tabs by name, title and assignee', function (string $relationManager, Closure $setUp, string $search): void {
    [$company, $match, $other] = $setUp($this->user, $this->workspace);

    livewire($relationManager, [
        'ownerRecord' => $company,
        'pageClass' => ViewCompany::class,
    ])
        ->searchTable($search)
        ->assertCanSeeTableRecords([$match])
        ->assertCanNotSeeTableRecords([$other]);
})->with([
    'people by name' => [
        PeopleRelationManager::class,
        function (User $user, $workspace): array {
            $company = Company::factory()->recycle([$user, $workspace])->create();
            $match = People::factory()->recycle([$user, $workspace])->create(['company_id' => $company->getKey(), 'name' => 'Brian Chesky']);
            $other = People::factory()->recycle([$user, $workspace])->create(['company_id' => $company->getKey(), 'name' => 'Nathan Blecharczyk']);

            return [$company, $match, $other];
        },
        'chesky',
    ],
    'tasks by title' => [
        CompanyTasksRelationManager::class,
        function (User $user, $workspace): array {
            $company = Company::factory()->recycle([$user, $workspace])->create();
            [$match, $other] = $company->tasks()->saveMany([
                Task::factory()->recycle([$user, $workspace])->make(['title' => 'Renewal call']),
                Task::factory()->recycle([$user, $workspace])->make(['title' => 'Send contract']),
            ]);

            return [$company, $match, $other];
        },
        'renewal',
    ],
    'tasks by assignee' => [
        CompanyTasksRelationManager::class,
        function (User $user, $workspace): array {
            $company = Company::factory()->recycle([$user, $workspace])->create();
            [$match, $other] = $company->tasks()->saveMany(Task::factory(2)->recycle([$user, $workspace])->make());
            $match->assignees()->attach(User::factory()->create(['name' => 'Priya Raman']));

            return [$company, $match, $other];
        },
        'priya',
    ],
    'notes by title' => [
        CompanyNotesRelationManager::class,
        function (User $user, $workspace): array {
            $company = Company::factory()->recycle([$user, $workspace])->create();
            [$match, $other] = $company->notes()->saveMany([
                Note::factory()->recycle([$user, $workspace])->make(['title' => 'Pricing objections']),
                Note::factory()->recycle([$user, $workspace])->make(['title' => 'Kickoff agenda']),
            ]);

            return [$company, $match, $other];
        },
        'pricing',
    ],
]);

it('notifies a member newly assigned from a record tasks tab', function (string $relationManager, Closure $setUp): void {
    $kept = User::factory()->create();
    $added = User::factory()->create();
    $this->workspace->users()->attach([$kept->getKey(), $added->getKey()], ['role' => 'member']);

    [$ownerRecord, $pageClass, $task] = $setUp($this->user, $this->workspace);
    $task->assignees()->attach($kept);

    livewire($relationManager, [
        'ownerRecord' => $ownerRecord,
        'pageClass' => $pageClass,
    ])
        ->callAction(TestAction::make('edit')->table($task), data: ['assignees' => [$kept->getKey(), $added->getKey()]])
        ->assertHasNoActionErrors();

    expect($added->notifications()->where('subject_id', $task->getKey())->count())->toBe(1)
        ->and($kept->notifications()->count())->toBe(0);
})->with([
    'company tasks' => [
        CompanyTasksRelationManager::class,
        function (User $user, $workspace): array {
            $company = Company::factory()->recycle([$user, $workspace])->create();
            $task = $company->tasks()->save(Task::factory()->recycle([$user, $workspace])->make());

            return [$company, ViewCompany::class, $task];
        },
    ],
    'opportunity tasks' => [
        OpportunityTasksRelationManager::class,
        function (User $user, $workspace): array {
            $opportunity = Opportunity::factory()->recycle([$user, $workspace])->create();
            $task = $opportunity->tasks()->save(Task::factory()->recycle([$user, $workspace])->make());

            return [$opportunity, ViewOpportunity::class, $task];
        },
    ],
    'people tasks' => [
        PeopleTasksRelationManager::class,
        function (User $user, $workspace): array {
            $people = People::factory()->recycle([$user, $workspace])->create();
            $task = $people->tasks()->save(Task::factory()->recycle([$user, $workspace])->make());

            return [$people, ViewPeople::class, $task];
        },
    ],
]);

it('shows one assignee on a record tasks tab and lists the rest behind a count', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $task = $company->tasks()->save(Task::factory()->recycle([$this->user, $this->workspace])->make());
    $members = User::factory()->count(2)->sequence(['name' => 'Priya Raman'], ['name' => 'Tomas Berg'])->create();
    $this->workspace->users()->attach($members, ['role' => 'member']);
    $task->assignees()->attach([$this->user->getKey(), ...$members->modelKeys()]);

    livewire(CompanyTasksRelationManager::class, [
        'ownerRecord' => $company,
        'pageClass' => ViewCompany::class,
    ])
        ->assertSeeHtml('fi-linked-records-cell-more')
        ->assertSee('+2')
        ->assertSeeHtml('aria-label="Show all 3 assignees"')
        ->assertSee([$this->user->name, 'Priya Raman', 'Tomas Berg']);
});

it('shows a lone assignee without a count and an unassigned task as empty', function (int $assignees, bool $showsCount, bool $showsEmpty): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $task = $company->tasks()->save(Task::factory()->recycle([$this->user, $this->workspace])->make());
    $members = User::factory()->count($assignees)->create();
    $this->workspace->users()->attach($members, ['role' => 'member']);
    $task->assignees()->attach($members->modelKeys());

    $component = livewire(CompanyTasksRelationManager::class, [
        'ownerRecord' => $company,
        'pageClass' => ViewCompany::class,
    ]);

    $showsCount
        ? $component->assertSeeHtml('fi-linked-records-cell-more')->assertSee('+1')
        : $component->assertDontSeeHtml('fi-linked-records-cell-more');

    $showsEmpty
        ? $component->assertSeeHtml('fi-linked-records-cell-empty')
        : $component->assertDontSeeHtml('fi-linked-records-cell-empty');
})->with([
    'none' => [0, false, true],
    'one' => [1, false, false],
    'two' => [2, true, false],
]);

function setStoredSearchable(object $workspace, string $entityType, string $code, bool $searchable): void
{
    CustomAttribute::query()
        ->where('tenant_id', $workspace->getKey())
        ->where('entity_type', $entityType)
        ->where('code', $code)
        ->firstOrFail()
        ->update(['settings->searchable' => $searchable]);
}

it('finds a person by :dataset in the company people tab whatever the stored setting says', function (string $search): void {
    setStoredSearchable($this->workspace, 'people', 'emails', false);
    setStoredSearchable($this->workspace, 'people', 'job_title', false);

    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $match = People::factory()->recycle([$this->user, $this->workspace])->create([
        'company_id' => $company->getKey(),
        'name' => 'Brian Chesky',
        'custom_attributes' => ['emails' => ['brian@airbnb.example'], 'job_title' => 'Head of Partnerships'],
    ]);
    $other = People::factory()->recycle([$this->user, $this->workspace])->create([
        'company_id' => $company->getKey(),
        'name' => 'Nathan Blecharczyk',
        'custom_attributes' => ['emails' => ['nathan@globex.example'], 'job_title' => 'Engineer'],
    ]);

    livewire(PeopleRelationManager::class, ['ownerRecord' => $company, 'pageClass' => ViewCompany::class])
        ->searchTable($search)
        ->assertCanSeeTableRecords([$match])
        ->assertCanNotSeeTableRecords([$other]);
})->with([
    'email' => 'brian@airbnb',
    'email in another case' => 'BRIAN@Airbnb',
    'job title' => 'Partnerships',
    'job title in lower case' => 'partnerships',
]);

it('treats wildcards and json punctuation as text when searching the company people tab', function (string $search): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $person = People::factory()->recycle([$this->user, $this->workspace])->create([
        'company_id' => $company->getKey(),
        'name' => 'Brian Chesky',
        'custom_attributes' => ['emails' => ['brian@airbnb.example'], 'job_title' => 'Head of Partnerships'],
    ]);

    livewire(PeopleRelationManager::class, ['ownerRecord' => $company, 'pageClass' => ViewCompany::class])
        ->searchTable($search)
        ->assertCanNotSeeTableRecords([$person]);
})->with([
    'a bracket' => '[',
    'a percent sign' => '%',
    'an underscore' => '_',
]);

it('does not search a task due date in the company tasks tab even when the stored setting is on', function (): void {
    setStoredSearchable($this->workspace, 'task', 'due_date', true);

    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $task = $company->tasks()->save(Task::factory()->recycle([$this->user, $this->workspace])->make([
        'title' => 'Renewal call',
        'custom_attributes' => ['due_date' => '2031-05-17 09:00:00'],
    ]));

    expect($task->customAttributeValues()->whereRelation('customAttribute', 'code', 'due_date')->exists())->toBeTrue();

    livewire(CompanyTasksRelationManager::class, ['ownerRecord' => $company, 'pageClass' => ViewCompany::class])
        ->searchTable('Renewal')
        ->assertCanSeeTableRecords([$task])
        ->searchTable('2031-05-17')
        ->assertCanNotSeeTableRecords([$task]);
});

it('names the record page tabs and their empty states in the user language', function (string $locale, array $tabs, array $plurals): void {
    $this->user->forceFill(['locale' => $locale])->save();
    Locales::apply($locale);
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    $page = livewire(ViewCompany::class, ['record' => $company->getKey()]);
    $titles = collect($page->instance()->getRelationManagers())
        ->map(fn (string $manager): string => $manager::getTitle($company, ViewCompany::class))
        ->all();

    expect($titles)->toContain(...$tabs);

    foreach ([
        PeopleRelationManager::class => $plurals[0],
        CompanyTasksRelationManager::class => $plurals[1],
        CompanyNotesRelationManager::class => $plurals[2],
    ] as $manager => $plural) {
        livewire($manager, ['ownerRecord' => $company, 'pageClass' => ViewCompany::class])
            ->assertSee(__('filament-tables::table.empty.heading', ['model' => $plural]));
    }
})->with([
    'de' => ['de', ['Personen', 'Aufgaben', 'Notizen', 'E-Mails', 'Meetings'], ['Personen', 'Aufgaben', 'Notizen']],
    'es' => ['es', ['Personas', 'Tareas', 'Notas', 'Correos electrónicos', 'Reuniones'], ['personas', 'tareas', 'notas']],
    'fr' => ['fr', ['Personnes', 'Tâches', 'Notes', 'E-mails', 'Réunions'], ['personnes', 'tâches', 'notes']],
]);

it('labels the meetings title column and asks formally in an empty state in German', function (): void {
    $this->user->forceFill(['locale' => 'de'])->save();
    Locales::apply('de');
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(CompanyMeetingsRelationManager::class, ['ownerRecord' => $company, 'pageClass' => ViewCompany::class])
        ->assertTableColumnExists('title', fn (TextColumn $column): bool => $column->getLabel() === 'Titel');

    livewire(PeopleRelationManager::class, ['ownerRecord' => $company, 'pageClass' => ViewCompany::class])
        ->assertSee('Erstellen Sie ein(e) Person, um zu beginnen.');
});
