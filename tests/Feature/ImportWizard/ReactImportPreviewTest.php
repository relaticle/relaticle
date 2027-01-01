<?php

declare(strict_types=1);

use App\Actions\Onboarding\CreateSetupConversation;
use App\Features\SetupConversation;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\User;
use App\Onboarding\ContinueWithSetupChat;
use Illuminate\Bus\PendingBatch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Relaticle\ImportWizard\Actions\StartImport;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Data\RelationshipMatch;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Http\Controllers\ImportPreviewController;
use Relaticle\ImportWizard\Http\Controllers\ImportRunController;
use Relaticle\ImportWizard\Http\ViewModels\ImportPreviewViewModel;
use Relaticle\ImportWizard\Http\ViewModels\ImportRunViewModel;
use Relaticle\ImportWizard\Jobs\ExecuteImportJob;
use Relaticle\ImportWizard\Jobs\ValidateColumnJob;
use Relaticle\ImportWizard\Models\FailedImportRow;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Store\ImportStore;
use Relaticle\ImportWizard\Support\MatchResolver;
use Tests\Helpers\ImportExecutionFixture;

mutates(ImportPreviewController::class, ImportRunController::class, ImportPreviewViewModel::class, ImportRunViewModel::class, StartImport::class, MatchResolver::class, ContinueWithSetupChat::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);

    $this->home = "/app/{$this->workspace->slug}";
    $this->ready = function (array $headers, array $rows, array $columns, ImportEntityType $type = ImportEntityType::People): Import {
        $this->import = Import::factory()->recycle($this->user)->create([
            'workspace_id' => $this->workspace->getKey(),
            'entity_type' => $type,
            'status' => ImportStatus::Previewing,
            'total_rows' => count($rows),
            'headers' => $headers,
            'column_mappings' => array_map(fn (ColumnData $column): array => $column->toArray(), $columns),
        ]);
        $store = ImportStore::create($this->import->id);
        foreach (array_chunk($rows, 200) as $chunk) {
            $store->query()->insert(array_map(fn (array $row): array => [
                'row_number' => $row['row_number'],
                'raw_data' => json_encode($row['raw']),
                'validation' => isset($row['validation']) ? json_encode($row['validation']) : null,
                'skipped' => isset($row['skipped']) ? json_encode($row['skipped']) : null,
                'relationships' => isset($row['relationships']) ? json_encode($row['relationships']) : null,
            ], $chunk));
        }
        (new MatchResolver($store, $this->import, $this->import->getImporter()))->resolve();
        ImportExecutionFixture::publish($store);

        return $this->import;
    };
    $this->row = fn (int $number, array $raw, array $more = []): array => ['row_number' => $number, 'raw' => $raw, ...$more];
    $this->named = fn (string ...$names): Import => ($this->ready)(['Name'], array_map(fn (string $name, int $index): array => ($this->row)($index + 2, ['Name' => $name]), $names, array_keys($names)), [ColumnData::toField('Name', 'name')]);
    $this->preview = fn (array $query = []): TestResponse => $this->getJson("{$this->home}/frame/imports/{$this->import->id}/preview?".http_build_query($query))->assertOk();
    $this->run = fn (): TestResponse => $this->postJson("{$this->home}/frame/imports/{$this->import->id}/run")->assertOk();
    $this->props = function (): array {
        $records = $this->import->entity_type === ImportEntityType::Company ? 'companies' : 'people';
        $this->get("{$this->home}/{$records}/import?import={$this->import->id}")->assertInertia(function (AssertableInertia $page): void {
            $page->component('Imports/Wizard')->where('step', 'preview');
            $this->shown = $page->toArray()['props'];
        });

        return $this->shown;
    };
    $this->completed = function (): void {
        ($this->named)('John');
        $this->import->update(['status' => ImportStatus::Completed, 'created_rows' => 1]);
    };
    $this->setupChat = function (): string {
        Feature::define(SetupConversation::class, true);
        $this->workspace->forceFill(['personal_workspace' => true])->save();

        return resolve(CreateSetupConversation::class)->execute($this->workspace->fresh());
    };
});

afterEach(function (): void {
    Import::query()->pluck('id')->each(ImportStore::delete(...));
});

it('prints the counts with the grouping of the language of the member', function (): void {
    ($this->named)(...array_map(fn (int $n): string => "Person {$n}", range(1, 1234)));
    $this->user->forceFill(['locale' => 'de'])->save();

    $preview = ($this->props)()['preview'];

    expect($preview['tabs'][0]['count'])->toBe('1.234')
        ->and($preview['totals']['create'])->toBe('1.234');
});

