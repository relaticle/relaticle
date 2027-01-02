<?php

declare(strict_types=1);

use App\Enums\CreationSource;
use App\Enums\CustomAttributes\TaskField;
use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskAssignedNotification;
use App\Web\Records\Controllers\RecordFormController;
use App\Web\Records\Controllers\RecordLinkConflictController;
use App\Web\Records\Controllers\RecordOptionController;
use App\Web\Records\Presenters\RecordForm;
use App\Web\Records\Presenters\RecordOptions;
use App\Web\Records\Requests\RecordFormRequest;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Models\Enrichment;
use Tests\Helpers\RecordFieldFixture;

mutates(RecordFormController::class, RecordFormRequest::class, RecordForm::class, RecordOptions::class, RecordOptionController::class, RecordLinkConflictController::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create(['timezone' => 'America/New_York']);
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    $this->url = route('app.companies.index', $this->workspace);
    $this->peopleUrl = route('app.people.index', $this->workspace);
    $this->attribute = fn (string $code): CustomAttribute => CustomAttribute::query()->where('entity_type', 'company')->where('code', $code)->with('options')->firstOrFail();
    $this->stored = fn (Company $company, string $code): mixed => Company::query()->with('customAttributeValues.customAttribute')->findOrFail($company->id)->getCustomAttributeValue(($this->attribute)($code));
});

it('creates a company with a value of every kind and opens the same values again', function (): void {
    foreach (['text', 'textarea', 'number', 'currency', 'email', 'phone', 'link', 'date', 'date-time', 'checkbox', 'toggle', 'color-picker', 'tags-input'] as $type) {
        filterBarField($this->user, 'company', str_replace('-', '_', "a_{$type}"), $type);
    }
    filterBarField($this->user, 'company', 'a_select', 'select', ['Gold', 'Silver']);
    filterBarField($this->user, 'company', 'a_many', 'multi-select', ['Red', 'Blue']);
    $gold = (string) ($this->attribute)('a_select')->options->firstWhere('name', 'Gold')->getKey();
    $blue = (string) ($this->attribute)('a_many')->options->firstWhere('name', 'Blue')->getKey();
    $values = [
        'a_text' => 'One line',
        'a_textarea' => "Two\nlines",
        'a_number' => 12,
        'a_currency' => 1234.5,
        'a_email' => ['sam@acme.test'],
        'a_phone' => [['country' => 'US', 'number' => '2025550143']],
        'a_link' => ['https://acme.test'],
        'a_date' => '2026-03-04',
        'a_date_time' => '2026-03-04T09:30',
        'a_checkbox' => true,
        'a_toggle' => true,
        'a_color_picker' => '#ff0000',
        'a_tags_input' => ['vip'],
        'a_select' => $gold,
        'a_many' => [$blue],
    ];

    $id = $this->postJson("{$this->url}/forms/company", ['name' => 'Acme', 'account_owner_id' => $this->user->id, 'custom_attributes' => $values])
        ->assertCreated()
        ->json('id');

    $company = Company::query()->findOrFail($id);
    expect($company)->name->toBe('Acme')->account_owner_id->toBe($this->user->id)
        ->and(($this->stored)($company, 'a_date_time')->toDateTimeString())->toBe('2026-03-04 14:30:00')
        ->and(collect(($this->stored)($company, 'a_phone'))->all())->toBe(['+12025550143']);

    $opened = $this->getJson("{$this->url}/forms/company/{$id}")->assertOk()->json('values.custom_attributes');
    expect(array_intersect_key($opened, $values))->toEqualCanonicalizing($values);
});

it('clears the values a member empties and keeps the ones the form does not send', function (): void {
    filterBarField($this->user, 'company', 'motto', 'text');
    filterBarField($this->user, 'company', 'mails', 'email', settings: ['allow_multiple' => true, 'max_values' => 3]);
    $company = Company::factory()->for($this->workspace)->create(['custom_attributes' => ['motto' => 'Ship it', 'mails' => ['a@acme.test', 'b@acme.test'], 'linkedin' => ['https://linkedin.com/company/acme']]]);

    $this->putJson("{$this->url}/forms/company/{$company->id}", ['name' => 'Acme', 'account_owner_id' => null, 'custom_attributes' => ['motto' => '', 'mails' => []]])->assertOk();

    expect(($this->stored)($company, 'motto'))->toBeNull()
        ->and(collect(($this->stored)($company, 'mails'))->all())->toBe([])
        ->and(collect(($this->stored)($company, 'linkedin'))->all())->toBe(['https://linkedin.com/company/acme'])
        ->and($company->refresh()->account_owner_id)->toBeNull();
});

