<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\People;
use App\Models\User;
use Illuminate\Bus\PendingBatch;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Relaticle\ImportWizard\Actions\ChangeImportValue;
use Relaticle\ImportWizard\Actions\FinishImportReview;
use Relaticle\ImportWizard\Actions\OpenImportReview;
use Relaticle\ImportWizard\Actions\RetryImportValidation;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Data\ValidationState;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Exceptions\ImportStoreException;
use Relaticle\ImportWizard\Http\Controllers\ImportReviewController;
use Relaticle\ImportWizard\Http\Controllers\ImportValidationController;
use Relaticle\ImportWizard\Http\Controllers\ImportValueController;
use Relaticle\ImportWizard\Http\ViewModels\ImportReviewViewModel;
use Relaticle\ImportWizard\Http\ViewModels\ReviewValueViewModel;
use Relaticle\ImportWizard\Jobs\ResolveMatchesJob;
use Relaticle\ImportWizard\Jobs\ValidateColumnJob;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Store\ImportStore;
use Relaticle\ImportWizard\Support\ColumnValidation;

mutates(
    ImportReviewController::class, ImportValueController::class, ImportValidationController::class, ImportReviewViewModel::class, ReviewValueViewModel::class,
    OpenImportReview::class, ChangeImportValue::class, FinishImportReview::class, RetryImportValidation::class, ColumnValidation::class, ValidateColumnJob::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);

    $this->import = Import::factory()->recycle($this->user)->create([
        'workspace_id' => $this->workspace->getKey(),
        'entity_type' => ImportEntityType::People,
        'status' => ImportStatus::Reviewing,
        'total_rows' => 2,
        'headers' => ['Name', 'Emails'],
        'column_mappings' => [ColumnData::toField('Name', 'name')->toArray(), ColumnData::toField('Emails', 'custom_attributes_emails')->toArray()],
    ]);
    $this->store = ImportStore::create($this->import->id);
    $this->store->query()->insert([
        ['row_number' => 2, 'raw_data' => json_encode(['Name' => 'John', 'Emails' => 'john@test.com'])],
        ['row_number' => 3, 'raw_data' => json_encode(['Name' => 'Jane', 'Emails' => 'jane@test.com, admin@test.com'])],
    ]);

    $this->home = "/app/{$this->workspace->slug}";
    $this->base = "{$this->home}/frame/imports/{$this->import->id}";
    $this->asked = fn (string $column, array $more = []): array => ['column' => $column, 'filter' => 'all', 'search' => '', 'sort' => 'raw_value', 'direction' => 'asc', 'page' => 1, ...$more];
    $this->review = fn (string $column = 'Name', array $more = []): TestResponse => $this->getJson("{$this->base}/review?".http_build_query(($this->asked)($column, $more)));
    $this->change = fn (string $column, array $change): TestResponse => $this->putJson("{$this->base}/value", ($this->asked)($column, $change));
    $this->retry = fn (string $column = 'Name'): TestResponse => $this->postJson("{$this->base}/validation", ($this->asked)($column));
    $this->toPreview = function (): ImportStatus {
        $this->put("{$this->base}/step", ['step' => 'previewing'])->assertRedirect();

        return $this->import->refresh()->status;
    };
    $this->row = fn (int $number): object => ImportStore::forRead($this->import->id)->query()->where('row_number', $number)->firstOrFail();
    $this->mapped = function (array $headers, array $columns, array $rows, ImportEntityType $type = ImportEntityType::People): void {
        $this->import->update(['entity_type' => $type, 'headers' => $headers, 'total_rows' => count($rows), 'column_mappings' => array_map(fn (ColumnData $column): array => $column->toArray(), $columns)]);
        $this->store->query()->delete();
        foreach ($rows as $index => $row) {
            $this->store->query()->insert(['row_number' => $index + 2, 'raw_data' => json_encode($row)]);
        }
    };
    $this->linked = function (string $companyId): void {
        ($this->mapped)(['Name', 'Company'], [ColumnData::toField('Name', 'name'), ColumnData::toEntityLink('Company', 'id', 'company')], [
            ['Name' => 'Maya Chen', 'Company' => $companyId],
            ['Name' => 'Leo Grant', 'Company' => $this->control->id],
        ]);
        ($this->review)('Company')->assertOk();
    };
    $this->locked = function (): void {
        config()->set('import-wizard.store.lock.wait.web', 0);
        $this->held = Cache::lock(importStoreLockName($this->import->id), 150);
        $this->held->get();
    };
});

