<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Filament\Resources\PeopleResource;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Frame\Support\ReactAddresses;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Relaticle\ImportWizard\Actions\ChangeColumnFormat;
use Relaticle\ImportWizard\Actions\ChangeImportValue;
use Relaticle\ImportWizard\Actions\DeleteImport;
use Relaticle\ImportWizard\Actions\FinishImportReview;
use Relaticle\ImportWizard\Actions\LoadImportFile;
use Relaticle\ImportWizard\Actions\MoveImportToStep;
use Relaticle\ImportWizard\Actions\OpenImportReview;
use Relaticle\ImportWizard\Actions\RetryImportValidation;
use Relaticle\ImportWizard\Actions\SaveColumnMappings;
use Relaticle\ImportWizard\Actions\StartImport;
use Relaticle\ImportWizard\Attributes\OpenedImport;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Http\Controllers\ImportController;
use Relaticle\ImportWizard\Http\Controllers\ImportFileController;
use Relaticle\ImportWizard\Http\Controllers\ImportFormatController;
use Relaticle\ImportWizard\Http\Controllers\ImportMappingController;
use Relaticle\ImportWizard\Http\Controllers\ImportPreviewController;
use Relaticle\ImportWizard\Http\Controllers\ImportReviewController;
use Relaticle\ImportWizard\Http\Controllers\ImportRunController;
use Relaticle\ImportWizard\Http\Controllers\ImportStepController;
use Relaticle\ImportWizard\Http\Controllers\ImportValidationController;
use Relaticle\ImportWizard\Http\Controllers\ImportValueController;
use Relaticle\ImportWizard\Livewire\ImportWizard;
use Relaticle\ImportWizard\Models\FailedImportRow;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Store\ImportStore;

mutates(
    ImportController::class, ImportFileController::class, ImportFormatController::class, ImportMappingController::class, ImportPreviewController::class,
    ImportReviewController::class, ImportRunController::class, ImportStepController::class, ImportValidationController::class, ImportValueController::class,
    ChangeColumnFormat::class, ChangeImportValue::class, DeleteImport::class, FinishImportReview::class, LoadImportFile::class, MoveImportToStep::class,
    OpenImportReview::class, RetryImportValidation::class, SaveColumnMappings::class, StartImport::class, OpenedImport::class, ReactAddresses::class,
);

beforeEach(function (): void {
    $this->elsewhere = User::factory()->withWorkspace()->create()->currentWorkspace;
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->actingAs($this->user);
    Filament::setCurrentPanel('app');

    $this->home = "/app/{$this->workspace->slug}";
    $this->frame = "{$this->home}/frame/imports";
    $this->file = fn (string $content, string $name = 'people.csv'): UploadedFile => UploadedFile::fake()->createWithContent($name, $content);
    $this->upload = fn (string $content, string $records = 'people'): Import => Import::query()->findOrFail(
        $this->postJson("{$this->frame}/{$records}", ['file' => ($this->file)($content)])->assertCreated()->json('id'),
    );
    $this->map = fn (Import $import, array $columns): TestResponse => $this->put("{$this->frame}/{$import->id}/mapping", ['columns' => $columns]);
    $this->asked = fn (string $column, array $more = []): array => ['column' => $column, 'filter' => 'all', 'search' => '', 'sort' => 'raw_value', 'direction' => 'asc', 'page' => 1, ...$more];
    $this->review = fn (Import $import, string $column, array $more = []): TestResponse => $this->getJson("{$this->frame}/{$import->id}/review?".http_build_query(($this->asked)($column, $more)));
    $this->change = fn (Import $import, string $column, array $change): TestResponse => $this->putJson("{$this->frame}/{$import->id}/value", ($this->asked)($column, $change));
    $this->checked = function (string $content, array $columns, string $records = 'people'): Import {
        $import = ($this->upload)($content, $records);
        ($this->map)($import, array_map(fn (string $source, string $target): array => ['source' => $source, 'target' => $target], array_keys($columns), $columns))->assertRedirect();
        ($this->review)($import, array_key_first($columns))->assertOk();

        return $import->refresh();
    };
    $this->props = function (string $url): array {
        $this->get($url)->assertInertia(function (AssertableInertia $page): void {
            $page->component('Imports/Wizard');
            $this->shown = $page->toArray()['props'];
        });

        return $this->shown;
    };
    $this->values = fn (TestResponse $answer): array => array_column($answer->assertOk()->json('rows.data'), 'value', 'raw');
    $this->existing = fn (Workspace $workspace, ImportStatus $status, array $attributes = []): Import => Import::factory()
        ->recycle($this->user)
        ->create(['workspace_id' => $workspace->getKey(), 'status' => $status, 'headers' => ['Name'], 'column_mappings' => [ColumnData::toField('Name', 'name')->toArray()], ...$attributes]);
});