it('names the field and the entry that is wrong', function (): void {
    filterBarField($this->user, 'company', 'mails', 'email', settings: ['allow_multiple' => true, 'max_values' => 2]);

    $this->postJson("{$this->url}/forms/company", ['name' => '', 'custom_attributes' => ['mails' => ['a@acme.test', 'nope']]])
        ->assertJsonValidationErrors(['name', 'custom_attributes.mails.1']);
    $this->postJson("{$this->url}/forms/company", ['name' => 'Acme', 'account_owner_id' => User::factory()->create()->id])
        ->assertJsonValidationErrors(['account_owner_id']);

    expect(Company::query()->count())->toBe(0);
});

it('keeps status, priority and due date of a task in that order whatever order the workspace gave its attributes', function (): void {
    foreach ([TaskField::DUE_DATE, TaskField::PRIORITY, TaskField::STATUS] as $position => $field) {
        CustomAttribute::query()->forEntity(Task::class)->where('code', $field)->firstOrFail()->update(['sort_order' => $position]);
    }

    $row = ['custom_attributes.status', 'custom_attributes.priority', 'custom_attributes.due_date'];
    $names = $this->getJson("{$this->url}/forms/task")->assertOk()->json('fields.*.name');

    expect(array_values(array_intersect($names, $row)))->toBe($row);
});

it('links a new note, task and person to the company it was made from', function (): void {
    $company = Company::factory()->for($this->workspace)->create();
    $person = People::factory()->for($this->workspace)->create();
    $deal = Opportunity::factory()->for($this->workspace)->create();
    $relations = ["people:{$person->id}", "opportunity:{$deal->id}"];

    $this->postJson("{$this->url}/forms/note", ['title' => 'Call', 'relations' => $relations, 'owner' => ['entity' => 'company', 'id' => $company->id]])->assertCreated();
    $this->postJson("{$this->url}/forms/task", ['title' => 'Send quote', 'relations' => $relations, 'assignee_ids' => [$this->user->id], 'owner' => ['entity' => 'company', 'id' => $company->id]])->assertCreated();
    $this->postJson("{$this->url}/forms/people", ['name' => 'Sam', 'owner' => ['entity' => 'company', 'id' => $company->id]])->assertCreated();

    $note = $company->notes()->sole();
    $task = $company->tasks()->sole();
    expect($note->people->modelKeys())->toBe([$person->id])
        ->and($note->opportunities->modelKeys())->toBe([$deal->id])
        ->and($task->assignees->modelKeys())->toBe([$this->user->id])
        ->and($task->people->modelKeys())->toBe([$person->id])
        ->and($company->people()->sole()->name)->toBe('Sam');
});

it('keeps the companies of a task when its other links change', function (): void {
    $company = Company::factory()->for($this->workspace)->create();
    $person = People::factory()->for($this->workspace)->create();
    $task = Task::factory()->for($this->workspace)->create();
    $task->companies()->attach($company);
    $task->people()->attach($person);

    $this->getJson("{$this->url}/forms/task/{$task->id}")->assertOk()->assertJsonPath('values.relations', ["people:{$person->id}"]);
    $this->putJson("{$this->url}/forms/task/{$task->id}", ['title' => 'Renamed', 'relations' => [], 'assignee_ids' => []])->assertOk();

    expect($task->refresh())->title->toBe('Renamed')
        ->and($task->companies->modelKeys())->toBe([$company->id])
        ->and($task->people)->toBeEmpty();
});

it('gives a person a company, changes it and takes it away', function (): void {
    $foreign = Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create();
    [$acme, $globex] = array_map(fn (string $name): Company => Company::factory()->for($this->workspace)->create(['name' => $name]), ['Acme', 'Globex']);

    $id = $this->postJson("{$this->peopleUrl}/forms/people", ['name' => 'Ada', 'company_id' => $acme->id])->assertCreated()->json('id');
    $save = fn (?string $company): TestResponse => $this->putJson("{$this->peopleUrl}/forms/people/{$id}", ['name' => 'Ada', 'company_id' => $company]);
    $held = fn (): ?string => People::query()->findOrFail($id)->company_id;

    $form = $this->getJson("{$this->peopleUrl}/forms/people/{$id}")->assertOk()->assertJsonPath('values.company_id', $acme->id);
    expect(collect($form->json('fields'))->firstWhere('name', 'company_id'))
        ->options->toHaveCount(1)
        ->options->{0}->label->toBe('Acme')
        ->creates->entity->toBe('company');

    $save($globex->id)->assertOk();
    expect($held())->toBe($globex->id);

    $save($foreign->id)->assertJsonValidationErrors('company_id');
    expect($held())->toBe($globex->id);

    $save(null)->assertOk();
    expect($held())->toBeNull();
});

