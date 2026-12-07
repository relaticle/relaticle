<?php

declare(strict_types=1);

use App\Events\WorkspaceCreated;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\People;
use App\Models\User;
use App\Support\CustomAttributes\CanonicalValue;
use Filament\Events\TenantSet;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\MatchBehavior;
use Relaticle\ImportWizard\Enums\RowMatchAction;
use Relaticle\ImportWizard\Jobs\ExecuteImportJob;
use Relaticle\ImportWizard\Jobs\ResolveMatchesJob;
use Relaticle\ImportWizard\Jobs\ValidateColumnJob;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Store\ImportStore;
use Relaticle\ImportWizard\Support\EntityLinkResolver;
use Tests\Helpers\ImportExecutionFixture;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(ExecuteImportJob::class, EntityLinkResolver::class, CanonicalValue::class);

beforeEach(function (): void {
    Event::fake()->except([WorkspaceCreated::class, Authenticated::class, TenantSet::class]);

    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;

    Filament::setTenant($this->workspace);
});

afterEach(function (): void {
    if (property_exists($this, 'import') && $this->import !== null) {
        ImportStore::delete($this->import->id);
        $this->import->delete();
    }
});

// --- Intra-Import Dedup Tests ---

it('deduplicates Create rows with same matchable email value', function (): void {
    ImportExecutionFixture::readyStore($this, ['Name', 'Email'], [
        ImportExecutionFixture::row(2, ['Name' => 'Lay', 'Email' => 'same@acme.com'], ['match_action' => RowMatchAction::Create->value]),
        ImportExecutionFixture::row(3, ['Name' => 'Ray', 'Email' => 'same@acme.com'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Email', target: 'custom_attributes_emails'),
    ]);

    ImportExecutionFixture::run($this);

    $import = $this->import->fresh();
    expect($import->created_rows)->toBe(1)
        ->and($import->updated_rows)->toBe(1)
        ->and($import->failed_rows)->toBe(0);

    $people = People::query()->where('workspace_id', $this->workspace->id)->whereIn('name', ['Lay', 'Ray'])->get();
    expect($people)->toHaveCount(1)
        ->and($people->first()->name)->toBe('Ray');

    $row3 = $this->store->query()->where('row_number', 3)->first();
    expect($row3->match_action)->toBe(RowMatchAction::Update);
});

it('does not dedup Create rows with different matchable values', function (): void {
    ImportExecutionFixture::readyStore($this, ['Name', 'Email'], [
        ImportExecutionFixture::row(2, ['Name' => 'Alice', 'Email' => 'alice@acme.com'], ['match_action' => RowMatchAction::Create->value]),
        ImportExecutionFixture::row(3, ['Name' => 'Bob', 'Email' => 'bob@acme.com'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Email', target: 'custom_attributes_emails'),
    ]);

    ImportExecutionFixture::run($this);

    $import = $this->import->fresh();
    expect($import->created_rows)->toBe(2)
        ->and($import->updated_rows)->toBe(0);

    $people = People::query()->where('workspace_id', $this->workspace->id)->whereIn('name', ['Alice', 'Bob'])->get();
    expect($people)->toHaveCount(2);
});

it('deduplicates Create rows with multi-value matchable field', function (): void {
    ImportExecutionFixture::readyStore($this, ['Name', 'Email'], [
        ImportExecutionFixture::row(2, ['Name' => 'First', 'Email' => 'shared@acme.com, extra@acme.com'], ['match_action' => RowMatchAction::Create->value]),
        ImportExecutionFixture::row(3, ['Name' => 'Second', 'Email' => 'shared@acme.com'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Email', target: 'custom_attributes_emails'),
    ]);

    ImportExecutionFixture::run($this);

    $import = $this->import->fresh();
    expect($import->created_rows)->toBe(1)
        ->and($import->updated_rows)->toBe(1)
        ->and($import->failed_rows)->toBe(0);

    $people = People::query()->where('workspace_id', $this->workspace->id)->whereIn('name', ['First', 'Second'])->get();
    expect($people)->toHaveCount(1)
        ->and($people->first()->name)->toBe('Second');
});

it('deduplicates company Create rows by domain', function (): void {
    ImportExecutionFixture::readyStore($this, ['Name', 'Domain'], [
        ImportExecutionFixture::row(2, ['Name' => 'Acme Inc', 'Domain' => 'acme.com'], ['match_action' => RowMatchAction::Create->value]),
        ImportExecutionFixture::row(3, ['Name' => 'Acme Corp', 'Domain' => 'acme.com'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Domain', target: 'custom_attributes_domains'),
    ], ImportEntityType::Company);

    ImportExecutionFixture::run($this);

    $import = $this->import->fresh();
    expect($import->created_rows)->toBe(1)
        ->and($import->updated_rows)->toBe(1)
        ->and($import->failed_rows)->toBe(0);

    $companies = Company::query()->where('workspace_id', $this->workspace->id)->whereIn('name', ['Acme Inc', 'Acme Corp'])->get();
    expect($companies)->toHaveCount(1)
        ->and($companies->first()->name)->toBe('Acme Corp');
});

it('treats two spellings of one matchable value in a file as one record', function (ImportEntityType $entityType, string $source, string $fieldCode, string $first, string $second): void {
    $modelClass = $entityType->importer((string) $this->workspace->id)->modelClass();

    ImportExecutionFixture::readyStore($this, ['Name', $source], [
        ImportExecutionFixture::row(2, ['Name' => 'First', $source => $first], ['match_action' => RowMatchAction::Create->value]),
        ImportExecutionFixture::row(3, ['Name' => 'Second', $source => $second], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: $source, target: "custom_attributes_{$fieldCode}"),
    ], $entityType);

    ImportExecutionFixture::run($this);

    expect($this->import->fresh())
        ->created_rows->toBe(1)
        ->updated_rows->toBe(1)
        ->failed_rows->toBe(0)
        ->and($modelClass::query()->where('workspace_id', $this->workspace->id)->whereIn('name', ['First', 'Second'])->count())->toBe(1);
})->with([
    'company url then bare host' => [ImportEntityType::Company, 'Domain', 'domains', 'https://acme.com', 'acme.com'],
    'company bare host then url with path' => [ImportEntityType::Company, 'Domain', 'domains', 'acme.com', 'https://www.Acme.com/pricing'],
    'contact formatted phone then canonical phone' => [ImportEntityType::People, 'Phone', 'phone_number', '+1 415 555 0100', '+14155550100'],
]);

it('creates one linked company for two spellings of a domain in a file', function (string $first, string $second): void {
    $relationship = fn (string $name): string => json_encode([
        ['relationship' => 'company', 'action' => 'create', 'id' => null, 'name' => $name, 'behavior' => MatchBehavior::MatchOrCreate->value, 'matchField' => 'custom_attributes_domains'],
    ]);

    ImportExecutionFixture::readyStore($this, ['Name', 'Company'], [
        ImportExecutionFixture::row(2, ['Name' => 'Ana', 'Company' => $first], ['match_action' => RowMatchAction::Create->value, 'relationships' => $relationship($first)]),
        ImportExecutionFixture::row(3, ['Name' => 'Ben', 'Company' => $second], ['match_action' => RowMatchAction::Create->value, 'relationships' => $relationship($second)]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toEntityLink(source: 'Company', matcherKey: 'custom_attributes_domains', entityLinkKey: 'company'),
    ]);

    ImportExecutionFixture::run($this);

    $companyIds = People::query()->where('workspace_id', $this->workspace->id)->whereIn('name', ['Ana', 'Ben'])->pluck('company_id')->unique();

    expect(Company::query()->where('workspace_id', $this->workspace->id)->count())->toBe(1)
        ->and($companyIds)->toHaveCount(1);
})->with([
    'url then bare host' => ['https://acme.com', 'acme.com'],
    'bare host then url with path' => ['acme.com', 'https://www.Acme.com/pricing'],
]);

it('updates the live record when a deleted record shares its import identity', function (ImportEntityType $entityType, string $fieldCode, string $value, bool $deletedFirst): void {
    $modelClass = $entityType->importer((string) $this->workspace->id)->modelClass();
    $field = CustomAttribute::query()->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->id)
        ->where('entity_type', $entityType->value)
        ->where('code', $fieldCode)
        ->firstOrFail();

    $records = $modelClass::factory()->count(2)->create(['workspace_id' => $this->workspace->id]);

    foreach ($records as $record) {
        CustomAttributeValue::factory()->withJsonValue([$value])->create([
            'custom_attribute_id' => $field->id,
            'entity_type' => $entityType->value,
            'entity_id' => $record->id,
            'tenant_id' => $this->workspace->id,
        ]);
    }

    $deleted = $records[$deletedFirst ? 0 : 1];
    $live = $records[$deletedFirst ? 1 : 0];
    $deleted->delete();

    ImportExecutionFixture::readyStore($this, ['Name', 'Identity'], [
        ImportExecutionFixture::row(2, ['Name' => 'Updated import record', 'Identity' => $value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Identity', target: "custom_attributes_{$fieldCode}"),
    ], $entityType);

    new ResolveMatchesJob($this->import->id)->handle();

    $row = $this->store->query()->firstOrFail();
    expect($row->match_action)->toBe(RowMatchAction::Update)
        ->and($row->matched_id)->toBe((string) $live->id);

    ImportExecutionFixture::run($this);

    expect($this->import->fresh())
        ->created_rows->toBe(0)
        ->updated_rows->toBe(1)
        ->failed_rows->toBe(0)
        ->and($live->fresh()->name)->toBe('Updated import record')
        ->and($modelClass::query()->where('workspace_id', $this->workspace->id)->count())->toBe(1);
})->with([
    'contact email' => [ImportEntityType::People, 'emails', 'maya@northline.example'],
    'contact phone' => [ImportEntityType::People, 'phone_number', '+14155550127'],
    'company domain' => [ImportEntityType::Company, 'domains', 'northline.example'],
])->with(['deleted first' => true, 'deleted last' => false]);

it('re-imports a value written in another format as an update of the stored record', function (ImportEntityType $entityType, string $fieldCode, string $stored, string $csvValue): void {
    $modelClass = $entityType->importer((string) $this->workspace->id)->modelClass();
    $field = WorkspaceCustomAttribute::byCode($this->workspace->id, $entityType->value, $fieldCode);

    $record = $modelClass::factory()->create(['workspace_id' => $this->workspace->id]);

    CustomAttributeValue::factory()->withJsonValue([$stored])->create([
        'custom_attribute_id' => $field->id,
        'entity_type' => $entityType->value,
        'entity_id' => $record->id,
        'tenant_id' => $this->workspace->id,
    ]);

    ImportExecutionFixture::readyStore($this, ['Name', 'Identity'], [
        ImportExecutionFixture::row(2, ['Name' => 'Updated import record', 'Identity' => $csvValue]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Identity', target: "custom_attributes_{$fieldCode}"),
    ], $entityType);

    new ResolveMatchesJob($this->import->id)->handle();

    $row = $this->store->query()->firstOrFail();
    expect($row->match_action)->toBe(RowMatchAction::Update)
        ->and($row->matched_id)->toBe((string) $record->id);

    ImportExecutionFixture::run($this);

    expect($this->import->fresh())
        ->created_rows->toBe(0)
        ->updated_rows->toBe(1)
        ->failed_rows->toBe(0)
        ->and($record->fresh()->name)->toBe('Updated import record')
        ->and($modelClass::query()->where('workspace_id', $this->workspace->id)->count())->toBe(1);
})->with([
    'contact phone' => [ImportEntityType::People, 'phone_number', '+14155550100', '+1 415-555-0100'],
    'company domain' => [ImportEntityType::Company, 'domains', 'northline.example', 'https://www.Northline.example/pricing'],
]);

// --- Multi-Choice Merge Tests ---

it('merges multi-choice custom attribute values during update', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'merge_emails', 'email');

    $person = People::factory()->create([
        'name' => 'Merge Test',
        'workspace_id' => $this->workspace->id,
    ]);

    CustomAttributeValue::factory()->withJsonValue(['old@work.com'])->create([
        'custom_attribute_id' => $cf->id,
        'entity_type' => 'people',
        'entity_id' => $person->id,
        'tenant_id' => $this->workspace->id,
    ]);

    ImportExecutionFixture::readyStore($this, ['ID', 'Name', 'Email'], [
        ImportExecutionFixture::row(2, ['ID' => (string) $person->id, 'Name' => 'Merge Test', 'Email' => 'new@work.com'], [
            'match_action' => RowMatchAction::Update->value,
            'matched_id' => (string) $person->id,
        ]),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Email', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $import = $this->import->fresh();
    expect($import->updated_rows)->toBe(1)
        ->and($import->failed_rows)->toBe(0);

    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and(collect($cfv->json_value)->all())->toBe(['old@work.com', 'new@work.com']);
});

it('merges multi-choice custom attribute values during dedup', function (): void {
    $emailField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->id)
        ->where('entity_type', 'people')
        ->where('code', 'emails')
        ->first();

    if ($emailField === null) {
        $this->markTestSkipped('No emails custom attribute configured');
    }

    ImportExecutionFixture::readyStore($this, ['Name', 'Email'], [
        ImportExecutionFixture::row(2, ['Name' => 'Dedup A', 'Email' => 'a@test.com'], ['match_action' => RowMatchAction::Create->value]),
        ImportExecutionFixture::row(3, ['Name' => 'Dedup B', 'Email' => 'a@test.com'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Email', target: 'custom_attributes_emails'),
    ]);

    ImportExecutionFixture::run($this);

    $import = $this->import->fresh();
    expect($import->created_rows)->toBe(1)
        ->and($import->updated_rows)->toBe(1);

    $person = People::query()->where('workspace_id', $this->workspace->id)->where('name', 'Dedup B')->first();
    expect($person)->not->toBeNull();

    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $emailField->id);
    expect($cfv)->not->toBeNull()
        ->and(collect($cfv->json_value)->all())->toBe(['a@test.com']);
});

it('does not duplicate existing multi-choice values during merge', function (): void {
    $cf = ImportExecutionFixture::customAttribute($this, 'dedup_emails', 'email');

    $person = People::factory()->create([
        'name' => 'Dedup Merge',
        'workspace_id' => $this->workspace->id,
    ]);

    CustomAttributeValue::factory()->withJsonValue(['shared@work.com'])->create([
        'custom_attribute_id' => $cf->id,
        'entity_type' => 'people',
        'entity_id' => $person->id,
        'tenant_id' => $this->workspace->id,
    ]);

    ImportExecutionFixture::readyStore($this, ['ID', 'Name', 'Email'], [
        ImportExecutionFixture::row(2, ['ID' => (string) $person->id, 'Name' => 'Dedup Merge', 'Email' => 'shared@work.com, new@work.com'], [
            'match_action' => RowMatchAction::Update->value,
            'matched_id' => (string) $person->id,
        ]),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Email', target: "custom_attributes_{$cf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $import = $this->import->fresh();
    expect($import->updated_rows)->toBe(1)
        ->and($import->failed_rows)->toBe(0);

    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $cf->id);
    expect($cfv)->not->toBeNull()
        ->and(collect($cfv->json_value)->all())->toBe(['shared@work.com', 'new@work.com']);
});

it('populates matching custom attribute when auto-creating person via email MatchOrCreate', function (): void {
    $relationships = json_encode([
        ['relationship' => 'contact', 'action' => 'create', 'id' => null, 'name' => 'john@example.com', 'behavior' => MatchBehavior::MatchOrCreate->value, 'matchField' => 'custom_attributes_emails'],
    ]);

    ImportExecutionFixture::readyStore($this, ['Name', 'Contact'], [
        ImportExecutionFixture::row(2, ['Name' => 'Test Opportunity', 'Contact' => 'john@example.com'], [
            'match_action' => RowMatchAction::Create->value,
            'relationships' => $relationships,
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toEntityLink(source: 'Contact', matcherKey: 'custom_attributes_emails', entityLinkKey: 'contact'),
    ], ImportEntityType::Opportunity);

    ImportExecutionFixture::run($this);

    $person = People::query()->where('workspace_id', $this->workspace->id)->where('name', 'john@example.com')->first();
    expect($person)->not->toBeNull();

    $emailField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->id)
        ->where('entity_type', 'people')
        ->where('code', 'emails')
        ->first();

    expect($emailField)->not->toBeNull();

    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $person->id, (string) $emailField->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->json_value)->toBeInstanceOf(Collection::class)
        ->and($cfv->json_value->all())->toBe(['john@example.com']);
});

it('populates matching custom attribute when auto-creating company via domain MatchOrCreate', function (): void {
    $relationships = json_encode([
        ['relationship' => 'company', 'action' => 'create', 'id' => null, 'name' => 'example.com', 'behavior' => MatchBehavior::MatchOrCreate->value, 'matchField' => 'custom_attributes_domains'],
    ]);

    ImportExecutionFixture::readyStore($this, ['Name', 'Company'], [
        ImportExecutionFixture::row(2, ['Name' => 'John Doe', 'Company' => 'example.com'], [
            'match_action' => RowMatchAction::Create->value,
            'relationships' => $relationships,
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toEntityLink(source: 'Company', matcherKey: 'custom_attributes_domains', entityLinkKey: 'company'),
    ]);

    ImportExecutionFixture::run($this);

    $company = Company::query()->where('workspace_id', $this->workspace->id)->where('name', 'example.com')->first();
    expect($company)->not->toBeNull();

    $domainField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->id)
        ->where('entity_type', 'company')
        ->where('code', 'domains')
        ->first();

    expect($domainField)->not->toBeNull();

    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $company->id, (string) $domainField->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->json_value)->toBeInstanceOf(Collection::class)
        ->and($cfv->json_value->all())->toBe(['example.com']);
});

it('stores an auto-created company domain in its canonical form and matches it on re-import', function (string $csvCell): void {
    $importCompanyRow = function (string $cell): void {
        $column = ColumnData::toEntityLink(source: 'Company', matcherKey: 'custom_attributes_domains', entityLinkKey: 'company');

        ImportExecutionFixture::readyStore($this, ['Name', 'Company'], [
            ImportExecutionFixture::row(2, ['Name' => 'John Doe', 'Company' => $cell], ['match_action' => RowMatchAction::Create->value]),
        ], [
            ColumnData::toField(source: 'Name', target: 'name'),
            $column,
        ]);

        (new ValidateColumnJob($this->import->id, $column))->handle();

        ImportExecutionFixture::run($this);
    };

    $importCompanyRow($csvCell);
    $firstImport = $this->import;

    $importCompanyRow($csvCell);
    ImportStore::delete($firstImport->id);
    $firstImport->delete();

    $companies = Company::query()->where('workspace_id', $this->workspace->id)->get();
    $domainField = WorkspaceCustomAttribute::byCode($this->workspace->id, 'company', 'domains');

    expect($companies)->toHaveCount(1)
        ->and(People::query()->where('workspace_id', $this->workspace->id)->where('company_id', $companies->first()->id)->count())->toBe(2)
        ->and(collect(ImportExecutionFixture::customAttributeValue($this, (string) $companies->first()->id, (string) $domainField->id)->json_value)->all())->toBe(['acme.com']);
})->with([
    'url with path' => 'https://www.Acme.com/pricing',
    'bare host' => 'acme.com',
]);

it('does not populate custom attribute when auto-creating via name matcher', function (): void {
    $relationships = json_encode([
        ['relationship' => 'company', 'action' => 'create', 'id' => null, 'name' => 'New Corp', 'behavior' => MatchBehavior::Create->value, 'matchField' => 'name'],
    ]);

    ImportExecutionFixture::readyStore($this, ['Name', 'Company'], [
        ImportExecutionFixture::row(2, ['Name' => 'John Doe', 'Company' => 'New Corp'], [
            'match_action' => RowMatchAction::Create->value,
            'relationships' => $relationships,
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toEntityLink(source: 'Company', matcherKey: 'name', entityLinkKey: 'company'),
    ]);

    $cfCountBefore = DB::table(config('custom-attributes.database.table_names.custom_attribute_values'))->count();

    ImportExecutionFixture::run($this);

    $company = Company::query()->where('workspace_id', $this->workspace->id)->where('name', 'New Corp')->first();
    expect($company)->not->toBeNull();

    $cfCountAfter = DB::table(config('custom-attributes.database.table_names.custom_attribute_values'))->count();
    expect($cfCountAfter)->toBe($cfCountBefore);
});

it('deduplicates auto-created records while still populating matching custom attribute', function (): void {
    $relationships = json_encode([
        ['relationship' => 'contact', 'action' => 'create', 'id' => null, 'name' => 'jane@example.com', 'behavior' => MatchBehavior::MatchOrCreate->value, 'matchField' => 'custom_attributes_emails'],
    ]);

    ImportExecutionFixture::readyStore($this, ['Name', 'Contact'], [
        ImportExecutionFixture::row(2, ['Name' => 'Opp One', 'Contact' => 'jane@example.com'], [
            'match_action' => RowMatchAction::Create->value,
            'relationships' => $relationships,
        ]),
        ImportExecutionFixture::row(3, ['Name' => 'Opp Two', 'Contact' => 'jane@example.com'], [
            'match_action' => RowMatchAction::Create->value,
            'relationships' => $relationships,
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toEntityLink(source: 'Contact', matcherKey: 'custom_attributes_emails', entityLinkKey: 'contact'),
    ], ImportEntityType::Opportunity);

    ImportExecutionFixture::run($this);

    $people = People::query()->where('workspace_id', $this->workspace->id)->where('name', 'jane@example.com')->get();
    expect($people)->toHaveCount(1);

    $emailField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->id)
        ->where('entity_type', 'people')
        ->where('code', 'emails')
        ->first();

    $cfv = ImportExecutionFixture::customAttributeValue($this, (string) $people->first()->id, (string) $emailField->id);
    expect($cfv)->not->toBeNull()
        ->and($cfv->json_value->all())->toBe(['jane@example.com']);
});

it('does not auto-create record for custom attribute entity link', function (): void {
    $recordCf = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->id)
        ->where('entity_type', 'people')
        ->where('type', 'record')
        ->first();

    if ($recordCf === null) {
        $this->markTestSkipped('No record-type custom attribute configured for people');
    }

    $companyCountBefore = Company::query()->where('workspace_id', $this->workspace->id)->count();

    $relationships = json_encode([
        ['relationship' => "cf_{$recordCf->code}", 'action' => 'create', 'id' => null, 'name' => 'Nonexistent Corp', 'behavior' => MatchBehavior::MatchOrCreate->value],
    ]);

    ImportExecutionFixture::readyStore($this, ['Name', 'Related Company'], [
        ImportExecutionFixture::row(2, ['Name' => 'Test Person', 'Related Company' => 'Nonexistent Corp'], [
            'match_action' => RowMatchAction::Create->value,
            'relationships' => $relationships,
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toEntityLink(source: 'Related Company', matcherKey: 'name', entityLinkKey: "cf_{$recordCf->code}"),
    ]);

    ImportExecutionFixture::run($this);

    $companyCountAfter = Company::query()->where('workspace_id', $this->workspace->id)->count();
    expect($companyCountAfter)->toBe($companyCountBefore);
});

// --- Unique Custom Attribute Value Tests ---

it('fails an update row whose unique value another record already holds', function (ImportEntityType $entityType, string $fieldCode, string $value): void {
    $modelClass = $entityType->importer((string) $this->workspace->id)->modelClass();
    $field = WorkspaceCustomAttribute::byCode($this->workspace->id, $entityType->value, $fieldCode);

    $holder = $modelClass::factory()->create(['workspace_id' => $this->workspace->id]);
    $target = $modelClass::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Untouched']);

    CustomAttributeValue::factory()->withJsonValue([$value])->create([
        'custom_attribute_id' => $field->id,
        'entity_type' => $entityType->value,
        'entity_id' => $holder->id,
        'tenant_id' => $this->workspace->id,
    ]);

    ImportExecutionFixture::readyStore($this, ['ID', 'Name', 'Identity'], [
        ImportExecutionFixture::row(2, ['ID' => (string) $target->id, 'Name' => 'Renamed', 'Identity' => $value], [
            'match_action' => RowMatchAction::Update->value,
            'matched_id' => (string) $target->id,
        ]),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Identity', target: "custom_attributes_{$fieldCode}"),
    ], $entityType);

    ImportExecutionFixture::run($this);

    $import = $this->import->fresh();

    expect($import)
        ->updated_rows->toBe(0)
        ->failed_rows->toBe(1)
        ->and($import->failedRows()->sole()->validation_error)->toContain($value)
        ->and($target->fresh()->name)->toBe('Untouched')
        ->and(ImportExecutionFixture::customAttributeValue($this, (string) $target->id, (string) $field->id))->toBeNull();
})->with([
    'person email' => [ImportEntityType::People, 'emails', 'maya@northline.example'],
    'company domain' => [ImportEntityType::Company, 'domains', 'northline.example'],
]);

it('fails a create row whose unique value a stored record already holds', function (string $csvValue): void {
    $field = WorkspaceCustomAttribute::byCode($this->workspace->id, 'company', 'domains');
    $holder = Company::factory()->create(['workspace_id' => $this->workspace->id]);

    CustomAttributeValue::factory()->withJsonValue(['northline.example'])->create([
        'custom_attribute_id' => $field->id,
        'entity_type' => 'company',
        'entity_id' => $holder->id,
        'tenant_id' => $this->workspace->id,
    ]);

    ImportExecutionFixture::readyStore($this, ['Name', 'Domain'], [
        ImportExecutionFixture::row(2, ['Name' => 'Northline Copy', 'Domain' => $csvValue], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Domain', target: 'custom_attributes_domains'),
    ], ImportEntityType::Company);

    ImportExecutionFixture::run($this);

    expect($this->import->fresh())
        ->created_rows->toBe(0)
        ->failed_rows->toBe(1)
        ->and(Company::query()->where('workspace_id', $this->workspace->id)->where('name', 'Northline Copy')->exists())->toBeFalse();
})->with([
    'same spelling' => ['northline.example'],
    'another spelling' => ['https://www.Northline.example/pricing'],
    'beside a free value' => ['free.example, northline.example'],
]);

it('fails the second row when two rows matched by ID carry one unique value', function (): void {
    $field = WorkspaceCustomAttribute::byCode($this->workspace->id, 'company', 'domains');
    [$first, $second] = Company::factory()->count(2)->create(['workspace_id' => $this->workspace->id])->all();

    ImportExecutionFixture::readyStore($this, ['ID', 'Domain'], [
        ImportExecutionFixture::row(2, ['ID' => (string) $first->id, 'Domain' => 'northline.example'], [
            'match_action' => RowMatchAction::Update->value,
            'matched_id' => (string) $first->id,
        ]),
        ImportExecutionFixture::row(3, ['ID' => (string) $second->id, 'Domain' => 'www.northline.example'], [
            'match_action' => RowMatchAction::Update->value,
            'matched_id' => (string) $second->id,
        ]),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'Domain', target: 'custom_attributes_domains'),
    ], ImportEntityType::Company);

    ImportExecutionFixture::run($this);

    expect($this->import->fresh())
        ->updated_rows->toBe(1)
        ->failed_rows->toBe(1)
        ->and(ImportExecutionFixture::customAttributeValue($this, (string) $first->id, (string) $field->id)->json_value->all())->toBe(['northline.example'])
        ->and(ImportExecutionFixture::customAttributeValue($this, (string) $second->id, (string) $field->id))->toBeNull();
});

it('keeps a unique value on the record that already holds it', function (): void {
    $field = WorkspaceCustomAttribute::byCode($this->workspace->id, 'company', 'domains');
    $holder = Company::factory()->create(['workspace_id' => $this->workspace->id]);

    CustomAttributeValue::factory()->withJsonValue(['northline.example'])->create([
        'custom_attribute_id' => $field->id,
        'entity_type' => 'company',
        'entity_id' => $holder->id,
        'tenant_id' => $this->workspace->id,
    ]);

    ImportExecutionFixture::readyStore($this, ['ID', 'Name', 'Domain'], [
        ImportExecutionFixture::row(2, ['ID' => (string) $holder->id, 'Name' => 'Northline', 'Domain' => 'northline.example, northline.test'], [
            'match_action' => RowMatchAction::Update->value,
            'matched_id' => (string) $holder->id,
        ]),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Domain', target: 'custom_attributes_domains'),
    ], ImportEntityType::Company);

    ImportExecutionFixture::run($this);

    expect($this->import->fresh())
        ->updated_rows->toBe(1)
        ->failed_rows->toBe(0)
        ->and(ImportExecutionFixture::customAttributeValue($this, (string) $holder->id, (string) $field->id)->json_value->all())->toBe(['northline.example', 'northline.test']);
});

it('checks a unique value against the import workspace when no panel tenant is set', function (): void {
    $field = WorkspaceCustomAttribute::byCode($this->workspace->id, 'company', 'domains');
    $holder = Company::factory()->create(['workspace_id' => $this->workspace->id]);

    CustomAttributeValue::factory()->withJsonValue(['northline.example'])->create([
        'custom_attribute_id' => $field->id,
        'entity_type' => 'company',
        'entity_id' => $holder->id,
        'tenant_id' => $this->workspace->id,
    ]);

    ImportExecutionFixture::readyStore($this, ['Name', 'Domain'], [
        ImportExecutionFixture::row(2, ['Name' => 'Northline Copy', 'Domain' => 'northline.example'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Domain', target: 'custom_attributes_domains'),
    ], ImportEntityType::Company);

    Filament::setTenant(null);

    ImportExecutionFixture::run($this);

    expect($this->import->fresh())
        ->created_rows->toBe(0)
        ->failed_rows->toBe(1);
});

it('fails every create row that repeats a unique value a stored record already holds', function (): void {
    $field = WorkspaceCustomAttribute::byCode($this->workspace->id, 'company', 'domains');
    $holder = Company::factory()->create(['workspace_id' => $this->workspace->id]);

    CustomAttributeValue::factory()->withJsonValue(['northline.example'])->create([
        'custom_attribute_id' => $field->id,
        'entity_type' => 'company',
        'entity_id' => $holder->id,
        'tenant_id' => $this->workspace->id,
    ]);

    ImportExecutionFixture::readyStore($this, ['Name', 'Domain'], [
        ImportExecutionFixture::row(2, ['Name' => 'Northline Copy', 'Domain' => 'northline.example'], ['match_action' => RowMatchAction::Create->value]),
        ImportExecutionFixture::row(3, ['Name' => 'Northline Again', 'Domain' => 'northline.example'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Domain', target: 'custom_attributes_domains'),
    ], ImportEntityType::Company);

    ImportExecutionFixture::run($this);

    expect($this->import->fresh())
        ->created_rows->toBe(0)
        ->skipped_rows->toBe(0)
        ->failed_rows->toBe(2);
});

it('fails a row whose unique single-value field is already stored on another record', function (string $type, string $taken, string $free): void {
    $field = ImportExecutionFixture::customAttribute($this, 'registration', $type, 'company');
    $field->update(['settings' => new CustomAttributeSettingsData(unique_per_entity_type: true)]);
    $holder = Company::factory()->create(['workspace_id' => $this->workspace->id]);

    CustomAttributeValue::factory()->create([
        'custom_attribute_id' => $field->id,
        'entity_type' => 'company',
        'entity_id' => $holder->id,
        'tenant_id' => $this->workspace->id,
        $field->getValueColumn() => $taken,
    ]);

    ImportExecutionFixture::readyStore($this, ['Name', 'Registration'], [
        ImportExecutionFixture::row(2, ['Name' => 'Northline Copy', 'Registration' => $taken], ['match_action' => RowMatchAction::Create->value]),
        ImportExecutionFixture::row(3, ['Name' => 'Southline', 'Registration' => $free], ['match_action' => RowMatchAction::Create->value]),
        ImportExecutionFixture::row(4, ['Name' => 'Southline Copy', 'Registration' => $free], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Registration', target: 'custom_attributes_registration'),
    ], ImportEntityType::Company);

    ImportExecutionFixture::run($this);

    $import = $this->import->fresh();

    expect($import)
        ->created_rows->toBe(1)
        ->failed_rows->toBe(2)
        ->and($import->failedRows()->pluck('validation_error')->implode(' '))->toContain($taken, $free)
        ->and(Company::query()->where('workspace_id', $this->workspace->id)->whereIn('name', ['Northline Copy', 'Southline Copy'])->exists())->toBeFalse();
})->with([
    'text' => ['text', 'DE811907980', 'DE129273398'],
    'number' => ['number', '4471', '9920'],
]);

it('looks up stored unique values once per chunk rather than once per row', function (): void {
    ImportExecutionFixture::readyStore($this, ['Name', 'Domain'], collect(range(1, 6))->map(
        fn (int $number): array => ImportExecutionFixture::row($number + 1, ['Name' => "Company {$number}", 'Domain' => "https://www.Company{$number}.example/pricing, company{$number}.test"], ['match_action' => RowMatchAction::Create->value]),
    )->all(), [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Domain', target: 'custom_attributes_domains'),
    ], ImportEntityType::Company);

    $lookups = 0;
    DB::listen(function (QueryExecuted $query) use (&$lookups): void {
        $lookups += (int) preg_match('/from "?custom_attribute_values.*custom_attribute_id/is', $query->sql);
    });

    ImportExecutionFixture::run($this);

    expect($this->import->fresh()->created_rows)->toBe(6)
        ->and($lookups)->toBe(1);
});

it('lets a record keep a unique value it already shares with another record', function (): void {
    $field = WorkspaceCustomAttribute::byCode($this->workspace->id, 'company', 'domains');
    [$target, $other] = Company::factory()->count(2)->create(['workspace_id' => $this->workspace->id])->all();

    foreach ([$target, $other] as $company) {
        CustomAttributeValue::factory()->withJsonValue(['northline.example'])->create([
            'custom_attribute_id' => $field->id,
            'entity_type' => 'company',
            'entity_id' => $company->id,
            'tenant_id' => $this->workspace->id,
        ]);
    }

    ImportExecutionFixture::readyStore($this, ['ID', 'Name', 'Domain'], [
        ImportExecutionFixture::row(2, ['ID' => (string) $target->id, 'Name' => 'Northline', 'Domain' => 'northline.example'], [
            'match_action' => RowMatchAction::Update->value,
            'matched_id' => (string) $target->id,
        ]),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Domain', target: 'custom_attributes_domains'),
    ], ImportEntityType::Company);

    ImportExecutionFixture::run($this);

    expect($this->import->fresh())
        ->updated_rows->toBe(1)
        ->failed_rows->toBe(0)
        ->and($target->fresh()->name)->toBe('Northline');
});

it('creates a record with a unique value only a deleted record holds', function (): void {
    $field = WorkspaceCustomAttribute::byCode($this->workspace->id, 'company', 'domains');
    $deleted = Company::factory()->create(['workspace_id' => $this->workspace->id]);

    CustomAttributeValue::factory()->withJsonValue(['northline.example'])->create([
        'custom_attribute_id' => $field->id,
        'entity_type' => 'company',
        'entity_id' => $deleted->id,
        'tenant_id' => $this->workspace->id,
    ]);

    $deleted->delete();

    ImportExecutionFixture::readyStore($this, ['Name', 'Domain'], [
        ImportExecutionFixture::row(2, ['Name' => 'Northline', 'Domain' => 'northline.example'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Domain', target: 'custom_attributes_domains'),
    ], ImportEntityType::Company);

    ImportExecutionFixture::run($this);

    expect($this->import->fresh())
        ->created_rows->toBe(1)
        ->failed_rows->toBe(0);
});

it('frees a unique value for a later chunk once an earlier chunk replaced it', function (): void {
    $field = ImportExecutionFixture::customAttribute($this, 'registration', 'text', 'company');
    $field->update(['settings' => new CustomAttributeSettingsData(unique_per_entity_type: true)]);
    [$first, $second] = Company::factory()->count(2)->create(['workspace_id' => $this->workspace->id])->all();

    $update = fn (int $number, Company $company, string $registration): array => ImportExecutionFixture::row($number, ['ID' => (string) $company->id, 'Registration' => $registration], [
        'match_action' => RowMatchAction::Update->value,
        'matched_id' => (string) $company->id,
    ]);
    $skipped = fn (int $from, int $to): array => array_map(
        fn (int $number): array => ImportExecutionFixture::row($number, ['ID' => '', 'Registration' => ''], ['match_action' => RowMatchAction::Skip->value]),
        range($from, $to),
    );

    ImportExecutionFixture::readyStore($this, ['ID', 'Registration'], [
        $update(2, $first, 'DE811907980'),
        ...$skipped(3, 501),
        $update(502, $first, 'DE129273398'),
        ...$skipped(503, 1001),
        $update(1002, $second, 'DE811907980'),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'Registration', target: 'custom_attributes_registration'),
    ], ImportEntityType::Company);

    ImportExecutionFixture::run($this);

    expect($this->import->fresh())
        ->updated_rows->toBe(3)
        ->failed_rows->toBe(0)
        ->and(ImportExecutionFixture::customAttributeValue($this, (string) $second->id, (string) $field->id)->getAttribute($field->getValueColumn()))->toBe('DE811907980');
});