afterEach(function (): void {
    Import::query()->pluck('id')->each(ImportStore::delete(...));
});

it('brings the rows of a file in as records, with the changes of the review', function (): void {
    $known = People::factory()->for($this->workspace)->create(['name' => 'Old name', 'custom_attributes' => ['emails' => ['ada@acme.test']]]);
    $page = "{$this->home}/people/import";

    expect(($this->props)($page))->toMatchArray(['step' => 'upload', 'importId' => null]);

    $answer = $this->postJson("{$this->frame}/people", ['file' => ($this->file)("Full Name,Email,Employer\nAda,ada@acme.test,Acme\nBob,bob@acme.test,Acme\nCyd,not an address,\n")])->assertCreated();
    $answer->assertJson(['name' => 'people.csv', 'columnCount' => 3, 'rowCount' => '3', 'columns' => ['Full Name', 'Email', 'Employer'], 'more' => null]);
    $import = Import::query()->findOrFail($answer->json('id'));
    $address = "{$page}?import={$import->id}";
    expect($answer->json('url'))->toEndWith($address);

    $mapping = ($this->props)($address);
    expect($mapping['step'])->toBe('mapping')
        ->and($mapping['mapping']['columns'][0])->toBe(['name' => 'Full Name', 'samples' => ['Ada', 'Bob', 'Cyd']])
        ->and(array_column($mapping['mapping']['mapping'], 'target', 'source'))->toMatchArray(['Full Name' => 'name', 'Email' => 'custom_attributes_emails']);

    ($this->map)($import, [
        ['source' => 'Full Name', 'target' => 'name'],
        ['source' => 'Email', 'target' => 'custom_attributes_emails'],
        ['source' => 'Employer', 'target' => 'name', 'entityLink' => 'company'],
    ])->assertRedirectContains($address);

    expect(($this->props)($address)['step'])->toBe('review')
        ->and($review = ($this->review)($import, 'Full Name')->json())->toMatchArray(['isRunning' => false, 'canContinue' => true, 'failure' => null])
        ->and(array_column($review['columns'], 'hasProblem', 'source'))->toBe(['Full Name' => false, 'Email' => true, 'Employer' => false]);

    ($this->change)($import, 'Full Name', ['change' => 'correct', 'raw' => 'Bob', 'value' => 'Robert'])->assertJsonPath('counts.modified', 1);
    ($this->change)($import, 'Email', ['change' => 'skip', 'raw' => 'not an address'])->assertJsonPath('columns.1.hasProblem', false);
    $this->put("{$this->frame}/{$import->id}/step", ['step' => 'previewing'])->assertRedirectContains($address);

    $preview = ($this->props)($address)['preview'];
    expect($preview)->toMatchArray(['run' => null, 'matching' => 'done', 'warnings' => [], 'totals' => ['create' => '2', 'other' => '1']])
        ->and(array_column($preview['rows'], 'action'))->toBe(['update', 'create', 'create'])
        ->and($preview['rows'][1]['cells'][0]['text'])->toBe('Robert');

    $this->getJson("{$this->frame}/{$import->id}/preview?link=company&page=1")
        ->assertJson(['rows' => null, 'totals' => ['create' => '1', 'other' => '0'], 'records' => [['action' => 'create', 'name' => 'Acme']]]);

    $this->postJson("{$this->frame}/{$import->id}/run")->assertOk();
    $this->getJson("{$this->frame}/{$import->id}/run")->assertJson(['run' => ['status' => 'completed', 'created' => '2', 'updated' => '1', 'failed' => '0', 'failedRowsUrl' => null]]);

    $acme = Company::query()->whereBelongsTo($this->workspace)->sole();
    expect(People::query()->whereBelongsTo($this->workspace)->orderBy('name')->pluck('company_id', 'name')->all())->toBe(['Ada' => $acme->id, 'Cyd' => null, 'Robert' => $acme->id])
        ->and($known->refresh()->name)->toBe('Ada')
        ->and(($this->props)($address))->toMatchArray(['step' => 'preview']);
});

