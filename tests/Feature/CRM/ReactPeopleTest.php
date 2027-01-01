<?php

declare(strict_types=1);

use App\Domain\Records\Actions\ChangeRecords;
use App\Domain\Records\Actions\ChangeRelatedRecords;
use App\Domain\Records\Queries\RecordsQuery;
use App\Domain\Records\Queries\RecordTableQuery;
use App\Domain\Records\Support\RecordColumns;
use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Models\Company;
use App\Models\Export;
use App\Models\Note;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordCells;
use App\Web\Records\Presenters\RecordPageProps;
use App\Web\Records\Presenters\RelatedTables;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Http\Controllers\RecordMassSendController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;

mutates(RecordPage::class, RecordColumns::class, RecordCells::class, RecordPageProps::class, RecordsQuery::class, RecordTableQuery::class, ChangeRecords::class, ChangeRelatedRecords::class, RelatedTables::class, RecordMassSendController::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    $this->url = route('app.people.index', $this->workspace);
    $this->foreign = fn (): Workspace => User::factory()->withWorkspace()->create()->currentWorkspace;
});

it('lists only the people of the workspace, each with the company it works at', function (): void {
    $acme = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);
    $ada = People::factory()->for($this->workspace)->for($acme)->create(['name' => 'Ada Lovelace']);
    People::factory()->for(($this->foreign)())->create();

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Records/Index')
        ->where('entity', 'people')
        ->where('table.columns.0.name', 'name')
        ->where('table.columns.1.name', 'company.name')
        ->where('rows.total', 1)
        ->where('rows.data.0.id', $ada->id)
        ->where('rows.data.0.cells.name.text', 'Ada Lovelace')
        ->where('rows.data.0.cells', fn (Collection $cells): bool => $cells['company.name']['records'][0]['id'] === $acme->id && $cells['company.name']['records'][0]['name'] === 'Acme'));
});

it('sorts people by the name of their company', function (): void {
    [$zeta, $acme] = array_map(fn (string $name): Company => Company::factory()->for($this->workspace)->create(['name' => $name]), ['Zeta', 'Acme']);
    $first = People::factory()->for($this->workspace)->for($zeta)->create(['name' => 'Ada']);
    $second = People::factory()->for($this->workspace)->for($acme)->create(['name' => 'Bea']);
    $order = fn (string $direction): array => collect($this->getJson("{$this->url}/table/{$first->id}/preview?position=0&sort=company.name:{$direction}")->assertOk()->json('place'))->only(['position', 'previous', 'next'])->all();

    expect($order('asc'))->toBe(['position' => 1, 'previous' => $second->id, 'next' => null])
        ->and($order('desc'))->toBe(['position' => 0, 'previous' => null, 'next' => $second->id]);
});

it('shows a person with the company, the line under the name and the number a phone can call', function (): void {
    $acme = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);
    $ada = People::factory()->for($this->workspace)->for($acme)->create(['name' => 'Ada Lovelace']);
    $bare = People::factory()->for($this->workspace)->create(['company_id' => null]);
    $foreign = People::factory()->for(($this->foreign)())->create();
    resolve(CurrentWorkspace::class)->within($this->workspace, fn (): bool => $ada->update(['custom_attributes' => ['job_title' => 'Founder', 'phone_number' => ['+12025550143']]]));

    $this->get("{$this->url}/{$ada->id}")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Records/Show')
        ->where('record.name', 'Ada Lovelace')
        ->where('record.shape', 'rounded-full')
        ->where('record.phoneLine', 'Founder · Acme')
        ->where('record.call', 'tel:+12025550143')
        ->where('details.fields.0.name', 'company.name')
        ->where('details.fields.0.cell.records.0.id', $acme->id)
        ->where('tabs', fn (Collection $tabs): bool => $tabs->pluck('table.entity')->filter()->values()->all() === ['task', 'note']));
    $this->get("{$this->url}/{$bare->id}")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('record.phoneLine', null)
        ->where('record.call', null));
    $this->get("{$this->url}/{$foreign->id}")->assertNotFound();
});

it('deletes, restores and force deletes only people of the workspace', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $foreign = People::factory()->for(($this->foreign)())->create();
    $change = fn (string $change): TestResponse => $this->postJson("{$this->url}/records/{$change}", ['ids' => [$person->id, $foreign->id]])->assertOk();
    $find = fn (People $record): ?People => People::query()->withoutGlobalScopes()->find($record->id);

    $change('delete')->assertJsonPath('status', 'success');
    expect($find($person)->trashed())->toBeTrue()
        ->and($find($foreign)->trashed())->toBeFalse();

    $change('restore');
    expect($find($person)->trashed())->toBeFalse();

    $change('delete');
    $change('force-delete');
    expect($find($person))->toBeNull()
        ->and($find($foreign))->not->toBeNull();
});

