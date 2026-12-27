<?php

declare(strict_types=1);

use App\Actions\Onboarding\CreateSetupConversation;
use App\Events\WorkspaceCreated;
use App\Features\SetupConversation;
use App\Filament\Pages\ChatConversation;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\People;
use App\Models\User;
use App\Support\Locales;
use Filament\Events\TenantSet;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Foundation\Events\LocaleUpdated;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Laravel\Pennant\Feature;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Data\RelationshipMatch;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Enums\RowMatchAction;
use Relaticle\ImportWizard\Jobs\ExecuteImportJob;
use Relaticle\ImportWizard\Jobs\ValidateColumnJob;
use Relaticle\ImportWizard\Livewire\Steps\PreviewStep;
use Relaticle\ImportWizard\Models\FailedImportRow;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Store\ImportStore;
use Relaticle\ImportWizard\Support\MatchResolver;
use Tests\Helpers\ImportExecutionFixture;

mutates(PreviewStep::class, MatchResolver::class);

beforeEach(function (): void {
    Event::fake()->except([WorkspaceCreated::class, Authenticated::class, TenantSet::class, LocaleUpdated::class]);

    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;

    Filament::setTenant($this->workspace);
});

afterEach(function (): void {
    if (isset($this->store)) {
        ImportStore::delete($this->store->id());
    }
    if (isset($this->import)) {
        $this->import->delete();
    }
});

function createPreviewReadyStore(
    object $context,
    array $headers,
    array $rows,
    array $mappings,
    ImportEntityType $entityType = ImportEntityType::People,
): ImportStore {
    $import = Import::factory()->create([
        'workspace_id' => (string) $context->workspace->id,
        'user_id' => (string) $context->user->id,
        'entity_type' => $entityType,
        'file_name' => 'test.csv',
        'status' => ImportStatus::Reviewing,
        'total_rows' => count($rows),
        'headers' => $headers,
        'column_mappings' => collect($mappings)->map(fn (ColumnData $m): array => $m->toArray())->all(),
    ]);

    $store = ImportStore::create($import->id);
    $store->query()->insert($rows);

    (new MatchResolver($store, $import, $import->getImporter()))->resolve();

    $store = ImportExecutionFixture::publish($store);

    $context->import = $import;
    $context->store = $store;

    return $store;
}

function mountPreviewStep(object $context): Testable
{
    return Livewire::test(PreviewStep::class, [
        'storeId' => $context->store->id(),
        'entityType' => ImportEntityType::People,
    ]);
}

/** @param array<string, mixed> $overrides */
function makePreviewRow(int $rowNumber, array $rawData, array $overrides = []): array
{
    return array_merge([
        'row_number' => $rowNumber,
        'raw_data' => json_encode($rawData),
        'validation' => null,
        'corrections' => null,
        'skipped' => null,
        'match_action' => null,
        'matched_id' => null,
        'relationships' => null,
    ], $overrides);
}

