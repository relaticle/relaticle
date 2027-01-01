<?php

declare(strict_types=1);

use App\Domain\Records\Queries\RecordTableQuery;
use App\Domain\Records\Support\RecordColumns;
use App\Enums\CustomAttributes\CompanyField;
use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Web\Records\Controllers\RecordPageController;
use App\Web\Records\Presenters\RecordCells;
use App\Web\Records\Presenters\RecordTableProps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Tests\Helpers\RecordFieldFixture;

mutates(RecordPageController::class, RecordTableQuery::class, RecordTableProps::class, RecordCells::class, RecordColumns::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    $this->listUrl = fn (string $records, array $query = []): string => ($records === 'notes' ? route('app.notes.list', $this->workspace) : route("app.{$records}.index", $this->workspace)).'?'.http_build_query(['page' => 1, ...$query]);
    $this->rows = fn (string $records, array $query = []): array => $this->get(($this->listUrl)($records, $query))->assertOk()->inertiaProps('rows');
    $this->ids = fn (string $records, array $query = []): array => array_column(($this->rows)($records, $query)['data'], 'id');
    $this->member = function (string $name): User {
        $member = User::factory()->create(['name' => $name]);
        $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);

        return $member;
    };
    $this->rule = fn (string $field, string $condition, mixed $value): array => ['filters' => ['conditions' => ['rules' => [['field' => $field, 'condition' => $condition, 'value' => $value]]]]];
    $this->cell = fn (string $records, string $column, Model $record): array => collect(($this->rows)($records)['data'])->firstWhere('id', $record->getKey())['cells'][$column] ?? [];
});

dataset('record lists', [
    'companies' => ['companies', Company::class],
    'people' => ['people', People::class],
    'opportunities' => ['opportunities', Opportunity::class],
    'tasks' => ['tasks', Task::class],
    'notes' => ['notes', Note::class],
]);

it('offers the columns each list is known by', function (string $records, array $columns): void {
    expect(array_column($this->get(($this->listUrl)($records))->assertOk()->inertiaProps('table.columns'), 'name'))->toContain(...$columns);
})->with([
    'companies' => ['companies', ['name', 'accountOwner.name', 'creator.name', 'deleted_at', 'created_at', 'updated_at']],
    'people' => ['people', ['name', 'company.name', 'creator.name', 'created_at', 'updated_at', 'deleted_at']],
    'opportunities' => ['opportunities', ['name', 'creator.name', 'deleted_at', 'created_at', 'updated_at']],
    'tasks' => ['tasks', ['title', 'relations', 'assignees.name', 'creator.name', 'created_at', 'updated_at', 'deleted_at']],
    'notes' => ['notes', ['title', 'creator.name', 'deleted_at', 'created_at', 'updated_at']],
]);

