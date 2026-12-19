<?php

declare(strict_types=1);

use App\Events\WorkspaceCreated;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeLink;
use App\Models\CustomAttributeValue;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Event;
use Laravel\Jetstream\Events\TeamCreated;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\RowMatchAction;
use Relaticle\ImportWizard\Importers\BaseImporter;
use Relaticle\ImportWizard\Jobs\ExecuteImportJob;
use Relaticle\ImportWizard\Jobs\ValidateColumnJob;
use Relaticle\ImportWizard\Store\ImportStore;
use Relaticle\ImportWizard\Support\EntityLinkValidator;
use Tests\Helpers\ImportExecutionFixture;
use Tests\Helpers\RecordFieldFixture;

mutates(ExecuteImportJob::class, BaseImporter::class, ValidateColumnJob::class, EntityLinkValidator::class);

beforeEach(function (): void {
    Event::fake()->except([TeamCreated::class, WorkspaceCreated::class]);

    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;

    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());

    $this->field = RecordFieldFixture::paired($this->workspace, 'people', 'company', 'employer', 'staff', RelationshipCardinality::ManyToOne)[0];
    $this->company = Company::factory()->for($this->workspace)->create(['name' => 'Acme Robotics']);
});

afterEach(function (): void {
    if (isset($this->import)) {
        ImportStore::delete($this->import->id);
        $this->import->delete();
    }
});