it('says what is wrong with a file and keeps nothing of it', function (Closure $file, string $problem): void {
    config()->set('import-wizard.max_rows', 2);
    config()->set('import-wizard.max_file_size', 2048);

    $this->postJson("{$this->frame}/people", ['file' => $file()])->assertUnprocessable()->assertJsonPath('errors.file.0', $problem);

    expect(Import::query()->count())->toBe(0);
})->with([
    'another type' => [fn (): UploadedFile => UploadedFile::fake()->createWithContent('people.xlsx', 'Name'), 'Only .csv files are supported. Export your spreadsheet as CSV and upload it again.'],
    'a picture with the name of a CSV' => [fn (): UploadedFile => UploadedFile::fake()->createWithContent('people.csv', "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01"), 'Only .csv files are supported. Export your spreadsheet as CSV and upload it again.'],
    'too large' => [fn (): UploadedFile => UploadedFile::fake()->createWithContent('people.csv', "Name\n".str_repeat('a', 4096)), 'This file is larger than 2 KB. Split it into smaller files and upload them one by one.'],
    'too many rows' => [fn (): UploadedFile => UploadedFile::fake()->createWithContent('people.csv', "Name\nAda\nBob\nCyd\n"), 'Maximum 2 rows allowed.'],
    'two columns with one name' => [fn (): UploadedFile => UploadedFile::fake()->createWithContent('people.csv', "Name,Name\nAda,Bob\n"), 'Duplicate column names found.'],
    'nothing arrived' => [fn (): ?UploadedFile => null, 'The file did not arrive. Check your connection and upload it again.'],
]);

it('refuses a mapping that the file or the record does not have', function (array $columns): void {
    $import = ($this->upload)("Name,Email\nAda,ada@acme.test\n");

    $this->putJson("{$this->frame}/{$import->id}/mapping", ['columns' => $columns])->assertUnprocessable();

    expect($import->refresh())->status->toBe(ImportStatus::Mapping)->column_mappings->toBeNull();
})->with([
    'a column of another file' => [[['source' => 'Phone', 'target' => 'name']]],
    'an unknown attribute' => [[['source' => 'Name', 'target' => 'name'], ['source' => 'Email', 'target' => 'workspace_id']]],
    'an attribute that does not find the linked record' => [[['source' => 'Name', 'target' => 'name'], ['source' => 'Email', 'target' => 'custom_attributes_emails', 'entityLink' => 'company']]],
    'one column twice' => [[['source' => 'Name', 'target' => 'name'], ['source' => 'Name', 'target' => 'custom_attributes_emails']]],
    'no name' => [[['source' => 'Email', 'target' => 'custom_attributes_emails']]],
]);