it('saves a person whose company was deleted and keeps the link, but takes no other deleted company', function (): void {
    [$gone, $other] = Company::factory()->for($this->workspace)->count(2)->create()->all();
    $person = People::factory()->for($this->workspace)->for($gone)->create(['name' => 'Ada']);
    $gone->delete();
    $other->delete();
    $save = fn (string $company): TestResponse => $this->putJson("{$this->peopleUrl}/forms/people/{$person->id}", ['name' => 'Ada Lovelace', 'company_id' => $company]);

    $save($other->id)->assertJsonValidationErrors('company_id');
    $save($gone->id)->assertOk();

    expect($person->refresh())->name->toBe('Ada Lovelace')->company_id->toBe($gone->id);
});

it('saves a company linked to a deleted person and keeps that link and the order, but takes no other deleted person', function (): void {
    $partners = RecordFieldFixture::record($this->workspace, 'company', 'people', 'partners', RelationshipCardinality::ManyToMany);
    [$nora, $ray, $gone, $other] = People::factory()->for($this->workspace)->count(4)->create()->all();
    $company = Company::factory()->for($this->workspace)->create();
    $company->saveCustomAttributeValue($partners, [$nora->id, $gone->id, $ray->id]);
    $gone->delete();
    $other->delete();
    $url = "{$this->url}/forms/company/{$company->id}";
    $save = fn (array $ids): TestResponse => $this->putJson($url, ['name' => 'Acme', 'account_owner_id' => null, 'custom_attributes' => ['partners' => $ids]]);
    $opened = function () use ($url): array {
        $form = $this->getJson($url)->assertOk();

        return [$form->json('values.custom_attributes.partners'), array_column(collect($form->json('fields'))->firstWhere('name', 'custom_attributes.partners')['options'], 'id')];
    };

    expect($opened())->toBe([[$nora->id, $gone->id, $ray->id], [$nora->id, $ray->id]]);

    $save([$nora->id, $gone->id, $other->id])->assertJsonValidationErrors('custom_attributes.partners');
    $save([$ray->id, $nora->id, $gone->id])->assertOk();

    expect($opened())->toBe([[$ray->id, $nora->id, $gone->id], [$ray->id, $nora->id]]);
});

it('gives an opportunity a company and a contact, and takes neither from another workspace', function (): void {
    $elsewhere = User::factory()->withWorkspace()->create()->currentWorkspace;
    [$foreignCompany, $foreignContact] = [Company::factory()->for($elsewhere)->create(), People::factory()->for($elsewhere)->create()];
    $company = Company::factory()->for($this->workspace)->create();
    $contact = People::factory()->for($this->workspace)->create();
    $url = route('app.opportunities.index', $this->workspace);
    $body = fn (?string $company, ?string $contact): array => ['name' => 'Enterprise Plan', 'company_id' => $company, 'contact_id' => $contact];

    $id = $this->postJson("{$url}/forms/opportunity", $body($company->id, $contact->id))->assertCreated()->json('id');
    $held = fn (): array => Opportunity::query()->findOrFail($id)->only(['company_id', 'contact_id']);
    $this->getJson("{$url}/forms/opportunity/{$id}")->assertOk()->assertJsonPath('values.company_id', $company->id)->assertJsonPath('values.contact_id', $contact->id);

    $this->putJson("{$url}/forms/opportunity/{$id}", $body($foreignCompany->id, $foreignContact->id))->assertJsonValidationErrors(['company_id', 'contact_id']);
    expect($held())->toBe(['company_id' => $company->id, 'contact_id' => $contact->id]);

    $this->putJson("{$url}/forms/opportunity/{$id}", $body(null, null))->assertOk();
    expect($held())->toBe(['company_id' => null, 'contact_id' => null]);
});

it('keeps the deleted company and contact of an opportunity when the form is saved', function (): void {
    $company = Company::factory()->for($this->workspace)->create();
    $contact = People::factory()->for($this->workspace)->create();
    $opportunity = Opportunity::factory()->for($this->workspace)->create(['company_id' => $company->id, 'contact_id' => $contact->id]);
    $company->delete();
    $contact->delete();

    $this->putJson(route('app.opportunities.index', $this->workspace)."/forms/opportunity/{$opportunity->id}", ['name' => 'Renamed', 'company_id' => $company->id, 'contact_id' => $contact->id])->assertOk();

    expect($opportunity->refresh())->name->toBe('Renamed')->company_id->toBe($company->id)->contact_id->toBe($contact->id);
});