afterEach(function (): void {
    ImportStore::delete($this->import->id);
});

it('keeps company links right through the changes of the review', function (string $scenario, string $expected): void {
    $original = Company::factory()->for($this->workspace)->create(['name' => 'Northline Studio']);
    $this->control = Company::factory()->for($this->workspace)->create(['name' => 'Cedar Labs']);
    $replacement = Company::factory()->for($this->workspace)->create(['name' => 'Harbor Works']);
    $raw = $scenario === 'invalid reference' ? 'missing-company' : (string) $original->id;
    ($this->linked)($raw);

    ($this->change)('Company', ['change' => 'correct', 'raw' => $raw, 'value' => (string) $replacement->id])->assertOk();
    match ($scenario) {
        'undo' => ($this->change)('Company', ['change' => 'undo', 'raw' => $raw])->assertOk(),
        'skip' => ($this->change)('Company', ['change' => 'skip', 'raw' => $raw])->assertOk(),
        'unskip' => [($this->change)('Company', ['change' => 'skip', 'raw' => $raw])->assertOk(), ($this->change)('Company', ['change' => 'restore', 'raw' => $raw])->assertOk()],
        'revalidation' => [Cache::forget("import-{$this->import->id}-validation"), ($this->review)('Company')->assertOk()],
        default => null,
    };

    expect(($this->toPreview)())->toBe(ImportStatus::Previewing);

    $expectedId = ['Harbor Works' => (string) $replacement->id, 'Northline Studio' => (string) $original->id, 'none' => null][$expected];
    $row = ($this->row)(2);
    expect($row->relationships?->count() ?? 0)->toBe($expectedId === null ? 0 : 1)
        ->and($row->relationships?->first()?->id)->toBe($expectedId);

    $this->postJson("{$this->base}/run")->assertOk();

    expect(People::query()->where('name', 'Maya Chen')->sole()->company_id)->toBe($expectedId)
        ->and(People::query()->where('name', 'Leo Grant')->sole()->company_id)->toBe((string) $this->control->id)
        ->and($this->import->refresh()->failed_rows)->toBe(0);
})->with([
    'correct invalid reference' => ['invalid reference', 'Harbor Works'],
    'replace valid reference' => ['replacement', 'Harbor Works'],
    'undo correction' => ['undo', 'Northline Studio'],
    'skip corrected reference' => ['skip', 'none'],
    'restore skipped reference' => ['unskip', 'Northline Studio'],
    'revalidate corrected reference' => ['revalidation', 'Harbor Works'],
]);

it('keeps finding a company by its id when the name column of the link is corrected', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Northline Studio']);
    ($this->mapped)(
        ['Name', 'Company ID', 'Company Name'],
        [ColumnData::toField('Name', 'name'), ColumnData::toEntityLink('Company ID', 'id', 'company'), ColumnData::toEntityLink('Company Name', 'name', 'company')],
        [['Name' => 'Maya Chen', 'Company ID' => $company->id, 'Company Name' => 'Northline']],
    );

    ($this->review)('Company Name')->assertOk();
    ($this->change)('Company Name', ['change' => 'correct', 'raw' => 'Northline', 'value' => 'Northline Studio'])->assertOk();
    ($this->toPreview)();
    $this->postJson("{$this->base}/run")->assertOk();

    expect(People::query()->where('name', 'Maya Chen')->sole()->company_id)->toBe((string) $company->id)
        ->and(Company::query()->whereBelongsTo($this->workspace)->count())->toBe(1);
});

it('holds the preview after the check of a corrected link broke, until the check runs again', function (): void {
    $original = Company::factory()->for($this->workspace)->create();
    $this->control = Company::factory()->for($this->workspace)->create();
    ($this->linked)('missing-company');
    Queue::fake();
    $batch = fn (): string => Cache::get("import-{$this->import->id}-validation")['batch_ids']['Company'];

    ($this->change)('Company', ['change' => 'correct', 'raw' => 'missing-company', 'value' => (string) $original->id])->assertOk();
    Bus::findBatch($batch())->recordFailedJob('failed-validation', new RuntimeException('Validation worker failed'));

    expect(($this->toPreview)())->toBe(ImportStatus::Reviewing);
    ($this->review)('Company')->assertJson(['canContinue' => false, 'failure' => 'Validation failed. Retry before continuing.']);

    ($this->retry)('Company')->assertJsonPath('failure', null);
    new ValidateColumnJob($this->import->id, $this->import->getColumnMapping('Company'))->withBatchId($batch())->handle();
    Bus::findBatch($batch())->recordSuccessfulJob('retried-validation');

    expect(($this->toPreview)())->toBe(ImportStatus::Previewing)
        ->and(($this->row)(2)->relationships->first()->id)->toBe((string) $original->id)
        ->and(array_column(array_column($this->getJson("{$this->base}/preview")->json('rows'), 'cells')[0], 'title'))->toBe(['Maya Chen', (string) $original->id]);
});