it('changes a value exactly as the file holds it', function (string $raw): void {
    $import = ($this->checked)("Name,Email\n\"{$raw}\",a@acme.test\nJane,b@acme.test\n", ['Name' => 'name']);

    $answer = ($this->change)($import, 'Name', ['change' => 'correct', 'raw' => $raw, 'value' => ' Ada ']);

    expect(($this->values)($answer))->toEqualCanonicalizing([$raw => ' Ada ', 'Jane' => 'Jane']);
})->with(['with spaces around it' => ' Jane ', 'empty' => '']);

it('takes a correction back, and a skipped value too', function (): void {
    $import = ($this->checked)("Name\nJane\nAda\n", ['Name' => 'name']);
    $counts = fn (array $change): array => ($this->change)($import, 'Name', ['raw' => 'Jane', ...$change])->assertOk()->json('counts');

    expect($counts(['change' => 'correct', 'value' => 'Joan']))->toMatchArray(['modified' => 1, 'skipped' => 0])
        ->and($counts(['change' => 'undo']))->toMatchArray(['modified' => 0, 'skipped' => 0])
        ->and($counts(['change' => 'skip']))->toMatchArray(['modified' => 0, 'skipped' => 1])
        ->and($counts(['change' => 'restore']))->toMatchArray(['modified' => 0, 'skipped' => 0]);
});

it('shows the values a member searches, filters and sorts', function (): void {
    $import = ($this->checked)("Name,Email\nAda,ada@acme.test\nBob,bob\nBen,ben\nAda,cyd\n", ['Name' => 'name', 'Email' => 'custom_attributes_emails']);
    $values = fn (string $column, array $more): array => array_keys(($this->values)(($this->review)($import, $column, $more)));

    expect($values('Email', ['filter' => 'needs_review', 'direction' => 'desc']))->toBe(['cyd', 'bob', 'ben'])
        ->and($values('Email', ['filter' => 'needs_review', 'search' => 'be']))->toBe(['ben'])
        ->and($values('Name', ['sort' => 'count', 'direction' => 'desc'])[0])->toBe('Ada')
        ->and($values('Name', ['page' => 9]))->toBe(['Ada', 'Ben', 'Bob']);

    ($this->review)($import, 'Phone')->assertConflict();
});

it('reads the dates of a column in the format a member picks', function (): void {
    $import = ($this->checked)("Deal,Closes\nPilot,03/04/2027\n", ['Deal' => 'name', 'Closes' => 'custom_attributes_close_date'], 'opportunities');
    $format = fn (string $format): TestResponse => $this->putJson("{$this->frame}/{$import->id}/format", ($this->asked)('Closes', ['format' => $format]));

    ($this->review)($import, 'Closes')->assertJsonPath('columns.1.hasProblem', true)->assertJsonPath('rows.data.0.picker', '');
    $format('european')->assertJsonPath('rows', null)->assertJsonPath('isRunning', true);
    ($this->review)($import, 'Closes')->assertJsonPath('columns.1.hasProblem', false)->assertJsonPath('rows.data.0.picker', '2027-04-03');
    $format('american')->assertOk();
    ($this->review)($import, 'Closes')->assertJsonPath('selected.format.value', 'american')->assertJsonPath('rows.data.0.picker', '2027-03-04');
    $format('comma')->assertUnprocessable();

    $this->put("{$this->frame}/{$import->id}/step", ['step' => 'previewing']);
    $this->postJson("{$this->frame}/{$import->id}/run")->assertOk();
    expect(Opportunity::query()->sole()->getCustomAttributeValue(Opportunity::query()->sole()->customAttributes()->where('code', 'close_date')->sole())->format('Y-m-d'))->toBe('2027-03-04');
});