it('opens the form of a deleted task to read, and refuses to save it', function (): void {
    $task = Task::factory()->for($this->workspace)->create(['title' => 'Send the quote', 'deleted_at' => now()]);
    $url = route('app.tasks.index', $this->workspace)."/forms/task/{$task->id}";

    $form = $this->getJson($url)->assertOk()->assertJsonPath('text.heading', 'View Send the quote')->assertJsonMissingPath('text.submit');
    expect(array_unique(array_column($form->json('fields'), 'readOnly')))->toBe([true]);

    $this->putJson($url, ['title' => 'Changed', 'assignee_ids' => [], 'relations' => []])->assertJsonValidationErrors(['record' => __('filament/record-page.inline_edit.deleted')]);
});

it('opens the form of a task to a viewer to read only', function (): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $task = Task::factory()->for($this->workspace)->create();

    $form = $this->actingAs($viewer)->getJson(route('app.tasks.index', $this->workspace)."/forms/task/{$task->id}")->assertOk()->assertJsonMissingPath('text.submit');
    expect(array_unique(array_column($form->json('fields'), 'readOnly')))->toBe([true]);
    $this->postJson("{$this->url}/images")->assertForbidden();
});

it('answers a new company with the option a picker shows', function (): void {
    $this->postJson("{$this->peopleUrl}/forms/company", ['name' => 'Acme'])->assertCreated()
        ->assertExactJson([...$this->getJson("{$this->peopleUrl}/options?types[]=company&search=Acme")->json(0), 'id' => Company::query()->sole()->id]);
});

it('leaves the company out of the form of a person on the page of that company', function (): void {
    $company = Company::factory()->for($this->workspace)->create();
    $person = People::factory()->for($this->workspace)->for($company)->create();

    foreach (['', "/{$person->id}"] as $record) {
        expect($this->getJson("{$this->url}/forms/people{$record}")->assertOk()->json('fields.*.name'))->not->toContain('company_id');
    }

    $this->putJson("{$this->url}/forms/people/{$person->id}", ['name' => 'Renamed'])->assertOk();
    expect($person->refresh())->name->toBe('Renamed')->company_id->toBe($company->id);
});

it('links a task made on the page of a person to companies and opportunities and keeps its people', function (): void {
    [$ada, $bea] = People::factory()->for($this->workspace)->count(2)->create()->all();
    $company = Company::factory()->for($this->workspace)->create();
    $deal = Opportunity::factory()->for($this->workspace)->create();
    $relations = ["company:{$company->id}", "opportunity:{$deal->id}"];

    $id = $this->postJson("{$this->peopleUrl}/forms/task", ['title' => 'Call', 'relations' => $relations, 'assignee_ids' => [], 'owner' => ['entity' => 'people', 'id' => $ada->id]])->assertCreated()->json('id');
    $task = Task::query()->findOrFail($id);
    $task->people()->attach($bea);

    $form = $this->getJson("{$this->peopleUrl}/forms/task/{$id}")->assertOk()->assertJsonPath('values.relations', $relations);
    expect(collect($form->json('fields'))->firstWhere('name', 'relations')['targets'])->toBe(['company', 'opportunity']);

    $this->putJson("{$this->peopleUrl}/forms/task/{$id}", ['title' => 'Call', 'relations' => ["people:{$ada->id}"], 'assignee_ids' => []])->assertJsonValidationErrors('relations.0');
    $this->putJson("{$this->peopleUrl}/forms/task/{$id}", ['title' => 'Call', 'relations' => [$relations[1]], 'assignee_ids' => []])->assertOk();

    expect($task->refresh()->companies)->toBeEmpty()
        ->and($task->opportunities->modelKeys())->toBe([$deal->id])
        ->and($task->people->modelKeys())->toEqualCanonicalizing([$ada->id, $bea->id]);
});

it('keeps the company a lookup wrote while the form was open', function (): void {
    [$old, $found] = Company::factory()->for($this->workspace)->count(2)->create()->all();
    $person = People::factory()->for($this->workspace)->for($old)->create(['name' => 'Ada']);
    Enrichment::factory()->forPerson($person)->status(EnrichmentStatus::Applied)->create(['written' => [['target' => 'company', 'before' => null, 'after' => $found->id, 'rule' => 'company', 'at' => now()->toIso8601ZuluString()]]]);
    $form = $this->getJson("{$this->peopleUrl}/forms/people/{$person->id}")->assertOk()->json();
    $person->update(['company_id' => $found->id]);

    $this->putJson("{$this->peopleUrl}/forms/people/{$person->id}", ['name' => 'Ada Lovelace', 'company_id' => $form['values']['company_id'], 'originals' => $form['originals']])->assertOk();

    expect($person->refresh())->name->toBe('Ada Lovelace')->company_id->toBe($found->id);
});

