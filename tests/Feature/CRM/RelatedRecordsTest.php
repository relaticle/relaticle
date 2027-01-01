<?php

declare(strict_types=1);

use App\Domain\Records\Actions\ChangeRelatedRecords;
use App\Domain\Records\Queries\RelatedRecordsQuery;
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
use App\Web\Records\Controllers\RelatedRecordController;
use App\Web\Records\Presenters\RecordTabs;
use App\Web\Records\Presenters\RelatedTables;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;

mutates(RelatedRecordController::class, RelatedTables::class, RelatedRecordsQuery::class, ChangeRelatedRecords::class, RecordTabs::class, RecordFormController::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    $this->related = fn (Company|People|Opportunity $owner, string $entity, string $query = ''): TestResponse => $this->getJson(route('app.'.$owner->getTable().'.index', $this->workspace)."/{$owner->id}/related/{$entity}{$query}");
    $this->found = fn (Company|People|Opportunity $owner, string $entity, string $search): array => ($this->related)($owner, $entity, '?search='.urlencode($search))->assertOk()->json('data.*.id');
    $this->searchable = fn (string $entity, string $code, bool $isSearchable): bool => CustomAttribute::query()
        ->where('tenant_id', $this->workspace->getKey())->where('entity_type', $entity)->where('code', $code)->firstOrFail()
        ->update(['settings->searchable' => $isSearchable]);
});

it('lists several related records on the :dataset tab of a record', function (string $owner, string $related, string $entity, string $relation): void {
    $record = $owner::factory()->for($this->workspace)->create();
    $linked = $related::factory()->for($this->workspace)->count(4)->create($relation === 'people' ? ['company_id' => $record->id] : []);

    if ($relation !== 'people') {
        $record->{$relation}()->attach($linked);
    }

    expect(($this->related)($record, $entity)->assertOk()->json('data.*.id'))->toEqualCanonicalizing($linked->modelKeys());
})->with([
    'company people' => [Company::class, People::class, 'people', 'people'],
    'company notes' => [Company::class, Note::class, 'note', 'notes'],
    'company tasks' => [Company::class, Task::class, 'task', 'tasks'],
    'opportunity notes' => [Opportunity::class, Note::class, 'note', 'notes'],
    'opportunity tasks' => [Opportunity::class, Task::class, 'task', 'tasks'],
    'people notes' => [People::class, Note::class, 'note', 'notes'],
    'people tasks' => [People::class, Task::class, 'task', 'tasks'],
]);

it('links a person of a company to the page of that person', function (): void {
    $company = Company::factory()->for($this->workspace)->create();
    $person = People::factory()->for($this->workspace)->for($company)->create();

    expect(json_encode(($this->related)($company, 'people')->assertOk()->json('data.0')))
        ->toContain(json_encode(route('app.people.view', ['workspace' => $this->workspace, 'record' => $person])));
});

it('shows a viewer the :dataset of a record and refuses to attach, detach or delete them', function (string $owner, string $related, string $entity, string $relation): void {
    $record = $owner::factory()->for($this->workspace)->create();
    [$linked, $loose] = $related::factory()->for($this->workspace)->count(2)->create()->all();
    $record->{$relation}()->attach($linked);
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer);
    $url = route('app.'.$record->getTable().'.index', $this->workspace)."/{$record->id}";

    $table = collect($this->get("{$url}")->assertOk()->inertiaProps('tabs'))->firstWhere('table.entity', $entity)['table'];
    expect($table['can'])->toMatchArray(['create' => false, 'attach' => false, 'detachSelected' => false, 'deleteSelected' => false]);
    ($this->related)($record, $entity)->assertOk()->assertJsonPath('data.*.can', [['update' => false, 'delete' => false]]);

    $this->postJson("{$url}/related/{$entity}/attach", ['ids' => [$loose->id]])->assertForbidden();
    $this->postJson("{$url}/related/{$entity}/detach", ['ids' => [$linked->id]])->assertForbidden();
    $this->postJson("{$url}/related/{$entity}/delete", ['ids' => [$linked->id]])->assertForbidden();

    expect($record->{$relation}()->pluck("{$relation}.id")->all())->toBe([$linked->id])
        ->and($related::query()->whereKey([$linked->id, $loose->id])->count())->toBe(2);
})->with([
    'company notes' => [Company::class, Note::class, 'note', 'notes'],
    'opportunity tasks' => [Opportunity::class, Task::class, 'task', 'tasks'],
    'opportunity notes' => [Opportunity::class, Note::class, 'note', 'notes'],
]);

it('searches the people of a company by name, and the notes by title', function (): void {
    $company = Company::factory()->for($this->workspace)->create();
    [$brian] = [People::factory()->for($this->workspace)->for($company)->create(['name' => 'Brian Chesky']), People::factory()->for($this->workspace)->for($company)->create(['name' => 'Nathan Blecharczyk'])];
    [$pricing] = $company->notes()->saveMany([Note::factory()->for($this->workspace)->make(['title' => 'Pricing objections']), Note::factory()->for($this->workspace)->make(['title' => 'Kickoff agenda'])]);

    expect(($this->found)($company, 'people', 'chesky'))->toBe([$brian->id])
        ->and(($this->found)($company, 'note', 'pricing'))->toBe([$pricing->id]);
});