it('runs the checks again that broke, and does not go on before', function (): void {
    $import = ($this->checked)("Name\nAda\n", ['Name' => 'name']);
    $key = "import-{$import->id}-validation";
    Cache::put($key, [...Cache::get($key), 'batch_ids' => ['Name' => 'gone']]);

    $review = ($this->props)("{$this->home}/people/import?import={$import->id}")['review'];
    $this->put("{$this->frame}/{$import->id}/step", ['step' => 'previewing']);

    expect($review)->toMatchArray(['isRunning' => false, 'canContinue' => false, 'failure' => 'Validation failed. Retry before continuing.'])
        ->and($import->refresh()->status)->toBe(ImportStatus::Reviewing);
    $this->postJson("{$this->frame}/{$import->id}/validation", ($this->asked)('Name'))->assertJson(['isRunning' => true, 'failure' => null]);
    ($this->review)($import, 'Name')->assertJson(['canContinue' => true, 'failure' => null]);
});

it('goes back a step, never past the mapping, and starts over with another file', function (): void {
    $import = ($this->upload)("Name\nAda\n");
    $step = fn (string $step): TestResponse => $this->putJson("{$this->frame}/{$import->id}/step", ['step' => $step]);
    $shown = fn (): string => ($this->props)("{$this->home}/people/import?import={$import->id}")['step'];

    $step('reviewing')->assertUnprocessable();
    ($this->map)($import, [['source' => 'Name', 'target' => 'name']]);
    expect($shown())->toBe('review');
    $step('previewing')->assertRedirect();
    expect($shown())->toBe('preview');
    $step('reviewing')->assertRedirect();
    expect($shown())->toBe('review');
    $step('mapping')->assertRedirect();
    expect($shown())->toBe('mapping');
    $step('completed')->assertUnprocessable();

    $this->delete("{$this->frame}/{$import->id}")->assertRedirect("{$this->home}/people/import");
    expect(Import::query()->count())->toBe(0)
        ->and($shown())->toBe('upload');
});

it('changes nothing of an import that was started in another tab', function (ImportStatus $status): void {
    $import = ($this->checked)("Name\nAda\n", ['Name' => 'name']);
    $import->update(['status' => $status, 'created_rows' => 1]);
    $before = $import->refresh()->attributesToArray();

    ($this->change)($import, 'Name', ['change' => 'skip', 'raw' => 'Ada'])->assertConflict();
    $this->postJson("{$this->frame}/{$import->id}/validation", ($this->asked)('Name'))->assertConflict();
    ($this->review)($import, 'Name')->assertConflict();
    ($this->map)($import, [['source' => 'Name', 'target' => 'name', 'dateFormat' => 'european']])->assertRedirect();
    $this->put("{$this->frame}/{$import->id}/step", ['step' => 'mapping'])->assertRedirect();
    $this->delete("{$this->frame}/{$import->id}")->assertRedirectContains("import={$import->id}");
    $this->postJson("{$this->frame}/{$import->id}/run")->assertJsonPath('run.status', $status->value);

    expect($import->refresh()->attributesToArray())->toBe($before)
        ->and(ImportStore::forRead($import->id)->query()->sole()->skipped)->toBeNull()
        ->and(People::query()->count())->toBe(0);
})->with(['running' => ImportStatus::Importing, 'done' => ImportStatus::Completed, 'failed' => ImportStatus::Failed]);

it('says that an import failed, and offers the rows that did', function (): void {
    $import = ($this->checked)("Name\nAda\nBob\n", ['Name' => 'name']);
    $import->update(['status' => ImportStatus::Failed, 'created_rows' => 1, 'failed_rows' => 1]);
    FailedImportRow::query()->create(['import_id' => $import->id, 'workspace_id' => $this->workspace->getKey(), 'data' => ['Name' => 'Bob'], 'validation_error' => 'Too short']);

    $run = ($this->props)("{$this->home}/people/import?import={$import->id}")['preview']['run'];

    expect($run)->toMatchArray(['status' => 'failed', 'created' => '1', 'failed' => '1', 'continueUrl' => null])
        ->and($this->get($run['failedRowsUrl'])->streamedContent())->toContain('Bob,"Too short"');
});