it('refuses a record of another workspace', function (): void {
    $stranger = User::factory()->withWorkspace()->create()->currentWorkspace;
    $foreign = Company::factory()->for($stranger)->create();
    $person = People::factory()->for($stranger)->create();

    $this->getJson("{$this->url}/forms/company/{$foreign->id}")->assertNotFound();
    $this->putJson("{$this->url}/forms/company/{$foreign->id}", ['name' => 'Mine'])->assertNotFound();
    $this->postJson("{$this->url}/forms/note", ['title' => 'Call', 'relations' => [], 'owner' => ['entity' => 'company', 'id' => $foreign->id]])->assertJsonValidationErrors('owner.id');
    $this->postJson("{$this->url}/forms/note", ['title' => 'Call', 'relations' => ["people:{$person->id}"]])->assertUnprocessable();
    $this->getJson("{$this->url}/options?types[]=people")->assertOk()->assertExactJson([]);

    expect(Note::query()->count())->toBe(0);
});

it('offers records by name, grouped when the picker takes several types', function (): void {
    People::factory()->for($this->workspace)->create(['name' => 'Ada Lovelace']);
    People::factory()->for($this->workspace)->create(['name' => 'Grace Hopper']);
    Opportunity::factory()->for($this->workspace)->create(['name' => 'Ada renewal']);

    $options = $this->getJson("{$this->url}/options?types[]=people&types[]=opportunity&search=ada")->assertOk()->json();

    expect(array_column($options, 'label', 'group'))->toBe(['People' => 'Ada Lovelace', 'Opportunities' => 'Ada renewal'])
        ->and($options[0]['id'])->toStartWith('people:');
});

it('says who holds a record before a link takes it away', function (): void {
    [$near] = RecordFieldFixture::paired($this->workspace, 'company', 'people', 'advisor', 'advises', RelationshipCardinality::OneToOne);
    $person = People::factory()->for($this->workspace)->create(['name' => 'Ada']);
    Company::factory()->for($this->workspace)->create(['name' => 'Holder', 'custom_attributes' => ['advisor' => [$person->id]]]);
    $company = Company::factory()->for($this->workspace)->create();
    $save = fn (array $link): TestResponse => $this->putJson("{$this->url}/forms/company/{$company->id}", ['name' => 'Taker', 'custom_attributes' => ['advisor' => $link]]);

    $conflict = $this->getJson("{$this->url}/conflicts/{$near->id}?target={$person->id}&record={$company->id}")->assertOk()->json('conflict');
    expect($conflict)->toContain('Ada')->toContain('Holder');

    $save(['ids' => [$person->id], 'confirmed' => []])->assertJsonValidationErrors('custom_attributes.advisor');
    $save(['ids' => [$person->id], 'confirmed' => [$person->id]])->assertOk();

    expect(collect(($this->stored)($company, 'advisor'))->all())->toBe([$person->id]);
});

it('makes the member the account owner of a new company, and leaves it unset for a company made through the api', function (): void {
    $this->getJson("{$this->url}/forms/company")->assertOk()->assertJsonPath('values.account_owner_id', $this->user->id);

    actingWithToken(User::factory()->withPersonalWorkspace()->create());
    $this->postJson('/api/v1/companies', ['name' => 'Owner Leak Guard Co'])->assertCreated();

    expect(Company::query()->withoutGlobalScopes()->where('name', 'Owner Leak Guard Co')->sole()->account_owner_id)->toBeNull();
});

it('offers only the members of the workspace as assignees and account owners, the member first, and refuses anyone else', function (): void {
    $mate = User::factory()->create(['name' => 'Aaron Mate']);
    $this->workspace->users()->attach($mate, ['role' => WorkspaceRole::Member->value]);
    $stranger = User::factory()->withWorkspace()->create(['name' => 'Abe Stranger']);
    $members = [$this->user->id, $mate->id];

    foreach (['task' => 'assignee_ids', 'company' => 'account_owner_id'] as $entity => $field) {
        $offered = collect($this->getJson("{$this->url}/forms/{$entity}")->assertOk()->json('fields'))->firstWhere('name', $field)['options'];
        expect(array_column($offered, 'id'))->toBe($members);
    }

    $this->postJson("{$this->url}/forms/task", ['title' => 'Call', 'relations' => [], 'assignee_ids' => [$stranger->id]])->assertJsonValidationErrors('assignee_ids.0');
    $id = $this->postJson("{$this->url}/forms/task", ['title' => 'Call', 'relations' => [], 'assignee_ids' => [$mate->id]])->assertCreated()->json('id');

    expect(Task::query()->findOrFail($id)->assignees->modelKeys())->toBe([$mate->id]);
});