it('mounts and renders with summary data', function (): void {
    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John']),
        makePreviewRow(3, ['Name' => 'Jane']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    $component = mountPreviewStep($this);

    $component->assertOk()
        ->assertSee('People')
        ->assertSee('Start Import');
});

it('prints counts with the grouping of the user language', function (): void {
    $rows = array_map(fn (int $n): array => makePreviewRow($n + 1, ['Name' => "Person {$n}"]), range(1, 1234));

    $store = createPreviewReadyStore($this, ['Name'], [], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);
    foreach (array_chunk($rows, 200) as $chunk) {
        $store->query()->insert($chunk);
    }
    $this->import->update(['total_rows' => 1234]);

    Locales::apply('de');

    mountPreviewStep($this)
        ->assertSee('1.234')
        ->assertDontSee('1,234');
});

it('resolves all rows as Create when only name is mapped', function (): void {
    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John']),
        makePreviewRow(3, ['Name' => 'Jane']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    mountPreviewStep($this);

    $rows = $this->store->query()->get();
    expect($rows)->toHaveCount(2)
        ->and($rows->every(fn ($row): bool => $row->match_action === RowMatchAction::Create))->toBeTrue();
});

it('resolves rows as Update when email matches existing record', function (): void {
    $person = People::factory()->create([
        'name' => 'Existing Person',
        'workspace_id' => $this->workspace->id,
    ]);

    $emailField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->id)
        ->where('entity_type', 'people')
        ->where('code', 'emails')
        ->first();

    if ($emailField) {
        CustomAttributeValue::factory()->withJsonValue(['existing@test.com'])->create([
            'custom_attribute_id' => $emailField->id,
            'entity_type' => 'people',
            'entity_id' => $person->id,
            'tenant_id' => $this->workspace->id,
        ]);
    }

    createPreviewReadyStore($this, ['Name', 'Email'], [
        makePreviewRow(2, ['Name' => 'John', 'Email' => 'existing@test.com']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Email', target: 'custom_attributes_emails'),
    ]);

    mountPreviewStep($this);

    $row = $this->store->query()->where('row_number', 2)->first();

    if ($emailField) {
        expect($row->match_action)->toBe(RowMatchAction::Update)
            ->and($row->matched_id)->toBe((string) $person->id);
    } else {
        expect($row->match_action)->toBe(RowMatchAction::Create);
    }
});

it('resolves rows as Create when email does not match existing record', function (): void {
    createPreviewReadyStore($this, ['Name', 'Email'], [
        makePreviewRow(2, ['Name' => 'John', 'Email' => 'nonexistent@test.com']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Email', target: 'custom_attributes_emails'),
    ]);

    mountPreviewStep($this);

    $row = $this->store->query()->where('row_number', 2)->first();
    expect($row->match_action)->toBe(RowMatchAction::Create);
});

it('resolves rows as Skip when id does not match existing record', function (): void {
    createPreviewReadyStore($this, ['ID', 'Name'], [
        makePreviewRow(2, ['ID' => '99999', 'Name' => 'Ghost']),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    mountPreviewStep($this);

    $row = $this->store->query()->where('row_number', 2)->first();
    expect($row->match_action)->toBe(RowMatchAction::Skip);
});

it('resolves rows as Update when id matches existing record', function (): void {
    $person = People::factory()->create([
        'name' => 'Existing Person',
        'workspace_id' => $this->workspace->id,
    ]);

    createPreviewReadyStore($this, ['ID', 'Name'], [
        makePreviewRow(2, ['ID' => (string) $person->id, 'Name' => 'Updated Name']),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    mountPreviewStep($this);

    $row = $this->store->query()->where('row_number', 2)->first();
    expect($row->match_action)->toBe(RowMatchAction::Update)
        ->and($row->matched_id)->toBe((string) $person->id);
});

it('renders entity link relationships from pre-populated data', function (): void {
    $companyMatch = RelationshipMatch::create('company', 'Acme Corp');

    createPreviewReadyStore($this, ['Name', 'Company'], [
        makePreviewRow(2, ['Name' => 'John', 'Company' => 'Acme Corp'], [
            'relationships' => json_encode([$companyMatch->toArray()]),
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toEntityLink(source: 'Company', matcherKey: 'name', entityLinkKey: 'company'),
    ]);

    mountPreviewStep($this);

    $row = $this->store->query()->where('row_number', 2)->first();
    expect($row->relationships)->not->toBeNull()
        ->and($row->relationships)->toHaveCount(1)
        ->and($row->relationships[0]->relationship)->toBe('company')
        ->and($row->relationships[0]->isCreate())->toBeTrue()
        ->and($row->relationships[0]->name)->toBe('Acme Corp');
});

it('handles rows with no entity link relationships', function (): void {
    createPreviewReadyStore($this, ['Name', 'Company ID'], [
        makePreviewRow(2, ['Name' => 'John', 'Company ID' => '99999']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toEntityLink(source: 'Company ID', matcherKey: 'id', entityLinkKey: 'company'),
    ]);

    mountPreviewStep($this);

    $row = $this->store->query()->where('row_number', 2)->first();
    expect($row->relationships)->toBeNull();
});

it('renders existing entity link relationships from pre-populated data', function (): void {
    $company = Company::factory()->create([
        'name' => 'Acme Corp',
        'workspace_id' => $this->workspace->id,
    ]);

    $companyMatch = RelationshipMatch::existing('company', (string) $company->id);

    createPreviewReadyStore($this, ['Name', 'Company ID'], [
        makePreviewRow(2, ['Name' => 'John', 'Company ID' => (string) $company->id], [
            'relationships' => json_encode([$companyMatch->toArray()]),
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toEntityLink(source: 'Company ID', matcherKey: 'id', entityLinkKey: 'company'),
    ]);

    mountPreviewStep($this);

    $row = $this->store->query()->where('row_number', 2)->first();
    expect($row->relationships)->not->toBeNull()
        ->and($row->relationships)->toHaveCount(1)
        ->and($row->relationships[0]->relationship)->toBe('company')
        ->and($row->relationships[0]->isExisting())->toBeTrue()
        ->and($row->relationships[0]->id)->toBe((string) $company->id);
});

it('resolves rows with validation errors through normal match resolution', function (): void {
    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John'], ['validation' => json_encode(['Name' => 'Name is required'])]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    mountPreviewStep($this);

    $row = $this->store->query()->where('row_number', 2)->first();
    expect($row->match_action)->toBe(RowMatchAction::Create);
});

it('createCount returns correct count', function (): void {
    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John']),
        makePreviewRow(3, ['Name' => 'Jane']),
        makePreviewRow(4, ['Name' => 'Bob']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    $component = mountPreviewStep($this);

    expect($component->get('createCount'))->toBe(3);
});

it('updateCount returns correct count', function (): void {
    $person = People::factory()->create([
        'name' => 'Existing',
        'workspace_id' => $this->workspace->id,
    ]);

    createPreviewReadyStore($this, ['ID', 'Name'], [
        makePreviewRow(2, ['ID' => (string) $person->id, 'Name' => 'Updated']),
        makePreviewRow(3, ['ID' => '99999', 'Name' => 'Ghost']),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    $component = mountPreviewStep($this);

    expect($component->get('updateCount'))->toBe(1);
});

it('skipCount returns correct count', function (): void {
    createPreviewReadyStore($this, ['ID', 'Name'], [
        makePreviewRow(2, ['ID' => '99999', 'Name' => 'Ghost']),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    $component = mountPreviewStep($this);

    expect($component->get('skipCount'))->toBe(1);
});

it('errorCount returns count of rows with validation errors', function (): void {
    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John'], ['validation' => json_encode(['Name' => 'Error'])]),
        makePreviewRow(3, ['Name' => 'Jane']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    $component = mountPreviewStep($this);

    expect($component->get('errorCount'))->toBe(1);
});

it('startImport dispatches ExecuteImportJob and sets status to Importing', function (): void {
    Bus::fake();

    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    $component = mountPreviewStep($this);
    $component->call('startImport');

    Bus::assertBatched(function ($batch): bool {
        return $batch->jobs->count() === 1
            && $batch->jobs->first() instanceof ExecuteImportJob
            && $batch->queue() === 'imports';
    });

    $freshImport = $this->import->fresh();
    expect($freshImport->status)->toBe(ImportStatus::Importing);
});

it('does not start while match resolution is incomplete', function (): void {
    Bus::fake();

    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    $this->store->query()->update(['match_action' => null]);

    $component = mountPreviewStep($this);
    $component
        ->assertActionDisabled('startImport')
        ->assertActionHasLabel('startImport', 'Match resolution failed')
        ->call('startImport');

    Bus::assertNothingBatched();

    expect($this->import->fresh()->status)->toBe(ImportStatus::Reviewing);
});

it('startImport proceeds even when rows have validation errors', function (): void {
    Bus::fake();

    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John'], ['validation' => json_encode(['Name' => 'Error'])]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    $component = mountPreviewStep($this);
    $component->call('startImport');

    Bus::assertBatched(function ($batch): bool {
        return $batch->jobs->count() === 1
            && $batch->jobs->first() instanceof ExecuteImportJob;
    });
});

it('startImport sets batchId for progress tracking', function (): void {
    Bus::fake();

    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    $component = mountPreviewStep($this);
    $component->call('startImport');

    expect($component->get('batchId'))->not->toBeNull();
});

it('isImporting returns true while batch is running', function (): void {
    Bus::fake();

    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    $component = mountPreviewStep($this);
    $component->call('startImport');

    expect($component->get('isImporting'))->toBeTrue();
});

it('does not skip rows with validation errors that are covered by per-value skips', function (): void {
    createPreviewReadyStore($this, ['Name', 'Email'], [
        makePreviewRow(2, ['Name' => 'John', 'Email' => 'bad-email'], [
            'validation' => json_encode(['$.Email' => 'Invalid email']),
            'skipped' => json_encode(['$.Email' => true]),
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Email', target: 'custom_attributes_emails'),
    ]);

    $component = mountPreviewStep($this);

    $row = $this->store->query()->where('row_number', 2)->first();
    expect($row->match_action)->toBe(RowMatchAction::Create);
});

it('previewRows returns paginated rows', function (): void {
    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John']),
        makePreviewRow(3, ['Name' => 'Jane']),
        makePreviewRow(4, ['Name' => 'Bob']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    $component = mountPreviewStep($this);

    $previewRows = $component->get('previewRows');
    expect($previewRows)->toBeInstanceOf(LengthAwarePaginator::class)
        ->and($previewRows->total())->toBe(3)
        ->and($previewRows->items())->toHaveCount(3);
});

it('columns returns mapped column data', function (): void {
    createPreviewReadyStore($this, ['Name', 'Email'], [
        makePreviewRow(2, ['Name' => 'John', 'Email' => 'john@test.com']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Email', target: 'custom_attributes_emails'),
    ]);

    $component = mountPreviewStep($this);

    $columns = $component->get('columns');
    expect($columns)->toHaveCount(2)
        ->and($columns->first()->source)->toBe('Name')
        ->and($columns->last()->source)->toBe('Email');
});

it('relationshipTabs returns entity link tabs', function (): void {
    $companyMatch = RelationshipMatch::create('company', 'Acme');

    createPreviewReadyStore($this, ['Name', 'Company'], [
        makePreviewRow(2, ['Name' => 'John', 'Company' => 'Acme'], [
            'relationships' => json_encode([$companyMatch->toArray()]),
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toEntityLink(source: 'Company', matcherKey: 'name', entityLinkKey: 'company'),
    ]);

    $component = mountPreviewStep($this);

    $tabs = $component->get('relationshipTabs');
    expect($tabs)->toHaveCount(1)
        ->and($tabs[0]['key'])->toBe('company')
        ->and($tabs[0]['label'])->toBe('Company');
});

it('relationshipTabs returns empty when no entity links mapped', function (): void {
    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    $component = mountPreviewStep($this);

    expect($component->get('relationshipTabs'))->toBeEmpty();
});

it('relationshipSummary aggregates by entity link key', function (): void {
    $acmeMatch = RelationshipMatch::create('company', 'Acme Corp');
    $newCorpMatch = RelationshipMatch::create('company', 'New Corp');

    createPreviewReadyStore($this, ['Name', 'Company'], [
        makePreviewRow(2, ['Name' => 'John', 'Company' => 'Acme Corp'], [
            'relationships' => json_encode([$acmeMatch->toArray()]),
        ]),
        makePreviewRow(3, ['Name' => 'Jane', 'Company' => 'Acme Corp'], [
            'relationships' => json_encode([$acmeMatch->toArray()]),
        ]),
        makePreviewRow(4, ['Name' => 'Bob', 'Company' => 'New Corp'], [
            'relationships' => json_encode([$newCorpMatch->toArray()]),
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toEntityLink(source: 'Company', matcherKey: 'name', entityLinkKey: 'company'),
    ]);

    $component = mountPreviewStep($this);
    $component->call('setActiveTab', 'company');

    $summary = $component->get('relationshipSummary');

    $createEntries = collect($summary->items())->where('action', 'create');
    $totalCreated = $createEntries->sum('count');

    expect($totalCreated)->toBe(3);
});

it('relationshipSummary returns empty on all tab', function (): void {
    $companyMatch = RelationshipMatch::create('company', 'Acme');

    createPreviewReadyStore($this, ['Name', 'Company'], [
        makePreviewRow(2, ['Name' => 'John', 'Company' => 'Acme'], [
            'relationships' => json_encode([$companyMatch->toArray()]),
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toEntityLink(source: 'Company', matcherKey: 'name', entityLinkKey: 'company'),
    ]);

    $component = mountPreviewStep($this);

    expect($component->get('relationshipSummary'))->toBeEmpty();
});

it('setActiveTab changes tab and resets page', function (): void {
    $companyMatch = RelationshipMatch::create('company', 'Acme');

    createPreviewReadyStore($this, ['Name', 'Company'], [
        makePreviewRow(2, ['Name' => 'John', 'Company' => 'Acme'], [
            'relationships' => json_encode([$companyMatch->toArray()]),
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toEntityLink(source: 'Company', matcherKey: 'name', entityLinkKey: 'company'),
    ]);

    $component = mountPreviewStep($this);

    expect($component->get('activeTab'))->toBe('all');

    $component->call('setActiveTab', 'company');
    expect($component->get('activeTab'))->toBe('company');

    $component->call('setActiveTab', 'all');
    expect($component->get('activeTab'))->toBe('all');
});

it('renders preview data table with row values', function (): void {
    createPreviewReadyStore($this, ['Name', 'Email'], [
        makePreviewRow(2, ['Name' => 'John', 'Email' => 'john@test.com']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Email', target: 'custom_attributes_emails'),
    ]);

    $component = mountPreviewStep($this);

    $component->assertOk()
        ->assertSee('People')
        ->assertSee('John')
        ->assertSee('john@test.com')
        ->assertSee('will be created');
});

it('renders skipped and invalid cells as empty', function (): void {
    createPreviewReadyStore($this, ['Name', 'Email'], [
        makePreviewRow(2, ['Name' => 'John', 'Email' => 'bad'], [
            'validation' => json_encode(['Email' => 'Invalid']),
            'skipped' => json_encode(['Name' => true]),
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Email', target: 'custom_attributes_emails'),
    ]);

    $component = mountPreviewStep($this);

    $component->assertOk()
        ->assertDontSeeText('John')
        ->assertDontSeeText('bad');
});

it('shows a company it will create for an unmatched domain', function (): void {
    $column = ColumnData::toEntityLink(source: 'Company Domain', matcherKey: 'custom_attributes_domains', entityLinkKey: 'company');
    createPreviewReadyStore($this, ['Name', 'Company Domain'], [
        makePreviewRow(2, ['Name' => 'Nina Park', 'Company Domain' => 'northline.example']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        $column,
    ]);
    new ValidateColumnJob($this->import->id, $column)->handle();

    mountPreviewStep($this)
        ->assertSee('northline.example')
        ->call('startImport');

    expect(People::query()->where('name', 'Nina Park')->sole()->company->name)->toBe('northline.example');
});

it('checkImportProgress detects completion', function (): void {
    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    $component = mountPreviewStep($this)->call('startImport');

    $this->import->update([
        'status' => ImportStatus::Completed,
        'created_rows' => 1,
        'updated_rows' => 0,
        'skipped_rows' => 0,
        'failed_rows' => 0,
    ]);

    $component->call('checkImportProgress');

    expect($component->get('isCompleted'))->toBeTrue();
});

it('startImport is a no-op when batchId is already set', function (): void {
    Bus::fake();

    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    $component = mountPreviewStep($this);
    $component->call('startImport')->call('startImport');

    Bus::assertBatchCount(1);
});

it('refuses batch ids sent by the browser', function (string $property): void {
    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    expect(fn (): Testable => mountPreviewStep($this)->set($property, 'foreign-batch-id'))
        ->toThrow(CannotUpdateLockedPropertyException::class);
})->with(['batchId', 'matchResolutionBatchId']);

it('startImport is a no-op when already completed', function (): void {
    Bus::fake();

    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    $component = mountPreviewStep($this);
    $component->set('isCompleted', true);
    $component->call('startImport');

    Bus::assertNothingBatched();
});

it('startImport is a no-op when status is already Importing', function (): void {
    Bus::fake();

    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    $this->import->update(['status' => ImportStatus::Importing]);

    $component = mountPreviewStep($this);
    $component->call('startImport');

    Bus::assertNothingBatched();
});

it('downloadFailedRows action is visible when there are failed rows', function (): void {
    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    $this->import->update([
        'status' => ImportStatus::Completed,
        'created_rows' => 0,
        'updated_rows' => 0,
        'skipped_rows' => 0,
        'failed_rows' => 1,
    ]);

    $component = mountPreviewStep($this);

    $component->assertSee('Download Failed Rows');
});

it('downloadFailedRows action is hidden when there are no failed rows', function (): void {
    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    $this->import->update([
        'status' => ImportStatus::Completed,
        'created_rows' => 1,
        'updated_rows' => 0,
        'skipped_rows' => 0,
        'failed_rows' => 0,
    ]);

    $component = mountPreviewStep($this);

    $component->assertDontSee('Download Failed Rows');
});

it('downloadFailedRows action links the signed download with the shared csv writer', function (): void {
    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    $this->import->update(['status' => ImportStatus::Completed, 'failed_rows' => 1]);
    FailedImportRow::query()->create([
        'import_id' => $this->import->id,
        'workspace_id' => $this->workspace->id,
        'data' => ['Name' => 'John'],
        'validation_error' => null,
    ]);

    $url = mountPreviewStep($this)->instance()->downloadFailedRowsAction()->getUrl();

    $csv = $this->get($url)->assertOk()->streamedContent();

    expect($csv)->toContain('John,"System error"');
});

function completePreviewImport(object $context): void
{
    createPreviewReadyStore($context, ['Name'], [
        makePreviewRow(2, ['Name' => 'John']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    $context->import->update([
        'status' => ImportStatus::Completed,
        'created_rows' => 1,
        'updated_rows' => 0,
        'skipped_rows' => 0,
        'failed_rows' => 0,
    ]);
}

function onboardingWorkspaceWithSetupChat(object $context): string
{
    Feature::define(SetupConversation::class, true);

    $context->workspace->forceFill(['personal_workspace' => true])->save();

    return resolve(CreateSetupConversation::class)->execute($context->workspace->fresh());
}

it('shows continue with rela after an onboarding import completes', function (): void {
    $conversationId = onboardingWorkspaceWithSetupChat($this);
    completePreviewImport($this);

    mountPreviewStep($this)
        ->assertSee('Continue with Rela')
        ->assertSeeHtml('href="'.ChatConversation::getUrl(['conversationId' => $conversationId, 'tenant' => $this->workspace]).'"');
});

it('names the configured assistant on the continue button', function (): void {
    config()->set('chat.assistant_name', 'Aria');
    onboardingWorkspaceWithSetupChat($this);
    completePreviewImport($this);

    mountPreviewStep($this)
        ->assertSee('Continue with Aria')
        ->assertDontSee('Continue with Rela');
});

it('shows no continue button to a workspace that has no setup chat', function (): void {
    completePreviewImport($this);

    mountPreviewStep($this)->assertDontSee('Continue with Rela');
});

it('shows continue with rela only in the first 14 days of a workspace', function (int $daysOld, bool $shown): void {
    onboardingWorkspaceWithSetupChat($this);
    $this->workspace->forceFill(['created_at' => now()->subDays($daysOld)->addMinute()])->save();
    completePreviewImport($this);

    $step = mountPreviewStep($this);

    $shown ? $step->assertSee('Continue with Rela') : $step->assertDontSee('Continue with Rela');
})->with([
    'day 13' => [13, true],
    'the last minute of day 14' => [14, true],
    'day 15' => [15, false],
]);

it('shows no continue button to a teammate of the workspace owner', function (): void {
    onboardingWorkspaceWithSetupChat($this);
    completePreviewImport($this);

    $this->actingAs(User::factory()->create());

    mountPreviewStep($this)->assertDontSee('Continue with Rela');
});

it('shows no continue button before the import completes', function (): void {
    onboardingWorkspaceWithSetupChat($this);
    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'John']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    mountPreviewStep($this)->assertDontSee('Continue with Rela');
});

it('warns in preview when rows have unmatched entity links and hides the warning once skipped', function (): void {
    $ownerColumn = ColumnData::toEntityLink(source: 'Account Owner Email', matcherKey: 'email', entityLinkKey: 'account_owner');

    createPreviewReadyStore($this, ['Name', 'Account Owner Email'], [
        makePreviewRow(2, ['Name' => 'Unassigned Test', 'Account Owner Email' => 'missing@example.invalid']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        $ownerColumn,
    ], ImportEntityType::Company);

    new ValidateColumnJob($this->import->id, $ownerColumn)->handle();

    $component = Livewire::test(PreviewStep::class, [
        'storeId' => $this->store->id(),
        'entityType' => ImportEntityType::Company,
    ]);

    $component
        ->assertSeeText('1 row has an invalid or unmatched value that will be left blank during import.')
        ->assertSeeText('Unmatched');

    $this->store->query()->where('row_number', 2)->update([
        'skipped' => json_encode(['Account Owner Email' => true]),
    ]);

    Livewire::test(PreviewStep::class, [
        'storeId' => $this->store->id(),
        'entityType' => ImportEntityType::Company,
    ])
        ->assertDontSeeText('invalid or unmatched value')
        ->assertDontSeeText('Unmatched');
});

it('shows readable record names instead of raw IDs in preview relationship tabs', function (): void {
    $company = Company::factory()->create([
        'name' => 'Harbor Lane Logistics',
        'workspace_id' => $this->workspace->id,
    ]);
    $domainsField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->id)
        ->where('entity_type', 'company')
        ->where('code', 'domains')
        ->firstOrFail();
    $company->saveCustomAttributeValue($domainsField, ['harborlane.com']);

    $column = ColumnData::toEntityLink(source: 'Company', matcherKey: 'custom_attributes_domains', entityLinkKey: 'company');

    createPreviewReadyStore($this, ['Name', 'Company'], [
        makePreviewRow(2, ['Name' => 'Maya Chen', 'Company' => 'harborlane.com']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        $column,
    ]);

    new ValidateColumnJob($this->import->id, $column)->handle();

    $component = mountPreviewStep($this)->call('setActiveTab', 'company');

    $component
        ->assertSeeText('Harbor Lane Logistics')
        ->assertDontSeeText('Record #'.$company->id);
});

it('warns about duplicate risk when no unique matching column is mapped', function (): void {
    createPreviewReadyStore($this, ['Name'], [
        makePreviewRow(2, ['Name' => 'Maya Chen']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
    ]);

    mountPreviewStep($this)
        ->assertSeeText(__('import-wizard-new::preview.no_match_field_warning'));
});

it('hides the duplicate risk warning when a unique matching column is mapped', function (): void {
    createPreviewReadyStore($this, ['Name', 'Emails'], [
        makePreviewRow(2, ['Name' => 'Maya Chen', 'Emails' => 'maya@example.com']),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Emails', target: 'custom_attributes_emails'),
    ]);

    mountPreviewStep($this)
        ->assertDontSeeText(__('import-wizard-new::preview.no_match_field_warning'));
});

describe('on a remote store disk', function (): void {
    beforeEach(function (): void {
        useRemoteImportStore();
    });

    it('finishes a time-boxed import through the batch', function (): void {
        config()->set('import-wizard.execution_time_box', 0);

        createPreviewReadyStore($this, ['Name'], array_map(
            fn (int $number): array => makePreviewRow($number + 1, ['Name' => "Person {$number}"]),
            range(1, 501),
        ), [
            ColumnData::toField(source: 'Name', target: 'name'),
        ]);

        mountPreviewStep($this)->call('startImport');

        expect($this->import->refresh()->status)->toBe(ImportStatus::Completed)
            ->and(People::where('workspace_id', $this->workspace->id)->count())->toBe(501)
            ->and(ImportStore::forRead($this->import->id)->query()->where('processed', true)->count())->toBe(501);
    });
});