it('cancels the check of a link that a second correction makes useless', function (): void {
    $original = Company::factory()->for($this->workspace)->create();
    $this->control = Company::factory()->for($this->workspace)->create();
    Queue::fake();
    ($this->linked)('missing-company');
    $batch = fn (): string => Cache::get("import-{$this->import->id}-validation")['batch_ids']['Company'];

    ($this->change)('Company', ['change' => 'correct', 'raw' => 'missing-company', 'value' => (string) $original->id])->assertOk();
    $superseded = $batch();
    ($this->change)('Company', ['change' => 'correct', 'raw' => 'missing-company', 'value' => (string) $this->control->id])->assertOk();

    expect(Bus::findBatch($superseded)->cancelled())->toBeTrue()
        ->and($batch())->not->toBe($superseded)
        ->and(Bus::findBatch($batch())->cancelled())->toBeFalse();
});

it('holds the preview after the lookup of the records broke, until it runs again', function (): void {
    ($this->review)()->assertOk();
    $key = "import-{$this->import->id}-validation";
    Cache::put($key, [...Cache::get($key), 'batch_ids' => [ValidationState::MATCHES => 'gone']]);

    ($this->review)()->assertJson(['canContinue' => false, 'failure' => 'Validation failed. Retry before continuing.']);
    expect(($this->toPreview)())->toBe(ImportStatus::Reviewing);

    ($this->retry)()->assertJsonPath('failure', null);
    ($this->review)()->assertJson(['canContinue' => true, 'failure' => null]);
    expect(($this->toPreview)())->toBe(ImportStatus::Previewing);
});

it('opens the review on the first mapped column', function (): void {
    $this->get("{$this->home}/people/import?import={$this->import->id}")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Imports/Wizard')
        ->where('step', 'review')
        ->where('review.selected.source', 'Name')
        ->where('review.columns', fn (iterable $columns): bool => collect($columns)->pluck('source')->all() === ['Name', 'Emails']));
});

it('keeps a correction that is no valid value, and says what is wrong with each item of a list', function (string $value, array $wrong): void {
    ($this->review)('Emails')->assertOk();
    $answer = ($this->change)('Emails', ['change' => 'correct', 'raw' => 'john@test.com', 'value' => $value])->assertOk();
    $shown = collect($answer->json('rows.data'))->firstWhere('raw', 'john@test.com');

    expect(array_keys((array) $shown['itemErrors']))->toBe($wrong)
        ->and($shown['value'])->toBe($value)
        ->and($answer->json('columns.1.hasProblem'))->toBe($wrong !== [])
        ->and(($this->row)(2)->corrections->get('Emails'))->toBe($value)
        ->and(($this->row)(2)->validation?->get('Emails'))->{$wrong === [] ? 'toBeNull' : 'not'}->toBeNull();
})->with([
    'one wrong address' => ['not-an-email', ['not-an-email']],
    'one wrong of two' => ['valid@test.com, not-an-email', ['not-an-email']],
    'two right ones' => ['valid@test.com, another@test.com', []],
]);

it('names the column in a format error instead of the word value', function (string $locale): void {
    $this->user->forceFill(['locale' => $locale])->save();
    ($this->review)('Emails')->assertOk();

    $answer = ($this->change)('Emails', ['change' => 'correct', 'raw' => 'john@test.com', 'value' => 'valid@test.com, not-an-email'])->assertOk();
    $error = ((array) collect($answer->json('rows.data'))->firstWhere('raw', 'john@test.com')['itemErrors'])['not-an-email'];

    expect(mb_strtolower($error))->toContain(mb_strtolower($answer->json('columns.1.label')))
        ->and($error)->not->toContain('alue');
})->with(['en', 'de', 'es', 'fr']);