it('offers the most recently changed records of each type and none of another workspace', function (): void {
    Company::factory()->for($this->workspace)->create(['name' => 'Acme Corp', 'updated_at' => now()->subDay()]);
    Company::factory()->for($this->workspace)->create(['name' => 'Zeta Industries', 'updated_at' => now()]);
    People::factory()->for($this->workspace)->create(['name' => 'Adam Clark']);
    Opportunity::factory()->for($this->workspace)->create(['name' => 'Acme renewal']);
    Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create(['name' => 'Theirs Co']);
    $offered = fn (string $search = ''): array => collect($this->getJson("{$this->url}/options?types[]=company&types[]=people&types[]=opportunity&search={$search}")->assertOk()->json())
        ->groupBy('group')->map(fn (Collection $options): array => $options->pluck('label')->all())->all();

    expect($offered())->toBe(['Companies' => ['Zeta Industries', 'Acme Corp'], 'People' => ['Adam Clark'], 'Opportunities' => ['Acme renewal']])
        ->and($offered('Theirs'))->toBe([]);
});

it('searches every record type and treats wildcards as text', function (): void {
    Company::factory()->for($this->workspace)->create(['name' => 'Northwind Traders']);
    Company::factory()->for($this->workspace)->create(['name' => '100% Organic']);
    People::factory()->for($this->workspace)->create(['name' => 'Nora Northwind']);
    $offered = fn (string $search): array => array_column($this->getJson("{$this->url}/options?".http_build_query(['types' => ['company', 'people'], 'search' => $search]))->assertOk()->json(), 'label');

    expect($offered('northwind'))->toBe(['Northwind Traders', 'Nora Northwind'])
        ->and($offered('%'))->toBe(['100% Organic']);
});

it('offers at most ten records of each type when the picker takes several types', function (): void {
    Company::factory()->count(12)->for($this->workspace)->create(['name' => 'Harbor Freight']);

    expect($this->getJson("{$this->url}/options?types[]=company&types[]=people&search=harbor")->assertOk()->json())->toHaveCount(10);
});

it('describes a person by their company and links each option to its record', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Acme Corp']);
    $person = People::factory()->for($this->workspace)->create(['name' => 'Adam Clark', 'company_id' => $company->id]);

    $options = collect($this->getJson("{$this->url}/options?types[]=company&types[]=people")->assertOk()->json())->keyBy('id');

    expect($options["people:{$person->id}"])
        ->hint->toBe('Acme Corp')
        ->url->toBe(route('app.people.view', ['workspace' => $this->workspace, 'record' => $person]))
        ->and($options["company:{$company->id}"]['hint'])->toBeNull();
});

it('creates a :dataset through its form for the member, the workspace and the web, and renames it', function (string $records, string $entity, string $model, string $title, array $extra): void {
    $url = route("app.{$records}.index", $this->workspace)."/forms/{$entity}";

    $id = $this->postJson($url, [$title => 'Made here', ...$extra])->assertCreated()->json('id');
    $this->putJson("{$url}/{$id}", [$title => 'Renamed', ...$extra])->assertOk();

    expect($model::query()->findOrFail($id))
        ->{$title}->toBe('Renamed')
        ->creator_id->toBe($this->user->id)
        ->workspace_id->toBe($this->workspace->id)
        ->creation_source->toBe(CreationSource::WEB);
})->with([
    'company' => ['companies', 'company', Company::class, 'name', []],
    'person' => ['people', 'people', People::class, 'name', []],
    'opportunity' => ['opportunities', 'opportunity', Opportunity::class, 'name', []],
    'task' => ['tasks', 'task', Task::class, 'title', ['relations' => [], 'assignee_ids' => []]],
    'note' => ['notes', 'note', Note::class, 'title', ['relations' => []]],
]);

it('requires the name of a :dataset and refuses one longer than the column holds', function (string $records, string $entity, string $title, array $extra): void {
    $url = route("app.{$records}.index", $this->workspace)."/forms/{$entity}";

    $this->postJson($url, [$title => '', ...$extra])->assertJsonValidationErrors($title);
    $this->postJson($url, [$title => str_repeat('a', 256), ...$extra])->assertJsonValidationErrors($title);
})->with([
    'company' => ['companies', 'company', 'name', []],
    'person' => ['people', 'people', 'name', []],
    'opportunity' => ['opportunities', 'opportunity', 'name', []],
    'task' => ['tasks', 'task', 'title', ['relations' => [], 'assignee_ids' => []]],
    'note' => ['notes', 'note', 'title', ['relations' => []]],
]);