it('updates the record an id finds and skips an id that finds none', function (): void {
    $known = People::factory()->for($this->workspace)->create(['name' => 'Existing Person']);

    ($this->ready)(['ID', 'Name'], [
        ($this->row)(2, ['ID' => (string) $known->id, 'Name' => 'Updated']),
        ($this->row)(3, ['ID' => '99999', 'Name' => 'Ghost']),
    ], [ColumnData::toField('ID', 'id'), ColumnData::toField('Name', 'name')]);

    $preview = ($this->preview)()->json();

    expect(array_column($preview['rows'], 'action', 'number'))->toBe([2 => 'update', 3 => 'skip'])
        ->and(ImportStore::forRead($this->import->id)->query()->where('row_number', 2)->value('matched_id'))->toBe((string) $known->id)
        ->and($preview['totals'])->toBe(['create' => '0', 'other' => '1'])
        ->and($preview['tabs'])->toHaveCount(1)
        ->and(array_column($preview['columns'], 'source'))->toBe(['ID', 'Name']);
});

it('creates rows whose values have errors, and counts the errors that are not skipped', function (): void {
    ($this->ready)(['Name', 'Email'], [
        ($this->row)(2, ['Name' => 'With an error', 'Email' => ''], ['validation' => ['Name' => 'Error']]),
        ($this->row)(3, ['Name' => 'With a skipped error', 'Email' => 'bad-email'], ['validation' => ['$.Email' => 'Invalid email'], 'skipped' => ['$.Email' => true]]),
        ($this->row)(4, ['Name' => 'Fine', 'Email' => '']),
    ], [ColumnData::toField('Name', 'name'), ColumnData::toField('Email', 'custom_attributes_emails')]);

    $preview = ($this->preview)()->json();

    expect(array_column($preview['rows'], 'action', 'number'))->toBe([2 => 'create', 3 => 'create', 4 => 'create'])
        ->and($preview['totals'])->toBe(['create' => '3', 'other' => '0'])
        ->and($preview['warnings'])->toBe(['1 row has an invalid or unmatched value that will be left blank during import. Go back to Review to fix it.']);
});

it('shows a skipped or a wrong value as an empty cell', function (): void {
    ($this->ready)(['Name', 'Email'], [
        ($this->row)(2, ['Name' => 'John', 'Email' => 'bad'], ['validation' => ['Email' => 'Invalid'], 'skipped' => ['Name' => true]]),
    ], [ColumnData::toField('Name', 'name'), ColumnData::toField('Email', 'custom_attributes_emails')]);

    expect(($this->preview)()->json('rows.0.cells'))->toBe([null, null]);
});

it('lists the records a link will create or find, with their names', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Harbor Lane Logistics']);
    $domains = CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $this->workspace->getKey())->where('entity_type', 'company')->where('code', 'domains')->firstOrFail();
    $company->saveCustomAttributeValue($domains, ['harborlane.com']);
    $link = ColumnData::toEntityLink('Company', 'custom_attributes_domains', 'company');

    ($this->ready)(['Name', 'Company'], [
        ($this->row)(2, ['Name' => 'Maya Chen', 'Company' => 'harborlane.com']),
        ($this->row)(3, ['Name' => 'John', 'Company' => 'acme.example']),
        ($this->row)(4, ['Name' => 'Jane', 'Company' => 'acme.example']),
        ($this->row)(5, ['Name' => 'Bob', 'Company' => 'new.example']),
    ], [ColumnData::toField('Name', 'name'), $link]);
    new ValidateColumnJob($this->import->id, $link)->handle();

    $all = ($this->preview)()->json();
    $records = ($this->preview)(['link' => 'company'])->json();

    expect(array_slice($all['tabs'], 1))->toHaveCount(1)
        ->and($all['tabs'][1])->toMatchArray(['link' => 'company', 'label' => 'Company'])
        ->and($all['records'])->toBeNull()
        ->and(array_column(array_column($all['rows'], 'cells'), 1))->toBe([
            ['text' => 'harborlane.com', 'title' => 'harborlane.com', 'mark' => 'link'],
            ['text' => 'acme.example', 'title' => 'acme.example', 'mark' => 'create'],
            ['text' => 'acme.example', 'title' => 'acme.example', 'mark' => 'create'],
            ['text' => 'new.example', 'title' => 'new.example', 'mark' => 'create'],
        ])
        ->and($records['rows'])->toBeNull()
        ->and(collect($records['records'])->mapWithKeys(fn (array $record): array => [$record['name'] => [$record['action'], $record['count']]])->all())->toEqualCanonicalizing([
            'Harbor Lane Logistics' => ['link', 1],
            'acme.example' => ['create', 2],
            'new.example' => ['create', 1],
        ])
        ->and(collect($records['records'])->pluck('name'))->not->toContain('Record #'.$company->id);

    ($this->run)();

    expect(People::query()->where('name', 'Maya Chen')->sole()->company_id)->toBe((string) $company->id)
        ->and(People::query()->where('name', 'Bob')->sole()->company->name)->toBe('new.example');
});