it('finds a person of a company by email and job title whatever the stored searchable setting says', function (): void {
    ($this->searchable)('people', 'emails', false);
    ($this->searchable)('people', 'job_title', false);
    $company = Company::factory()->for($this->workspace)->create();
    $brian = People::factory()->for($this->workspace)->for($company)->create(['name' => 'Brian Chesky', 'custom_attributes' => ['emails' => ['brian@airbnb.example'], 'job_title' => 'Head of Partnerships']]);
    People::factory()->for($this->workspace)->for($company)->create(['name' => 'Nathan Blecharczyk', 'custom_attributes' => ['emails' => ['nathan@globex.example'], 'job_title' => 'Engineer']]);

    foreach (['brian@airbnb', 'BRIAN@Airbnb', 'Partnerships', 'partnerships'] as $search) {
        expect(($this->found)($company, 'people', $search))->toBe([$brian->id]);
    }
});

it('treats wildcards and json punctuation as text when it searches the people of a company', function (): void {
    $company = Company::factory()->for($this->workspace)->create();
    People::factory()->for($this->workspace)->for($company)->create(['name' => 'Brian Chesky', 'custom_attributes' => ['emails' => ['brian@airbnb.example'], 'job_title' => 'Head of Partnerships']]);

    foreach (['[', '%', '_'] as $search) {
        expect(($this->found)($company, 'people', $search))->toBe([]);
    }
});

it('does not search the due date of a task of a company even when the stored setting is on', function (): void {
    ($this->searchable)('task', 'due_date', true);
    $company = Company::factory()->for($this->workspace)->create();
    $task = $company->tasks()->save(Task::factory()->for($this->workspace)->make(['title' => 'Renewal call', 'custom_attributes' => ['due_date' => '2031-05-17 09:00:00']]));

    expect($task->customAttributeValues()->whereRelation('customAttribute', 'code', 'due_date')->exists())->toBeTrue()
        ->and(($this->found)($company, 'task', 'Renewal'))->toBe([$task->id])
        ->and(($this->found)($company, 'task', '2031-05-17'))->toBe([]);
});

it('lists every assignee of a task on the tasks tab of a company', function (): void {
    $company = Company::factory()->for($this->workspace)->create();
    [$shared, $alone, $unassigned] = $company->tasks()->saveMany(Task::factory()->for($this->workspace)->count(3)->make()->all());
    $members = User::factory()->count(2)->sequence(['name' => 'Priya Raman'], ['name' => 'Tomas Berg'])->create();
    $this->workspace->users()->attach($members, ['role' => WorkspaceRole::Member->value]);
    $shared->assignees()->attach([$this->user->getKey(), ...$members->modelKeys()]);
    $alone->assignees()->attach($members->first());

    $rows = collect(($this->related)($company, 'task')->assertOk()->json('data'))->keyBy('id');
    $names = fn (Task $task): array => collect($rows[$task->id]['cells']['assignees.name']['records'] ?? [])->pluck('name')->sort()->values()->all();

    expect($names($shared))->toBe(collect([$this->user->name, 'Priya Raman', 'Tomas Berg'])->sort()->values()->all())
        ->and($names($alone))->toBe(['Priya Raman'])
        ->and($names($unassigned))->toBe([]);
});

it('notifies a member newly assigned to a task from the :dataset page', function (string $owner): void {
    $kept = User::factory()->create();
    $added = User::factory()->create();
    $this->workspace->users()->attach([$kept->getKey(), $added->getKey()], ['role' => WorkspaceRole::Member->value]);
    $record = $owner::factory()->for($this->workspace)->create();
    $task = $record->tasks()->save(Task::factory()->for($this->workspace)->make());
    $task->assignees()->attach($kept);

    $this->putJson(route('app.'.$record->getTable().'.index', $this->workspace)."/forms/task/{$task->id}", ['title' => $task->title, 'relations' => [], 'assignee_ids' => [$kept->id, $added->id]])->assertOk();

    expect($added->notifications()->where('subject_id', $task->getKey())->count())->toBe(1)
        ->and($kept->notifications()->count())->toBe(0);
})->with([
    'company' => Company::class,
    'opportunity' => Opportunity::class,
    'people' => People::class,
]);

it('names the tabs of a record page and their empty states in the language of the member', function (string $locale, array $tabs, array $empty): void {
    Feature::for(null)->activate(EmailIntegration::class);
    $this->user->forceFill(['locale' => $locale])->save();
    $company = Company::factory()->for($this->workspace)->create();

    $opened = collect($this->get(route('app.companies.view', ['workspace' => $this->workspace, 'record' => $company]))->assertOk()->inertiaProps('tabs'));

    expect($opened->pluck('label')->all())->toContain(...$tabs)
        ->and($opened->whereNotNull('table')->pluck('table.words.empty')->values()->all())->toBe($empty);
})->with([
    'de' => ['de', ['Personen', 'Aufgaben', 'Notizen', 'E-Mails', 'Meetings'], ['Keine Personen', 'Keine Aufgaben', 'Keine Notizen']],
    'es' => ['es', ['Personas', 'Tareas', 'Notas', 'Correos electrónicos', 'Reuniones'], ['No se encontraron registros', 'No se encontraron registros', 'No se encontraron registros']],
    'fr' => ['fr', ['Personnes', 'Tâches', 'Notes', 'E-mails', 'Réunions'], ['Aucun(e) personnes', 'Aucun(e) tâches', 'Aucun(e) notes']],
]);

it('opens the emails and meetings of a :dataset on its page', function (string $model): void {
    Feature::for(null)->activate(EmailIntegration::class);
    $record = $model::factory()->for($this->workspace)->create();

    $tabs = collect($this->get(route('app.'.$record->getTable().'.view', ['workspace' => $this->workspace, 'record' => $record]))->assertOk()->inertiaProps('tabs'))->pluck('label')->all();

    expect($tabs)->toContain('Emails', 'Meetings');
})->with([
    'company' => Company::class,
    'person' => People::class,
    'opportunity' => Opportunity::class,
]);