it('counts the unique values of a column with the right plural in each language', function (string $locale, int $rows, string $expected): void {
    $this->store->query()->where('row_number', '>', $rows + 1)->delete();
    $this->user->forceFill(['locale' => $locale])->save();
    ($this->review)()->assertOk();

    ($this->review)()->assertJsonPath('rows.unique', $expected);
})->with([
    'de one' => ['de', 1, '1 eindeutiger Wert'],
    'de many' => ['de', 2, '2 eindeutige Werte'],
    'es one' => ['es', 1, '1 valor único'],
    'es many' => ['es', 2, '2 valores únicos'],
    'fr one' => ['fr', 1, '1 valeur unique'],
    'fr many' => ['fr', 2, '2 valeurs uniques'],
    'en one' => ['en', 1, '1 unique value'],
    'en many' => ['en', 2, '2 unique values'],
]);

it('goes on to the preview with values that are still wrong', function (): void {
    ($this->change)('Emails', ['change' => 'correct', 'raw' => 'john@test.com', 'value' => 'not-an-email'])->assertJsonPath('columns.1.hasProblem', true);

    expect(($this->toPreview)())->toBe(ImportStatus::Previewing);
});

it('does not go on to the preview while a column is still checked', function (): void {
    Bus::fake();

    ($this->review)()->assertJson(['isRunning' => true, 'canContinue' => false, 'counts' => null, 'rows' => null]);

    expect(($this->toPreview)())->toBe(ImportStatus::Reviewing);
});

it('goes on to the preview while only the lookup of the records runs, and starts no import before it ends', function (): void {
    Bus::fake();
    $matches = Bus::batch([new ResolveMatchesJob($this->import->id)])->dispatch()->id;
    Cache::put("import-{$this->import->id}-validation", ['hash' => hash('xxh128', (string) json_encode($this->import->column_mappings)), 'batch_ids' => [ValidationState::MATCHES => $matches]], now()->addHour());

    expect(($this->toPreview)())->toBe(ImportStatus::Previewing)
        ->and(Cache::get("import-{$this->import->id}-match-resolution-batch"))->toBe($matches);
    $this->getJson("{$this->base}/preview")->assertJsonPath('matching', 'running');
    $this->postJson("{$this->base}/run")->assertJsonPath('run', null);
    expect($this->import->refresh()->status)->toBe(ImportStatus::Previewing);
});

it('checks every column and looks up the records on the imports queue, once per mapping', function (): void {
    $this->store->query()->update(['relationships' => json_encode([['relationship' => 'company', 'action' => 'create', 'name' => 'Stale']])]);
    Bus::fake();

    ($this->review)()->assertOk();

    Bus::assertBatched(fn (PendingBatch $batch): bool => $batch->jobs->contains(fn (object $job): bool => $job instanceof ResolveMatchesJob) && $batch->queue() === 'imports');
    Bus::assertBatched(fn (PendingBatch $batch): bool => $batch->jobs->contains(fn (object $job): bool => $job instanceof ValidateColumnJob) && $batch->queue() === 'imports');
    expect(($this->row)(2)->relationships)->toBeNull();

    Bus::fake();
    ($this->review)('Emails')->assertOk();
    Bus::assertNothingBatched();

    $this->put("{$this->base}/mapping", ['columns' => [['source' => 'Name', 'target' => 'name']]])->assertRedirect();
    ($this->review)()->assertOk();
    Bus::assertBatched(fn (PendingBatch $batch): bool => $batch->jobs->contains(fn (object $job): bool => $job instanceof ValidateColumnJob));
});

it('says that a link finds no record, until the value is skipped', function (): void {
    ($this->mapped)(['Name', 'Account Owner Email'], [ColumnData::toField('Name', 'name'), ColumnData::toEntityLink('Account Owner Email', 'email', 'account_owner')], [
        ['Name' => 'Unassigned Test', 'Account Owner Email' => 'missing@example.invalid'],
    ], ImportEntityType::Company);
    ($this->review)('Account Owner Email')->assertOk();

    ($this->review)('Account Owner Email')->assertJsonPath('rows.data.0.error', "No Account Owner found matching 'missing@example.invalid' by Email");
    ($this->change)('Account Owner Email', ['change' => 'skip', 'raw' => 'missing@example.invalid'])->assertJsonPath('rows.data.0.error', null);
});

it('names the timezone of the member for a date and time column and for no other', function (): void {
    $this->user->forceFill(['timezone' => 'Asia/Yerevan'])->save();
    ($this->mapped)(['Title', 'Due Date (Asia/Yerevan)'], [ColumnData::toField('Title', 'title'), ColumnData::toField('Due Date (Asia/Yerevan)', 'custom_attributes_due_date')], [
        ['Title' => 'Follow up', 'Due Date (Asia/Yerevan)' => '2026-08-19 08:30:00'],
    ], ImportEntityType::Task);

    ($this->review)('Title')->assertJsonPath('selected.format', null);
    ($this->review)('Due Date (Asia/Yerevan)')->assertJsonPath('selected.format.note', __('import-wizard-new::preview.timestamp_timezone', ['timezone' => 'Asia/Yerevan']));
});

