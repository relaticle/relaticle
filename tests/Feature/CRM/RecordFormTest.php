<?php

declare(strict_types=1);

use App\Enums\CustomAttributes\TaskField;
use App\Enums\WorkspaceRole;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\OpportunityResource;
use App\Filament\Resources\PeopleResource;
use App\Filament\Resources\TaskResource;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Web\Records\Controllers\RecordFormController;
use App\Web\Records\Controllers\RecordLinkConflictController;
use App\Web\Records\Controllers\RecordOptionController;
use App\Web\Records\Presenters\RecordForm;
use App\Web\Records\Presenters\RecordOptions;
use App\Web\Records\Requests\RecordFormRequest;
use Filament\Facades\Filament;
use Illuminate\Testing\TestResponse;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Models\Enrichment;
use Tests\Helpers\RecordFieldFixture;

mutates(RecordFormController::class, RecordFormRequest::class, RecordForm::class, RecordOptions::class, RecordOptionController::class, RecordLinkConflictController::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create(['timezone' => 'America/New_York']);
    $this->workspace = $this->user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->actingAs($this->user);
    Filament::setCurrentPanel('app');
    Filament::setTenant($this->workspace);
    $this->url = CompanyResource::getUrl(tenant: $this->workspace);
    $this->peopleUrl = PeopleResource::getUrl(tenant: $this->workspace);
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
    $url = OpportunityResource::getUrl(tenant: $this->workspace);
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

    $this->putJson(OpportunityResource::getUrl(tenant: $this->workspace)."/forms/opportunity/{$opportunity->id}", ['name' => 'Renamed', 'company_id' => $company->id, 'contact_id' => $contact->id])->assertOk();

    expect($opportunity->refresh())->name->toBe('Renamed')->company_id->toBe($company->id)->contact_id->toBe($contact->id);
});

it('opens the form of a deleted task to read, and refuses to save it', function (): void {
    $task = Task::factory()->for($this->workspace)->create(['title' => 'Send the quote', 'deleted_at' => now()]);
    $url = TaskResource::getUrl(tenant: $this->workspace)."/forms/task/{$task->id}";

    $form = $this->getJson($url)->assertOk()->assertJsonPath('text.heading', 'View Send the quote')->assertJsonMissingPath('text.submit');
    expect(array_unique(array_column($form->json('fields'), 'readOnly')))->toBe([true]);

    $this->putJson($url, ['title' => 'Changed', 'assignee_ids' => [], 'relations' => []])->assertNotFound();
});

it('opens the form of a task to a viewer to read only', function (): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $task = Task::factory()->for($this->workspace)->create();

    $form = $this->actingAs($viewer)->getJson(TaskResource::getUrl(tenant: $this->workspace)."/forms/task/{$task->id}")->assertOk()->assertJsonMissingPath('text.submit');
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