it('sorts the :dataset column both ways', function (string $records, string $model, string $column): void {
    $value = function (int $rank) use ($column): array {
        $when = now()->subDays(10 - $rank)->toDateTimeString();

        return match ($column) {
            'name', 'title' => [$column => "Record {$rank}"],
            'creator.name' => ['creator_id' => ($this->member)("Member {$rank}")->id],
            'accountOwner.name' => ['account_owner_id' => ($this->member)("Owner {$rank}")->id],
            'company.name' => ['company_id' => Company::factory()->for($this->workspace)->create(['name' => "Company {$rank}"])->id],
            default => [$column => $when],
        };
    };
    $made = [];
    foreach ([1, 0, 2] as $rank) {
        $record = $model::factory()->for($this->workspace)->create();
        DB::table($record->getTable())->where('id', $record->id)->update($value($rank));
        $made[$rank] = $record->id;
    }
    ksort($made);
    $this->put(route("app.{$records}.index", $this->workspace).'/table', ['view' => null, 'state' => [
        'columns' => [['name' => $column, 'isToggled' => true]], 'sort' => null, 'rules' => [], 'deleted' => null, 'grouping' => null, 'perPage' => 25, 'widths' => [], 'labels' => [], 'pinned' => [],
    ]])->assertRedirect();
    $sorted = fn (string $direction): array => array_values(array_intersect(($this->ids)($records, ['sort' => "{$column}:{$direction}", 'filters' => ['trashed' => ['value' => '1']]]), $made));

    expect($sorted('asc'))->toBe(array_values($made))
        ->and($sorted('desc'))->toBe(array_reverse(array_values($made)));
})->with([
    'companies name' => ['companies', Company::class, 'name'],
    'companies accountOwner.name' => ['companies', Company::class, 'accountOwner.name'],
    'companies creator.name' => ['companies', Company::class, 'creator.name'],
    'companies deleted_at' => ['companies', Company::class, 'deleted_at'],
    'companies created_at' => ['companies', Company::class, 'created_at'],
    'companies updated_at' => ['companies', Company::class, 'updated_at'],
    'people company.name' => ['people', People::class, 'company.name'],
    'people creator.name' => ['people', People::class, 'creator.name'],
    'people created_at' => ['people', People::class, 'created_at'],
    'people updated_at' => ['people', People::class, 'updated_at'],
    'people deleted_at' => ['people', People::class, 'deleted_at'],
    'opportunities creator.name' => ['opportunities', Opportunity::class, 'creator.name'],
    'opportunities deleted_at' => ['opportunities', Opportunity::class, 'deleted_at'],
    'opportunities created_at' => ['opportunities', Opportunity::class, 'created_at'],
    'opportunities updated_at' => ['opportunities', Opportunity::class, 'updated_at'],
    'tasks creator.name' => ['tasks', Task::class, 'creator.name'],
    'tasks created_at' => ['tasks', Task::class, 'created_at'],
    'tasks updated_at' => ['tasks', Task::class, 'updated_at'],
    'tasks deleted_at' => ['tasks', Task::class, 'deleted_at'],
    'notes creator.name' => ['notes', Note::class, 'creator.name'],
    'notes deleted_at' => ['notes', Note::class, 'deleted_at'],
    'notes created_at' => ['notes', Note::class, 'created_at'],
    'notes updated_at' => ['notes', Note::class, 'updated_at'],
]);

it('narrows the :dataset list with a contains rule on its name and to the records one member created', function (string $records, string $model): void {
    $title = $model === Task::class || $model === Note::class ? 'title' : 'name';
    $colleague = ($this->member)('Casey Colleague');
    $mine = $model::factory()->for($this->workspace)->create([$title => 'Northwind renewal']);
    $theirs = $model::factory()->for($this->workspace)->create([$title => 'Globex kickoff']);
    DB::table($theirs->getTable())->where('id', $theirs->id)->update(['creator_id' => $colleague->id]);
    DB::table($mine->getTable())->where('id', $mine->id)->update(['creator_id' => $this->user->id]);

    expect(($this->ids)($records, ($this->rule)($title, 'contains', 'northwind')))->toBe([$mine->id])
        ->and(($this->ids)($records, ($this->rule)('creator', 'is_any_of', [$colleague->id])))->toBe([$theirs->id]);
})->with('record lists');

it('narrows a list by account owner, company and assignee', function (): void {
    $colleague = ($this->member)('Casey Colleague');
    $owned = Company::factory()->for($this->workspace)->create(['account_owner_id' => $colleague->id]);
    Company::factory()->for($this->workspace)->create(['account_owner_id' => $this->user->id]);
    $worker = People::factory()->for($this->workspace)->for($owned)->create();
    People::factory()->for($this->workspace)->create();
    [$assigned, $other] = Task::factory()->for($this->workspace)->count(2)->create()->all();
    $assigned->assignees()->attach($this->user);
    $other->assignees()->attach($colleague);

    expect(($this->ids)('companies', ($this->rule)('accountOwner', 'is_any_of', [$colleague->id])))->toBe([$owned->id])
        ->and(($this->ids)('people', ($this->rule)('company', 'is_any_of', [$owned->id])))->toBe([$worker->id])
        ->and(($this->ids)('tasks', ($this->rule)('assignees', 'is_any_of', [$this->user->id])))->toBe([$assigned->id]);
});