it('links a record through a relationship column and stamps the import as its source', function (): void {
    $relationships = json_encode([
        ['relationship' => 'custom_attributes_employer', 'action' => 'update', 'id' => (string) $this->company->id, 'name' => null],
    ]);

    ImportExecutionFixture::readyStore($this, ['Name', 'Employer'], [
        ImportExecutionFixture::row(2, ['Name' => 'Alice Doe', 'Employer' => 'Acme Robotics'], [
            'match_action' => RowMatchAction::Create->value,
            'relationships' => $relationships,
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toEntityLink(source: 'Employer', matcherKey: 'name', entityLinkKey: 'custom_attributes_employer'),
    ]);

    ImportExecutionFixture::run($this);

    $person = People::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $this->workspace->id)->where('name', 'Alice Doe')->firstOrFail();
    $link = CustomAttributeLink::query()->sole();

    expect($link->from_entity_id)->toBe($person->getKey())
        ->and($link->to_entity_id)->toBe($this->company->getKey())
        ->and($link->source)->toBe(WriteSource::Import)
        ->and($link->created_by_id)->toBe($this->user->getKey())
        ->and($person->getCustomAttributeValue($this->field))->toBe([(string) $this->company->getKey()]);
});

function importPartnersByDomain(object $test, string $cell): Opportunity
{
    $column = ColumnData::toEntityLink(source: 'Partner companies', matcherKey: 'custom_attributes_domains', entityLinkKey: 'custom_attributes_partner_companies');

    ImportExecutionFixture::readyStore($test, ['Name', 'Partner companies'], [
        ImportExecutionFixture::row(2, ['Name' => 'Loop Domain Deal', 'Partner companies' => $cell], [
            'match_action' => RowMatchAction::Create->value,
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        $column,
    ], ImportEntityType::Opportunity);

    (new ValidateColumnJob($test->import->id, $column))->handle();
    ImportExecutionFixture::run($test);

    return Opportunity::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $test->workspace->id)->where('name', 'Loop Domain Deal')->sole();
}

function companyWithDomain(object $test, string $name, string $domain): Company
{
    $company = Company::factory()->for($test->workspace)->create(['name' => $name]);
    $domains = CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $test->workspace->id)->where('entity_type', 'company')->where('code', 'domains')->sole();

    CustomAttributeValue::forceCreate(['custom_attribute_id' => $domains->id, 'entity_type' => 'company', 'entity_id' => $company->id, 'tenant_id' => $test->workspace->id, 'json_value' => [$domain]]);

    return $company;
}

it('links every company a domain cell names to a many-to-many record field, in cell order', function (): void {
    $partners = RecordFieldFixture::record($this->workspace, 'opportunity', 'company', 'partner_companies', name: 'Partner companies');
    $apple = companyWithDomain($this, 'Apple', 'apple.com');
    $airbnb = companyWithDomain($this, 'Airbnb', 'airbnb.com');

    $opportunity = importPartnersByDomain($this, 'airbnb.com, apple.com');

    $links = CustomAttributeLink::query()->where('from_entity_id', $opportunity->getKey())->orderBy('sort_order')->get();

    expect($links->pluck('to_entity_id')->all())->toBe([$airbnb->getKey(), $apple->getKey()])
        ->and($links->pluck('source')->unique()->all())->toBe([WriteSource::Import])
        ->and($opportunity->getCustomAttributeValue($partners))->toBe([(string) $airbnb->getKey(), (string) $apple->getKey()])
        ->and(ImportExecutionFixture::freshStore($this)->query()->sole()->hasValidationError('Partner companies'))->toBeFalse();
});

it('reads a comma-separated cell as one value on a single-valued record field and still imports the row', function (): void {
    $partner = RecordFieldFixture::record($this->workspace, 'opportunity', 'company', 'partner_companies', RelationshipCardinality::ManyToOne, name: 'Partner companies');
    companyWithDomain($this, 'Apple', 'apple.com');
    companyWithDomain($this, 'Airbnb', 'airbnb.com');

    $opportunity = importPartnersByDomain($this, 'airbnb.com, apple.com');

    expect($opportunity->getCustomAttributeValue($partner))->toBe([])
        ->and(ImportExecutionFixture::freshStore($this)->query()->sole()->hasValidationError('Partner companies'))->toBeTrue()
        ->and($this->import->fresh()->failed_rows)->toBe(0);
});

it('links the company a single domain cell names to a many-to-many record field', function (): void {
    $partners = RecordFieldFixture::record($this->workspace, 'opportunity', 'company', 'partner_companies', name: 'Partner companies');
    $apple = companyWithDomain($this, 'Apple', 'apple.com');

    $opportunity = importPartnersByDomain($this, 'apple.com');

    $link = CustomAttributeLink::query()->where('from_entity_id', $opportunity->getKey())->sole();

    expect($link->to_entity_id)->toBe($apple->getKey())
        ->and($link->source)->toBe(WriteSource::Import)
        ->and($link->created_by_id)->toBe($this->user->getKey())
        ->and($opportunity->getCustomAttributeValue($partners))->toBe([(string) $apple->getKey()]);
});

it('creates and links the company a domain cell names when none holds that domain', function (): void {
    $partners = RecordFieldFixture::record($this->workspace, 'opportunity', 'company', 'partner_companies', name: 'Partner companies');
    $apple = companyWithDomain($this, 'Apple', 'apple.com');

    $opportunity = importPartnersByDomain($this, 'apple.com, newco.com');

    $newco = companyNamed($this, 'newco.com');
    $domains = CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $this->workspace->id)->where('entity_type', 'company')->where('code', 'domains')->sole();

    expect($opportunity->getCustomAttributeValue($partners))->toBe([(string) $apple->getKey(), (string) $newco->getKey()])
        ->and($newco->getCustomAttributeValue($domains))->toBe(['newco.com'])
        ->and(ImportExecutionFixture::freshStore($this)->query()->sole()->hasValidationError('Partner companies'))->toBeFalse()
        ->and($this->import->fresh()->only(['created_rows', 'failed_rows']))->toBe(['created_rows' => 1, 'failed_rows' => 0]);
});

function importNoteCompaniesByDomain(object $test, string $cell): Note
{
    $column = ColumnData::toEntityLink(source: 'Companies', matcherKey: 'custom_attributes_domains', entityLinkKey: 'companies');

    ImportExecutionFixture::readyStore($test, ['Title', 'Companies'], [
        ImportExecutionFixture::row(2, ['Title' => 'Domain Note', 'Companies' => $cell], [
            'match_action' => RowMatchAction::Create->value,
        ]),
    ], [
        ColumnData::toField(source: 'Title', target: 'title'),
        $column,
    ], ImportEntityType::Note);

    (new ValidateColumnJob($test->import->id, $column))->handle();
    ImportExecutionFixture::run($test);

    return Note::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $test->workspace->id)->where('title', 'Domain Note')->sole();
}

function companyNamed(object $test, string $name): Company
{
    return Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $test->workspace->id)->where('name', $name)->sole();
}