it('refuses `:dataset` of a person to a viewer', function (string $change, bool $trashed): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $person = People::factory()->for($this->workspace)->create(['deleted_at' => $trashed ? now() : null]);

    $this->actingAs($viewer)->postJson("{$this->url}/records/{$change}", ['ids' => [$person->id]])->assertForbidden();

    expect(People::withTrashed()->find($person->id)?->trashed())->toBe($trashed);
})->with([
    'delete' => ['delete', false],
    'restore' => ['restore', true],
    'force-delete' => ['force-delete', true],
]);

it('exports people with their company', function (): void {
    Storage::fake('local');
    $acme = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);
    $ada = People::factory()->for($this->workspace)->for($acme)->create(['name' => 'Ada']);
    People::factory()->for($this->workspace)->create(['name' => 'Bea']);

    $this->postJson("{$this->url}/export", ['columns' => [['name' => 'name', 'label' => 'Person'], ['name' => 'company.name', 'label' => 'Employer']], 'ids' => [$ada->id]])->assertOk();

    $directory = Export::query()->sole()->getFileDirectory();
    expect(trim(Storage::disk('local')->get("{$directory}/0000000000000001.csv")))->toBe('Acme,Ada');
});

it('lists, creates and deletes the tasks and notes of a person, and links or unlinks none', function (string $entity, string $model, string $relation): void {
    $person = People::factory()->for($this->workspace)->create();
    [$linked, $loose] = $model::factory()->for($this->workspace)->count(2)->create()->all();
    $person->{$relation}()->attach($linked);
    $change = fn (string $change, string $id): TestResponse => $this->postJson("{$this->url}/{$person->id}/related/{$entity}/{$change}", ['ids' => [$id]]);
    $ids = fn (): array => $person->{$relation}()->pluck("{$relation}.id")->all();

    $table = collect($this->get("{$this->url}/{$person->id}")->inertiaProps('tabs'))->firstWhere('table.entity', $entity)['table'];
    expect($table['can'])->toBe(['create' => true, 'attach' => false, 'detach' => false, 'detachSelected' => false, 'deleteSelected' => true]);
    $this->getJson("{$this->url}/{$person->id}/related/{$entity}")->assertOk()->assertJsonPath('data.*.id', [$linked->id]);

    $change('attach', $loose->id)->assertNotFound();
    $change('detach', $linked->id)->assertNotFound();
    expect($ids())->toBe([$linked->id]);

    $change('delete', $linked->id)->assertOk();
    expect($ids())->toBe([]);
})->with([
    'task' => ['task', Task::class, 'tasks'],
    'note' => ['note', Note::class, 'notes'],
]);

it('drafts one email to the ticked people', function (): void {
    Feature::define(EmailIntegration::class, true);
    ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->user->id]));
    [$priya, $silent] = People::factory()->for($this->workspace)->count(2)->create()->all();
    resolve(CurrentWorkspace::class)->within($this->workspace, fn (): bool => $priya->update(['custom_attributes' => ['emails' => ['priya@example.com']]]));

    $this->postJson("{$this->url}/mass-send", ['ids' => [$priya->id, $silent->id]])->assertOk()
        ->assertJsonCount(1, 'draft.recipients')
        ->assertJsonPath('draft.recipients.0.email', 'priya@example.com');
});

it('restores the free people and names the one whose email another person now holds', function (): void {
    $holding = function (string $name, string $email, bool $deleted): People {
        $person = People::factory()->for($this->workspace)->create(['name' => $name]);
        resolve(CurrentWorkspace::class)->within($this->workspace, fn (): bool => $person->update(['custom_attributes' => ['emails' => [$email]]]));

        return $deleted ? tap($person)->delete() : $person;
    };
    $free = $holding('Ada Lovelace', 'ada@example.test', true);
    $blocked = $holding('Grace Hopper', 'grace@navy.mil', true);
    $holding('Grace Returns', 'grace@navy.mil', false);

    $this->postJson("{$this->url}/records/restore", ['ids' => [$free->id, $blocked->id]])->assertOk()
        ->assertJsonPath('status', 'warning')
        ->assertJsonPath('title', "1 record wasn't restored")
        ->assertJsonPath('body', 'Grace Hopper: grace@navy.mil in Emails now belongs to Grace Returns.');

    expect($free->fresh()->trashed())->toBeFalse()
        ->and($blocked->fresh()->trashed())->toBeTrue();
});