it('leaves deleted records out of the :dataset list and pages it twenty-five at a time, newest first', function (string $records, string $model): void {
    $model::factory()->for($this->workspace)->trashed()->count(3)->create();
    $live = collect(range(1, 30))->map(fn (int $minute): Model => tap($model::factory()->for($this->workspace)->create(), fn (Model $record) => DB::table($record->getTable())->where('id', $record->id)->update(['created_at' => now()->subMinutes($minute)])))->pluck('id')->all();

    $first = ($this->rows)($records);

    expect($first['total'])->toBe(30)
        ->and(array_column($first['data'], 'id'))->toBe(array_slice($live, 0, 25))
        ->and(($this->ids)($records, ['page' => 2]))->toBe(array_slice($live, 25));
})->with('record lists');

it('links every email and phone number in international format, and a link without its scheme, on the list and the page of a person', function (): void {
    $person = People::factory()->for($this->workspace)->create(['custom_attributes' => [
        'emails' => ['brian@airbnb.com', 'brian.chesky@gmail.com'],
        'phone_number' => ['+14155550100', '+442071838750'],
        'linkedin' => ['https://www.linkedin.com/in/brianchesky', 'airbnb.com/brian'],
    ]]);
    DB::table('custom_attribute_values')->where('entity_id', $person->id)
        ->whereIn('custom_attribute_id', DB::table('custom_attributes')->where('code', 'emails')->select('id'))
        ->update(['json_value' => json_encode(['brian@airbnb.com', '', 'brian.chesky@gmail.com'])]);
    $page = collect($this->get(route('app.people.view', ['workspace' => $this->workspace, 'record' => $person]))->assertOk()->inertiaProps('details.fields'))->pluck('cell', 'name');

    foreach (['list' => fn (string $code): array => ($this->cell)('people', "custom_attributes.{$code}", $person), 'page' => fn (string $code): array => $page["custom_attributes.{$code}"]] as $cell) {
        expect(array_column($cell('emails')['links'], 'href'))->toBe(['mailto:brian@airbnb.com', 'mailto:brian.chesky@gmail.com'])
            ->and(array_column($cell('phone_number')['links'], 'label', 'href'))->toBe(['tel:+14155550100' => '+1 415-555-0100', 'tel:+442071838750' => '+44 20 7183 8750'])
            ->and(array_column($cell('linkedin')['links'], 'label', 'href'))->toBe(['https://www.linkedin.com/in/brianchesky' => 'linkedin.com/in/brianchesky', 'https://airbnb.com/brian' => 'airbnb.com/brian']);
    }
});

it('reads a list of people with the titles and logos of the records they link to in a fixed number of queries', function (): void {
    config()->set('services.brandfetch.client_id', 'test-client');
    RecordFieldFixture::record($this->workspace, 'people', 'task', 'next_task', RelationshipCardinality::ManyToOne, 'Next task');
    RecordFieldFixture::record($this->workspace, 'people', 'company', 'referred_by', RelationshipCardinality::ManyToOne, 'Referred by');
    $queries = function (int $rows): int {
        foreach (range(People::query()->count() + 1, $rows) as $row) {
            People::factory()->for($this->workspace)->create(['custom_attributes' => [
                'next_task' => Task::factory()->for($this->workspace)->create(['title' => "Follow-up {$row}"])->id,
                'referred_by' => Company::factory()->for($this->workspace)->create(['custom_attributes' => [CompanyField::DOMAINS->value => ["referrer-{$row}.com"]]])->id,
            ]]);
        }

        ($this->rows)('people');
        DB::flushQueryLog();
        DB::enableQueryLog();
        $shown = json_encode(($this->rows)('people'));
        DB::disableQueryLog();
        expect($shown)->toContain('Follow-up 1', "Follow-up {$rows}", "referrer-{$rows}.com");

        return count(DB::getQueryLog());
    };

    expect($queries(2))->toBe($queries(5));
});