it('keeps a member who may not import out', function (string $method, string $path, array $body = []): void {
    $import = ($this->existing)($this->workspace, ImportStatus::Mapping);
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);

    $this->actingAs($viewer)->json($method, $this->home.str_replace('{import}', $import->id, $path), [...($this->asked)('Name'), ...$body, ...($path === '/frame/imports/people' ? ['file' => ($this->file)("Name\nAda\n")] : [])])->assertForbidden();

    expect($import->refresh()->status)->toBe(ImportStatus::Mapping);
})->with($addresses = [
    'the page' => ['GET', '/people/import'],
    'a new file' => ['POST', '/frame/imports/people'],
    'throwing it away' => ['DELETE', '/frame/imports/{import}'],
    'a step' => ['PUT', '/frame/imports/{import}/step', ['step' => 'mapping']],
    'the mapping' => ['PUT', '/frame/imports/{import}/mapping', ['columns' => [['source' => 'Name', 'target' => 'name']]]],
    'the review' => ['GET', '/frame/imports/{import}/review?column=Name&filter=all&sort=count&direction=asc&page=1'],
    'a value' => ['PUT', '/frame/imports/{import}/value', ['change' => 'skip', 'raw' => 'Ada']],
    'a format' => ['PUT', '/frame/imports/{import}/format', ['format' => 'european']],
    'the checks' => ['POST', '/frame/imports/{import}/validation'],
    'the preview' => ['GET', '/frame/imports/{import}/preview'],
    'the start' => ['POST', '/frame/imports/{import}/run'],
    'the progress' => ['GET', '/frame/imports/{import}/run'],
    'the end of a dead one' => ['POST', '/frame/imports/{import}/failure'],
]);

it('does not find the import of another workspace', function (string $method, string $path, array $body = []): void {
    $foreign = ($this->existing)($this->elsewhere, ImportStatus::Mapping);

    $this->json($method, $this->home.str_replace('{import}', $foreign->id, $path), [...($this->asked)('Name'), ...$body])->assertNotFound();

    expect($foreign->refresh()->status)->toBe(ImportStatus::Mapping)
        ->and(($this->props)("{$this->home}/people/import?import={$foreign->id}"))->toMatchArray(['step' => 'upload', 'importId' => null]);
})->with(array_filter($addresses, fn (array $address): bool => str_contains($address[1], '{import}')));

it('asks for a new file when the import is of another record type or its rows are gone', function (): void {
    $people = ($this->upload)("Name\nAda\n");
    $cleaned = ($this->existing)($this->workspace, ImportStatus::Mapping, ['entity_type' => ImportEntityType::Company]);

    expect(($this->props)("{$this->home}/companies/import?import={$people->id}")['step'])->toBe('upload')
        ->and(($this->props)("{$this->home}/companies/import?import={$cleaned->id}")['step'])->toBe('upload');
});

it('opens on the old page and on React', function (): void {
    $import = ($this->upload)("Given name\nAda\n");
    $address = PeopleResource::getUrl('index', tenant: $this->workspace)."/import?import={$import->id}";
    config()->set('relaticle.features.react_pages', []);
    Feature::flushCache();

    $this->get($address)->assertOk()->assertSeeLivewire(ImportWizard::class)->assertSee('Given name');

    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    Feature::flushCache();
    expect(($this->props)($address)['mapping']['columns'][0]['name'])->toBe('Given name');
});

it('visits the import of each record type without a new document', function (string $records): void {
    $this->get("{$this->home}/{$records}/import")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Imports/Wizard')
        ->where('type', $records)
        ->where('frame.reactPages', fn (Collection $patterns): bool => $patterns->contains(fn (string $pattern): bool => preg_match("~{$pattern}~", "{$this->home}/{$records}/import") === 1)));
})->with(['companies', 'people', 'opportunities', 'tasks', 'notes']);