it('creates the companies a multi-value cell names beside the ones it matches', function (): void {
    $airbnb = companyWithDomain($this, 'Airbnb', 'airbnb.com');

    $note = importNoteCompaniesByDomain($this, 'airbnb.com, newco.com');

    expect($note->companies()->withoutGlobalScope(WorkspaceScope::class)->pluck('companies.id')->all())
        ->toEqualCanonicalizing([$airbnb->getKey(), companyNamed($this, 'newco.com')->getKey()]);
});

it('creates every company a multi-value cell names when none exists yet', function (): void {
    $note = importNoteCompaniesByDomain($this, 'first.com, second.com');

    expect($note->companies()->withoutGlobalScope(WorkspaceScope::class)->pluck('companies.id')->all())
        ->toEqualCanonicalizing([companyNamed($this, 'first.com')->getKey(), companyNamed($this, 'second.com')->getKey()]);
});

function updatePersonLinkByImport(object $test, People $person, string $linkKey, Company $company): void
{
    ImportExecutionFixture::readyStore($test, ['Name', 'Company'], [
        ImportExecutionFixture::row(2, ['Name' => $person->name, 'Company' => $company->name], [
            'match_action' => RowMatchAction::Update->value,
            'matched_id' => (string) $person->id,
            'relationships' => json_encode([
                ['relationship' => $linkKey, 'action' => 'update', 'id' => (string) $company->id, 'name' => null],
            ]),
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toEntityLink(source: 'Company', matcherKey: 'name', entityLinkKey: $linkKey),
    ]);

    ImportExecutionFixture::run($test);
}

it('adds the companies an update import names to the links a many-valued field already holds', function (): void {
    $partners = RecordFieldFixture::record($this->workspace, 'people', 'company', 'partners');
    $globex = Company::factory()->for($this->workspace)->create(['name' => 'Globex']);
    $person = People::factory()->for($this->workspace)->create(['name' => 'Alice Doe']);
    resolve(CurrentWorkspace::class)->within($this->workspace, fn () => $person->saveCustomAttributeValue($partners, [(string) $this->company->id]));

    updatePersonLinkByImport($this, $person, 'custom_attributes_partners', $globex);

    expect($person->fresh()->getCustomAttributeValue($partners))
        ->toBe([(string) $this->company->id, (string) $globex->id]);
});

it('replaces the company an update import names on a single-valued link field', function (): void {
    $globex = Company::factory()->for($this->workspace)->create(['name' => 'Globex']);
    $person = People::factory()->for($this->workspace)->create(['name' => 'Alice Doe']);
    resolve(CurrentWorkspace::class)->within($this->workspace, fn () => $person->saveCustomAttributeValue($this->field, [(string) $this->company->id]));

    updatePersonLinkByImport($this, $person, 'custom_attributes_employer', $globex);

    expect($person->fresh()->getCustomAttributeValue($this->field))->toBe([(string) $globex->id]);
});

it('leaves no attribute value behind for a row whose link write fails', function (): void {
    $nickname = ImportExecutionFixture::customAttribute($this, 'nickname', 'text');
    $relationships = json_encode([
        ['relationship' => 'custom_attributes_employer', 'action' => 'update', 'id' => (string) $this->company->id, 'name' => null],
    ]);
    $this->company->delete();

    ImportExecutionFixture::readyStore($this, ['Name', 'Nickname', 'Employer'], [
        ImportExecutionFixture::row(2, ['Name' => 'Alice Doe', 'Nickname' => 'Ali', 'Employer' => 'Acme Robotics'], [
            'match_action' => RowMatchAction::Create->value,
            'relationships' => $relationships,
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Nickname', target: 'custom_attributes_nickname'),
        ColumnData::toEntityLink(source: 'Employer', matcherKey: 'name', entityLinkKey: 'custom_attributes_employer'),
    ]);

    ImportExecutionFixture::run($this);

    expect($this->import->fresh()->failed_rows)->toBe(1)
        ->and(People::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $this->workspace->id)->exists())->toBeFalse()
        ->and(CustomAttributeValue::query()->withoutGlobalScopes()->where('custom_attribute_id', $nickname->id)->exists())->toBeFalse();
});