it('adds a newly typed tag to the options of the attribute when a company is saved', function (): void {
    filterBarField($this->user, 'company', 'labels', 'tags-input', ['Existing']);
    $company = Company::factory()->for($this->workspace)->create();

    $this->putJson("{$this->url}/forms/company/{$company->id}", ['name' => $company->name, 'custom_attributes' => ['labels' => ['Existing', 'TypedDuringEdit']]])->assertOk();

    expect(($this->attribute)('labels')->options->pluck('name')->all())->toContain('Existing', 'TypedDuringEdit');
});

it('keeps a read-only custom attribute when a person is saved', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $jobTitle = CustomAttribute::query()->where('entity_type', 'people')->where('code', 'job_title')->firstOrFail();
    $person->saveCustomAttributeValue($jobTitle, 'Founder');
    $jobTitle->forceFill(['settings' => [...$jobTitle->settings->toArray(), 'read_only' => true]])->save();
    $url = "{$this->peopleUrl}/forms/people/{$person->id}";
    $opened = $this->getJson($url)->assertOk()->json('values');

    $this->putJson($url, [...$opened, 'name' => 'Changed', 'custom_attributes' => [...$opened['custom_attributes'], 'job_title' => 'CEO']])->assertJsonValidationErrors('custom_attributes.job_title');
    $this->putJson($url, [...$opened, 'name' => 'Updated Person', 'custom_attributes' => Arr::except($opened['custom_attributes'], 'job_title')])->assertOk();

    expect($person->refresh()->name)->toBe('Updated Person')
        ->and($person->load('customAttributeValues.customAttribute')->getCustomAttributeValue($jobTitle->refresh()))->toBe('Founder');
});

it('saves an opportunity whose amount has more decimals than the amount field now allows', function (): void {
    $opportunity = Opportunity::factory()->for($this->workspace)->create();
    $opportunity->saveCustomAttributes(['amount' => 999.75]);
    $amount = CustomAttribute::query()->where('entity_type', 'opportunity')->where('code', 'amount')->sole();
    $amount->update(['settings' => [...$amount->settings->toArray(), 'additional' => [...$amount->settings->additional, 'decimal_places' => 0]]]);
    $url = route('app.opportunities.index', $this->workspace)."/forms/opportunity/{$opportunity->id}";

    $this->putJson($url, ['name' => 'Renamed Opportunity', 'custom_attributes' => $this->getJson($url)->assertOk()->json('values.custom_attributes')])->assertOk();

    expect($opportunity->refresh()->name)->toBe('Renamed Opportunity')
        ->and($opportunity->load('customAttributeValues.customAttribute')->getCustomAttributeValue($amount))->toBe(999.75);
});

it('names the contact of an opportunity the point of contact on its form', function (): void {
    $opportunity = Opportunity::factory()->for($this->workspace)->create();
    $url = route('app.opportunities.index', $this->workspace).'/forms/opportunity';

    foreach (['', "/{$opportunity->id}"] as $record) {
        expect(collect($this->getJson("{$url}{$record}")->assertOk()->json('fields'))->firstWhere('name', 'contact_id')['label'])->toBe('Point of Contact');
    }
});

it('opens a new task form without reading saved values or repeating a query for each field', function (): void {
    DB::enableQueryLog();
    $this->getJson(route('app.tasks.index', $this->workspace).'/forms/task')->assertOk();
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    expect($queries->filter(fn (string $sql): bool => str_contains($sql, 'from "custom_attribute_values"')))->toBeEmpty()
        ->and($queries->filter(fn (string $sql): bool => str_starts_with($sql, 'select * from "custom_attributes"'))->countBy()->max())->toBeLessThanOrEqual(2);
});

it('notifies only the assignees the form of a new task sent', function (): void {
    Notification::fake();
    [$intended, $concurrent] = User::factory()->count(2)->create(['notification_preferences' => ['task_assigned' => ['email' => true]]])->all();
    $this->workspace->users()->attach([$intended->id, $concurrent->id], ['role' => WorkspaceRole::Member->value]);
    $added = false;
    DB::listen(function (QueryExecuted $query) use ($concurrent, &$added): void {
        $taskId = $added || ! str_contains($query->sql, 'insert into "task_user"') ? null : DB::table('tasks')->where('title', 'Assigned Task')->value('id');

        if (is_string($taskId)) {
            $added = true;
            DB::table('task_user')->insert(['task_id' => $taskId, 'user_id' => $concurrent->id]);
        }
    });

    $this->postJson(route('app.tasks.index', $this->workspace).'/forms/task', ['title' => 'Assigned Task', 'relations' => [], 'assignee_ids' => [$intended->id]])->assertCreated();

    Notification::assertSentTo($intended, TaskAssignedNotification::class, fn (TaskAssignedNotification $notification, array $channels): bool => in_array('mail', $channels, true));
    Notification::assertNotSentTo($concurrent, TaskAssignedNotification::class);
});