it('reads the page and the form of a person with the companies they link to in a fixed number of queries', function (): void {
    config()->set('services.brandfetch.client_id', 'test-client');
    $vendors = RecordFieldFixture::record($this->workspace, 'people', 'company', 'vendors', RelationshipCardinality::ManyToMany, 'Vendors');
    $person = People::factory()->for($this->workspace)->create();
    $page = route('app.people.view', ['workspace' => $this->workspace, 'record' => $person]);
    $form = route('app.people.index', $this->workspace)."/forms/people/{$person->id}";
    $queries = function (int $companies) use ($person, $vendors, $page, $form): array {
        foreach (range(Company::query()->count() + 1, $companies) as $index) {
            Company::factory()->for($this->workspace)->create(['custom_attributes' => [CompanyField::DOMAINS->value => ["vendor-{$index}.com"]]]);
        }
        $person->update(['custom_attributes' => [$vendors->code => Company::query()->pluck('id')->all()]]);
        $count = function (Closure $read) use ($companies): int {
            $read();
            DB::flushQueryLog();
            DB::enableQueryLog();
            expect((string) $read()->getContent())->toContain("vendor-{$companies}.com");
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        return ['page' => $count(fn () => $this->get($page)->assertOk()), 'form' => $count(fn () => $this->getJson($form)->assertOk())];
    };

    expect($queries(2))->toBe($queries(5));
});

it('sorts the stage of opportunities by the place of the option, not by its id', function (): void {
    $stage = CustomAttribute::query()->forEntity(Opportunity::class)->where('code', OpportunityField::STAGE)->sole();
    $options = $stage->options()->reorder()->orderBy('id')->get();
    $options->values()->each(fn (CustomAttributeOption $option, int $index): bool => $option->update(['sort_order' => $options->count() - $index]));
    $first = Opportunity::factory()->for($this->workspace)->create();
    $first->saveCustomAttributeValue($stage, $options->last()->getKey());
    $last = Opportunity::factory()->for($this->workspace)->create();
    $last->saveCustomAttributeValue($stage, $options->first()->getKey());

    expect(($this->ids)('opportunities', ['sort' => 'custom_attributes.stage:asc']))->toBe([$first->id, $last->id])
        ->and(($this->ids)('opportunities', ['sort' => 'custom_attributes.stage:desc']))->toBe([$last->id, $first->id]);
});

it('puts an opportunity without an amount last in each direction', function (string $direction, array $expected): void {
    $amount = CustomAttribute::query()->forEntity(Opportunity::class)->where('code', OpportunityField::AMOUNT)->sole();
    $made = ['empty' => Opportunity::factory()->for($this->workspace)->create(), 'low' => Opportunity::factory()->for($this->workspace)->create(), 'high' => Opportunity::factory()->for($this->workspace)->create()];
    $made['low']->saveCustomAttributeValue($amount, 1000);
    $made['high']->saveCustomAttributeValue($amount, 100000);

    expect(($this->ids)('opportunities', ['sort' => "custom_attributes.amount:{$direction}"]))->toBe(array_map(fn (string $key): string => $made[$key]->id, $expected));
})->with([
    'ascending' => ['asc', ['low', 'high', 'empty']],
    'descending' => ['desc', ['high', 'low', 'empty']],
]);

it('shows a date-only attribute on its own day whatever the time zone of the member', function (): void {
    $this->user->forceFill(['timezone' => 'America/Los_Angeles'])->save();
    $opportunity = Opportunity::factory()->for($this->workspace)->create();
    $opportunity->saveCustomAttributes(['close_date' => '2026-08-19']);

    expect(($this->cell)('opportunities', 'custom_attributes.close_date', $opportunity)['text'])->toBe('Aug 19, 2026');
});

it('keeps the attribute columns of opportunities in their order after one was switched off and on again', function (): void {
    $amount = CustomAttribute::query()->forEntity(Opportunity::class)->where('code', OpportunityField::AMOUNT->value)->firstOrFail();
    $amount->update(['active' => false]);
    $amount->update(['active' => true]);

    $columns = array_column($this->get(($this->listUrl)('opportunities'))->inertiaProps('table.columns'), 'name');

    expect(array_values(array_filter($columns, fn (string $name): bool => str_starts_with($name, 'custom_attributes.'))))
        ->toBe(['custom_attributes.amount', 'custom_attributes.close_date', 'custom_attributes.stage']);
});

it('shows only the chosen options of a :dataset attribute, with their colours, on the list and the page of an opportunity', function (string $type): void {
    $field = CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(), 'entity_type' => 'opportunity', 'type' => $type, 'code' => 'segments',
        'settings' => new CustomAttributeSettingsData(enable_option_colors: true),
    ]);
    foreach (['Enterprise' => '#16a34a', 'SMB' => null, 'Mid-market' => null] as $name => $color) {
        $field->options()->create(['tenant_id' => $this->workspace->getKey(), 'name' => $name, 'sort_order' => $field->options()->count(), 'settings' => ['color' => $color]]);
    }
    $opportunity = Opportunity::factory()->for($this->workspace)->create(['custom_attributes' => ['segments' => $field->options()->whereIn('name', ['Enterprise', 'SMB'])->pluck('id')->all()]]);
    $page = collect($this->get(route('app.opportunities.view', ['workspace' => $this->workspace, 'record' => $opportunity]))->assertOk()->inertiaProps('details.fields'))->firstWhere('name', 'custom_attributes.segments')['cell'];

    foreach ([($this->cell)('opportunities', 'custom_attributes.segments', $opportunity), $page] as $cell) {
        expect(json_encode($cell))->toContain('Enterprise', 'SMB', '#16a34a')->not->toContain('Mid-market');
    }
})->with(['multi-select', 'checkbox-list']);