it('shows no link cell when the link finds nothing', function (): void {
    ($this->ready)(['Name', 'Company ID'], [($this->row)(2, ['Name' => 'John', 'Company ID' => '99999'])], [ColumnData::toField('Name', 'name'), ColumnData::toEntityLink('Company ID', 'id', 'company')]);

    expect(($this->preview)()->json('rows.0.cells.1'))->toBeNull()
        ->and(ImportStore::forRead($this->import->id)->query()->where('row_number', 2)->first()->relationships)->toBeNull();
});

it('shows the links a review already found', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Acme Corp']);

    ($this->ready)(['Name', 'Company', 'Company ID'], [
        ($this->row)(2, ['Name' => 'John', 'Company' => 'Acme Corp', 'Company ID' => ''], ['relationships' => [RelationshipMatch::create('company', 'Acme Corp')->toArray()]]),
        ($this->row)(3, ['Name' => 'Jane', 'Company' => '', 'Company ID' => (string) $company->id], ['relationships' => [RelationshipMatch::existing('company', (string) $company->id)->toArray()]]),
    ], [ColumnData::toField('Name', 'name'), ColumnData::toEntityLink('Company', 'name', 'company'), ColumnData::toEntityLink('Company ID', 'id', 'company')]);

    expect(array_column(($this->preview)()->json('rows'), 'cells'))->toBe([
        [['text' => 'John', 'title' => 'John', 'mark' => null], ['text' => 'Acme Corp', 'title' => 'Acme Corp', 'mark' => 'create'], null],
        [['text' => 'Jane', 'title' => 'Jane', 'mark' => null], null, ['text' => (string) $company->id, 'title' => (string) $company->id, 'mark' => 'link']],
    ]);
});

it('warns about a link that finds no record, until the value is skipped', function (): void {
    $owner = ColumnData::toEntityLink('Account Owner Email', 'email', 'account_owner');
    ($this->ready)(['Name', 'Account Owner Email'], [($this->row)(2, ['Name' => 'Unassigned Test', 'Account Owner Email' => 'missing@example.invalid'])], [ColumnData::toField('Name', 'name'), $owner], ImportEntityType::Company);
    new ValidateColumnJob($this->import->id, $owner)->handle();

    $preview = ($this->preview)()->json();
    expect($preview['warnings'])->toContain('1 row has an invalid or unmatched value that will be left blank during import. Go back to Review to fix it.')
        ->and($preview['rows'][0]['cells'][1])->toMatchArray(['text' => 'Unmatched', 'mark' => 'problem']);

    ImportStore::withWriteLock($this->import->id, fn (ImportStore $store): int => $store->query()->where('row_number', 2)->update(['skipped' => json_encode(['Account Owner Email' => true])]));

    $preview = ($this->preview)()->json();
    expect(implode(' ', $preview['warnings']))->not->toContain('invalid or unmatched value')
        ->and($preview['rows'][0]['cells'][1])->toBeNull();
});

it('warns about duplicates only when no column finds existing records', function (array $headers, array $columns, bool $warns): void {
    ($this->ready)($headers, [($this->row)(2, array_combine($headers, array_slice(['Maya Chen', 'maya@example.com'], 0, count($headers))))], $columns);

    expect(in_array(__('import-wizard-new::preview.no_match_field_warning'), ($this->preview)()->json('warnings'), true))->toBe($warns);
})->with([
    'only the name' => [['Name'], [ColumnData::toField('Name', 'name')], true],
    'the emails too' => [['Name', 'Emails'], [ColumnData::toField('Name', 'name'), ColumnData::toField('Emails', 'custom_attributes_emails')], false],
]);