it('tells a member assigned to a new task with a link that opens the task', function (): void {
    $assignee = User::factory()->create();
    $this->workspace->users()->attach($assignee, ['role' => WorkspaceRole::Admin->value]);

    $id = $this->postJson(route('app.tasks.index', $this->workspace).'/forms/task', ['title' => 'Assigned Task', 'relations' => [], 'assignee_ids' => [$assignee->id]])->assertCreated()->json('id');

    expect(TaskAssignedNotification::present($assignee->notifications()->sole())->getActions()[0]->getUrl())->toEndWith("/tasks?task={$id}");
});

it('takes one assignee off a task, then every assignee, and refuses one from another workspace', function (): void {
    [$kept, $removed] = User::factory()->count(2)->create()->all();
    $this->workspace->users()->attach([$kept->id, $removed->id], ['role' => WorkspaceRole::Member->value]);
    $outsider = User::factory()->withWorkspace()->create();
    $task = Task::factory()->for($this->workspace)->create();
    $task->assignees()->attach([$kept->id, $removed->id]);
    $save = fn (array $assignees): TestResponse => $this->putJson(route('app.tasks.index', $this->workspace)."/forms/task/{$task->id}", ['title' => $task->title, 'relations' => [], 'assignee_ids' => $assignees]);

    $save([$kept->id])->assertOk();
    expect($task->refresh()->assignees->modelKeys())->toBe([$kept->id]);

    $save([$outsider->id])->assertJsonValidationErrors('assignee_ids.0');
    expect($task->refresh()->assignees->modelKeys())->toBe([$kept->id])
        ->and($outsider->notifications()->count())->toBe(0);

    $save([])->assertOk();
    expect($task->refresh()->assignees)->toBeEmpty();
});

it('fills the records a note links to and unlinks the ones taken off', function (): void {
    $note = Note::factory()->for($this->workspace)->create();
    $kept = Company::factory()->for($this->workspace)->create();
    $removed = People::factory()->for($this->workspace)->create();
    $note->companies()->attach($kept);
    $note->people()->attach($removed);
    $url = route('app.notes.index', $this->workspace)."/forms/note/{$note->id}";

    expect($this->getJson($url)->assertOk()->json('values.relations'))->toEqualCanonicalizing(["company:{$kept->id}", "people:{$removed->id}"]);
    $this->putJson($url, ['title' => $note->title, 'relations' => ["company:{$kept->id}"]])->assertOk();

    expect($note->companies()->pluck('companies.id')->all())->toBe([$kept->id])
        ->and($note->people()->count())->toBe(0);
});

it('keeps a checklist and its ticks when a task is saved, and shows them to a viewer', function (): void {
    $description = CustomAttribute::query()->where('entity_type', 'task')->where('code', 'description')->firstOrFail();
    $task = Task::factory()->for($this->workspace)->create();
    $task->saveCustomAttributeValue($description, '<ul data-type="taskList">'
        .'<li data-checked="true" data-type="taskItem"><label><input type="checkbox" checked="checked"><span></span></label><div><p>Call Bob</p></div></li>'
        .'<li data-checked="false" data-type="taskItem"><label><input type="checkbox"><span></span></label><div><p>Send quote</p></div></li>'
        .'</ul><p>Notes</p><table><tbody><tr><td><p>Cell one</p></td><td><p>Cell two</p></td></tr></tbody></table>');
    $url = route('app.tasks.index', $this->workspace)."/forms/task/{$task->id}";

    $this->putJson($url, [...$this->getJson($url)->assertOk()->json('values'), 'title' => 'Renamed'])->assertOk();
    $saved = $task->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($description);

    expect(substr_count($saved, 'data-checked="true"'))->toBe(1)
        ->and(substr_count($saved, 'data-checked="false"'))->toBe(1)
        ->and($saved)->toContain('Call Bob', 'Send quote', '<p>Notes</p>', '<table');

    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);

    expect(json_encode($this->actingAs($viewer)->getJson($url)->assertOk()->json('values.custom_attributes.description')))->toContain('data-checked=\"true\"', 'Send quote');
});
