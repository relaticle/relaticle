<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Web\Records\Presenters\RecordCells;
use App\Web\Records\Presenters\RecordChips;

mutates(RecordCells::class, RecordChips::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
});

/** @return array<string, array<string, mixed>> */
function linkedRecordCells(string $list): array
{
    return collect(test()->get(route($list, test()->workspace))->assertOk()->inertiaProps('rows.data'))
        ->mapWithKeys(fn (array $row): array => [$row['id'] => $row['cells']['relations']['records'] ?? []])
        ->all();
}

it('links every record a :dataset belongs to, to its own page', function (string $model, string $list): void {
    $record = $model::factory()->recycle([$this->user, $this->workspace])->create();
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Northwind Traders']);
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Hale']);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Northwind renewal']);
    $record->companies()->attach($company);
    $record->people()->attach($person);
    $record->opportunities()->attach($opportunity);

    expect(array_map(fn (array $chip): array => [$chip['name'], $chip['url']], linkedRecordCells($list)[$record->id]))->toBe([
        ['Northwind Traders', route('app.companies.view', ['workspace' => $this->workspace, 'record' => $company])],
        ['Nora Hale', route('app.people.view', ['workspace' => $this->workspace, 'record' => $person])],
        ['Northwind renewal', route('app.opportunities.view', ['workspace' => $this->workspace, 'record' => $opportunity])],
    ]);
})->with([
    'note' => [Note::class, 'app.notes.list'],
    'task' => [Task::class, 'app.tasks.index'],
]);

it('sends a single linked record, and nothing for a :dataset with none', function (string $model, string $list): void {
    $linked = $model::factory()->recycle([$this->user, $this->workspace])->create();
    $linked->people()->attach(People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Hale']));
    $empty = $model::factory()->recycle([$this->user, $this->workspace])->create();

    $cells = linkedRecordCells($list);

    expect(array_column($cells[$linked->id], 'name'))->toBe(['Nora Hale'])
        ->and($cells[$empty->id])->toBe([]);
})->with([
    'note' => [Note::class, 'app.notes.list'],
    'task' => [Task::class, 'app.tasks.index'],
]);