it('starts the import on the imports queue once, rows with errors included', function (): void {
    Bus::fake();
    ($this->ready)(['Name'], [($this->row)(2, ['Name' => 'John'], ['validation' => ['Name' => 'Error']])], [ColumnData::toField('Name', 'name')]);

    ($this->run)()->assertJsonPath('run.status', 'importing');
    ($this->run)()->assertJsonPath('run.status', 'importing');

    Bus::assertBatchCount(1);
    Bus::assertBatched(fn (PendingBatch $batch): bool => $batch->jobs->count() === 1 && $batch->jobs->first() instanceof ExecuteImportJob && $batch->queue() === 'imports');
    expect($this->import->refresh()->status)->toBe(ImportStatus::Importing);
});

it('does not start while a row has no decision yet', function (): void {
    Bus::fake();
    ($this->named)('John');
    ImportStore::withWriteLock($this->import->id, fn (ImportStore $store): int => $store->query()->update(['match_action' => null]));

    ($this->preview)()->assertJsonPath('matching', 'failed');
    ($this->run)()->assertJsonPath('run', null);

    Bus::assertNothingBatched();
    expect($this->import->refresh()->status)->toBe(ImportStatus::Previewing);
});

it('offers the failed rows of a finished import', function (): void {
    ($this->named)('John');
    $this->import->update(['status' => ImportStatus::Completed, 'failed_rows' => 1]);
    FailedImportRow::query()->create(['import_id' => $this->import->id, 'workspace_id' => $this->workspace->getKey(), 'data' => ['Name' => 'John'], 'validation_error' => null]);

    $url = $this->getJson("{$this->home}/frame/imports/{$this->import->id}/run")->assertOk()->json('run.failedRowsUrl');

    expect($this->get($url)->assertOk()->streamedContent())->toContain('John,"System error"');

    $this->import->update(['failed_rows' => 0]);
    $this->getJson("{$this->home}/frame/imports/{$this->import->id}/run")->assertJsonPath('run.failedRowsUrl', null);
});

it('leads the owner of a new workspace back to the setup chat once the import is done', function (): void {
    $conversation = ($this->setupChat)();
    ($this->completed)();

    expect(($this->props)()['preview']['run']['continueUrl'])->toBe(route('app.chats', ['workspace' => $this->workspace, 'conversationId' => $conversation]))
        ->and($this->shown['strings']['preview']['continue_with_assistant'])->toBe('Continue with Rela');
});

it('names the configured assistant on the way back to the setup chat', function (): void {
    config()->set('chat.assistant_name', 'Aria');
    ($this->setupChat)();
    ($this->completed)();

    expect(($this->props)()['strings']['preview']['continue_with_assistant'])->toBe('Continue with Aria');
});

it('leads back to the setup chat only in the first 14 days of a workspace', function (int $days, bool $shown): void {
    ($this->setupChat)();
    $this->workspace->forceFill(['created_at' => now()->subDays($days)->addMinute()])->save();
    ($this->completed)();

    expect(($this->props)()['preview']['run']['continueUrl'])->{$shown ? 'not' : 'toBeNull'}->toBeNull();
})->with([
    'day 13' => [13, true],
    'the last minute of day 14' => [14, true],
    'day 15' => [15, false],
]);

it('does not lead back to a setup chat that is missing, another member, or an import that is not done', function (string $case): void {
    if ($case !== 'no setup chat') {
        ($this->setupChat)();
    }
    ($this->completed)();
    if ($case === 'not done') {
        $this->import->update(['status' => ImportStatus::Previewing]);
    }
    if ($case === 'another member') {
        $member = User::factory()->create();
        $this->workspace->users()->attach($member, ['role' => 'member']);
        $member->switchWorkspace($this->workspace);
        $this->actingAs($member);
    }

    expect(($this->props)()['preview']['run']['continueUrl'] ?? null)->toBeNull();
})->with(['no setup chat', 'another member', 'not done']);

describe('on a remote store disk', function (): void {
    beforeEach(function (): void {
        useRemoteImportStore();
    });

    it('finishes a time-boxed import through the batch', function (): void {
        config()->set('import-wizard.execution_time_box', 0);
        ($this->named)(...array_map(fn (int $n): string => "Person {$n}", range(1, 501)));

        ($this->run)();

        expect($this->import->refresh()->status)->toBe(ImportStatus::Completed)
            ->and(People::query()->whereBelongsTo($this->workspace)->count())->toBe(501)
            ->and(ImportStore::forRead($this->import->id)->query()->where('processed', true)->count())->toBe(501);
    });
});