it('shows the due date of a task in the time zone of the member and in the format of the dates beside it', function (): void {
    $this->user->forceFill(['timezone' => 'Asia/Tokyo'])->save();
    $task = Task::factory()->for($this->workspace)->create(['custom_attributes' => ['due_date' => '2026-08-18 23:30:00']]);
    DB::table('tasks')->where('id', $task->id)->update(['created_at' => '2026-08-18 23:30:00']);

    $this->put(route('app.tasks.index', $this->workspace).'/table', ['view' => null, 'state' => [
        'columns' => [['name' => 'created_at', 'isToggled' => true]], 'sort' => null, 'rules' => [], 'deleted' => null, 'grouping' => null, 'perPage' => 25, 'widths' => [], 'labels' => [], 'pinned' => [],
    ]])->assertRedirect();

    expect(($this->cell)('tasks', 'custom_attributes.due_date', $task)['text'])->toBe('Aug 19, 2026 08:30')
        ->and(($this->cell)('tasks', 'created_at', $task)['text'])->toBe('Aug 19, 2026 08:30');
});

it('names the title and date columns and filter fields of tasks, and the title on their form, in the language of the member', function (string $locale, array $expected): void {
    $this->user->forceFill(['locale' => $locale])->save();
    $page = $this->get(($this->listUrl)('tasks'))->assertOk();
    $columns = array_column($page->inertiaProps('table.columns'), 'label', 'name');
    $fields = array_column($page->inertiaProps('fields'), 'label', 'key');
    $form = collect($this->getJson(route('app.tasks.index', $this->workspace).'/forms/task')->assertOk()->json('fields'))->firstWhere('name', 'title');

    expect(array_intersect_key($columns, $expected))->toBe($expected)
        ->and([$fields['title'], $fields['created_at'], $fields['updated_at']])->toBe([$expected['title'], $expected['created_at'], $expected['updated_at']])
        ->and($form['label'])->toBe($expected['title']);
})->with([
    'de' => ['de', ['title' => 'Titel', 'created_at' => 'Erstellt am', 'updated_at' => 'Aktualisiert am', 'deleted_at' => 'Gelöscht am']],
    'es' => ['es', ['title' => 'Título', 'created_at' => 'Creada el', 'updated_at' => 'Actualizada el', 'deleted_at' => 'Eliminada el']],
    'fr' => ['fr', ['title' => 'Titre', 'created_at' => 'Créé le', 'updated_at' => 'Mis à jour le', 'deleted_at' => 'Supprimé le']],
]);