describe('on a remote store disk', function (): void {
    beforeEach(function (): void {
        $rows = $this->store->query()->get()->map(fn (object $row): array => $row->getRawOriginal())->all();
        ImportStore::delete($this->import->id);
        useRemoteImportStore();
        $store = ImportStore::create($this->import->id);
        $store->query()->insert($rows);
        $store->persist();
        $store->close();
    });

    it('saves a correction to the remote store and shows it in the same answer', function (): void {
        ($this->review)()->assertOk();

        expect(collect(($this->change)('Name', ['change' => 'correct', 'raw' => 'John', 'value' => 'Johnny'])->assertOk()->json('rows.data'))->pluck('value')->all())->toContain('Johnny')
            ->and(($this->row)(2)->corrections->get('Name'))->toBe('Johnny');
    });

    it('says the rows are busy and writes nothing while another writer holds them', function (array $change): void {
        ($this->review)()->assertOk();
        ($this->locked)();

        ($this->change)('Name', ['raw' => 'John', ...$change])->assertUnprocessable()->assertJsonPath('errors.store.0', __('import-wizard-new::store.busy'));

        $this->held->release();
        expect(($this->row)(2))->skipped->toBeNull()->corrections->toBeNull();
    })->with([
        'a skip' => [['change' => 'skip']],
        'a correction' => [['change' => 'correct', 'value' => 'Johnny']],
        'a blank correction' => [['change' => 'correct', 'value' => '']],
    ]);

    it('keeps a correction when the column is checked again after it', function (): void {
        ImportStore::withWriteLock($this->import->id, function (ImportStore $store): void {
            $store->query()->where('row_number', 2)->update(['raw_data' => json_encode(['Name' => 'John', 'Emails' => 'bad-email'])]);
            $store->query()->where('row_number', 3)->update(['raw_data' => json_encode(['Name' => 'Jane', 'Emails' => 'also-bad'])]);
        });
        Bus::fake();
        ($this->review)('Emails')->assertOk();

        ($this->change)('Emails', ['change' => 'correct', 'raw' => 'bad-email', 'value' => 'ada@example.com'])->assertOk();
        new ValidateColumnJob($this->import->id, $this->import->getColumnMapping('Emails'))->handle();

        expect(($this->row)(2))->corrections->get('Emails')->toBe('ada@example.com')->validation->toBeNull()
            ->and(($this->row)(3)->hasValidationError('Emails'))->toBeTrue();
    });

    it('holds the checks and the preview while the rows are busy, and runs them once they are free', function (): void {
        ImportStore::withWriteLock($this->import->id, function (ImportStore $store): void {
            $store->query()->where('row_number', 2)->update(['relationships' => json_encode([['relationship' => 'company', 'action' => 'create', 'name' => 'Stale']])]);
        });
        Bus::fake();
        ($this->locked)();

        ($this->review)()->assertJson(['canContinue' => false, 'failure' => __('import-wizard-new::store.busy')]);
        expect(($this->toPreview)())->toBe(ImportStatus::Reviewing);
        Bus::assertNothingBatched();
        expect(Cache::get("import-{$this->import->id}-validation"))->toBeNull()
            ->and(($this->row)(2)->relationships)->not->toBeNull();

        $this->held->release();
        ($this->retry)()->assertJsonPath('failure', null);

        Bus::assertBatched(fn (PendingBatch $batch): bool => $batch->jobs->contains(fn (object $job): bool => $job instanceof ValidateColumnJob));
        Bus::assertBatched(fn (PendingBatch $batch): bool => $batch->jobs->contains(fn (object $job): bool => $job instanceof ResolveMatchesJob));
        expect(($this->row)(2)->relationships)->toBeNull();
    });

    it('fails a change whose rows another writer took over meanwhile', function (): void {
        ($this->review)()->assertOk();
        DB::listen(function (QueryExecuted $query): void {
            if (str_contains($query->sql, 'UPDATE import_rows')) {
                Cache::lock(importStoreLockName($this->import->id))->forceRelease();
            }
        });

        $this->withoutExceptionHandling();

        expect(fn (): TestResponse => ($this->change)('Name', ['change' => 'skip', 'raw' => 'John']))->toThrow(ImportStoreException::class);
    });
});
