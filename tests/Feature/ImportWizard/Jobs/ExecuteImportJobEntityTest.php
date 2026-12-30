<?php

declare(strict_types=1);

use App\Actions\Onboarding\ApplyStagePreset;
use App\Enums\CreationSource;
use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\OnboardingUseCase;
use App\Events\WorkspaceCreated;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use Filament\Events\TenantSet;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Support\Facades\Event;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\RowMatchAction;
use Relaticle\ImportWizard\Jobs\ExecuteImportJob;
use Relaticle\ImportWizard\Jobs\ValidateColumnJob;
use Relaticle\ImportWizard\Store\ImportStore;
use Relaticle\ImportWizard\Support\EntityLinkResolver;
use Tests\Helpers\ImportExecutionFixture;

mutates(ExecuteImportJob::class, EntityLinkResolver::class);

beforeEach(function (): void {
    Event::fake()->except([WorkspaceCreated::class, Authenticated::class, TenantSet::class]);

    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;

    Filament::setTenant($this->workspace);
});

afterEach(function (): void {
    if (isset($this->import)) {
        ImportStore::delete($this->import->id);
        $this->import->delete();
    }
});

// --- Entity-Specific Importer Tests ---

it('imports company with account_owner resolved by email via entity link', function (): void {
    $owner = User::factory()->create();
    $this->workspace->users()->attach($owner, ['role' => 'member']);

    $relationships = json_encode([
        ['relationship' => 'account_owner', 'action' => 'update', 'id' => (string) $owner->id, 'name' => null],
    ]);

    ImportExecutionFixture::readyStore($this, ['Name', 'Owner Email'], [
        ImportExecutionFixture::row(2, ['Name' => 'Test Corp', 'Owner Email' => $owner->email], [
            'match_action' => RowMatchAction::Create->value,
            'relationships' => $relationships,
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toEntityLink(source: 'Owner Email', matcherKey: 'email', entityLinkKey: 'account_owner'),
    ], ImportEntityType::Company);

    ImportExecutionFixture::run($this);

    $company = Company::where('workspace_id', $this->workspace->id)->where('name', 'Test Corp')->first();
    expect($company)->not->toBeNull()
        ->and((string) $company->account_owner_id)->toBe((string) $owner->id);
});

it('ignores a relationship key mapped as a plain field', function (ImportEntityType $entityType, string $foreignKey): void {
    $outsider = User::factory()->withWorkspace()->create();
    $foreignCompany = Company::factory()->create(['workspace_id' => $outsider->currentWorkspace->getKey()]);
    $record = $entityType === ImportEntityType::People
        ? People::factory()->create(['workspace_id' => $this->workspace->getKey(), 'company_id' => null])
        : Company::factory()->create(['workspace_id' => $this->workspace->getKey(), 'account_owner_id' => null]);
    $foreignId = $entityType === ImportEntityType::People ? $foreignCompany->getKey() : $outsider->getKey();

    ImportExecutionFixture::readyStore($this, ['ID', 'Name', 'Link'], [
        ImportExecutionFixture::row(2, ['ID' => $record->getKey(), 'Name' => 'Renamed', 'Link' => $foreignId], [
            'match_action' => RowMatchAction::Update->value,
            'matched_id' => $record->getKey(),
        ]),
    ], [
        ColumnData::toField(source: 'ID', target: 'id'),
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'Link', target: $foreignKey),
    ], $entityType);

    ImportExecutionFixture::run($this);

    expect($record->refresh()->name)->toBe('Renamed')
        ->and($record->getAttribute($foreignKey))->toBeNull();
})->with([
    'person company' => [ImportEntityType::People, 'company_id'],
    'company account owner' => [ImportEntityType::Company, 'account_owner_id'],
]);

it('imports company with unmatched account_owner email skipping silently', function (): void {
    ImportExecutionFixture::readyStore($this, ['Name', 'Owner Email'], [
        ImportExecutionFixture::row(2, ['Name' => 'Test Corp', 'Owner Email' => 'nonexistent@example.com'], [
            'match_action' => RowMatchAction::Create->value,
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toEntityLink(source: 'Owner Email', matcherKey: 'email', entityLinkKey: 'account_owner'),
    ], ImportEntityType::Company);

    ImportExecutionFixture::run($this);

    $company = Company::where('workspace_id', $this->workspace->id)->where('name', 'Test Corp')->first();
    expect($company)->not->toBeNull()
        ->and($company->account_owner_id)->toBeNull();
});

it('imports company with account_owner resolved for workspace owner', function (): void {
    $relationships = json_encode([
        ['relationship' => 'account_owner', 'action' => 'update', 'id' => (string) $this->user->id, 'name' => null],
    ]);

    ImportExecutionFixture::readyStore($this, ['Name', 'Owner Email'], [
        ImportExecutionFixture::row(2, ['Name' => 'Owner Corp', 'Owner Email' => $this->user->email], [
            'match_action' => RowMatchAction::Create->value,
            'relationships' => $relationships,
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toEntityLink(source: 'Owner Email', matcherKey: 'email', entityLinkKey: 'account_owner'),
    ], ImportEntityType::Company);

    ImportExecutionFixture::run($this);

    $company = Company::where('workspace_id', $this->workspace->id)->where('name', 'Owner Corp')->first();
    expect($company)->not->toBeNull()
        ->and((string) $company->account_owner_id)->toBe((string) $this->user->id);
});

it('imports task with assignee resolved by email via entity link', function (): void {
    $assignee = User::factory()->create();
    $this->workspace->users()->attach($assignee, ['role' => 'member']);

    $relationships = json_encode([
        ['relationship' => 'assignees', 'action' => 'update', 'id' => (string) $assignee->id, 'name' => null],
    ]);

    ImportExecutionFixture::readyStore($this, ['Title', 'Assignee Email'], [
        ImportExecutionFixture::row(2, ['Title' => 'Test Task', 'Assignee Email' => $assignee->email], [
            'match_action' => RowMatchAction::Create->value,
            'relationships' => $relationships,
        ]),
    ], [
        ColumnData::toField(source: 'Title', target: 'title'),
        ColumnData::toEntityLink(source: 'Assignee Email', matcherKey: 'email', entityLinkKey: 'assignees'),
    ], ImportEntityType::Task);

    ImportExecutionFixture::run($this);

    $task = Task::where('workspace_id', $this->workspace->id)->where('title', 'Test Task')->first();
    expect($task)->not->toBeNull();

    $assigneeIds = $task->assignees()->pluck('users.id')->map(fn ($id): string => (string) $id)->all();
    expect($assigneeIds)->toContain((string) $assignee->id);
});

it('imports task with unmatched assignee email skipping silently', function (): void {
    ImportExecutionFixture::readyStore($this, ['Title', 'Assignee Email'], [
        ImportExecutionFixture::row(2, ['Title' => 'Orphan Task', 'Assignee Email' => 'ghost@nowhere.com'], [
            'match_action' => RowMatchAction::Create->value,
        ]),
    ], [
        ColumnData::toField(source: 'Title', target: 'title'),
        ColumnData::toEntityLink(source: 'Assignee Email', matcherKey: 'email', entityLinkKey: 'assignees'),
    ], ImportEntityType::Task);

    ImportExecutionFixture::run($this);

    $task = Task::where('workspace_id', $this->workspace->id)->where('title', 'Orphan Task')->first();
    expect($task)->not->toBeNull()
        ->and($task->assignees()->count())->toBe(0);
});

it('imports opportunity with company and contact entity links', function (): void {
    $company = Company::factory()->create(['name' => 'Deal Corp', 'workspace_id' => $this->workspace->id]);
    $contact = People::factory()->create(['name' => 'Deal Contact', 'workspace_id' => $this->workspace->id]);

    $relationships = json_encode([
        ['relationship' => 'company', 'action' => 'update', 'id' => (string) $company->id, 'name' => null],
        ['relationship' => 'contact', 'action' => 'update', 'id' => (string) $contact->id, 'name' => null],
    ]);

    ImportExecutionFixture::readyStore($this, ['Name', 'Company', 'Contact'], [
        ImportExecutionFixture::row(2, ['Name' => 'Big Deal', 'Company' => 'Deal Corp', 'Contact' => 'Deal Contact'], [
            'match_action' => RowMatchAction::Create->value,
            'relationships' => $relationships,
        ]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toEntityLink(source: 'Company', matcherKey: 'name', entityLinkKey: 'company'),
        ColumnData::toEntityLink(source: 'Contact', matcherKey: 'name', entityLinkKey: 'contact'),
    ], ImportEntityType::Opportunity);

    ImportExecutionFixture::run($this);

    $opportunity = Opportunity::where('workspace_id', $this->workspace->id)->where('name', 'Big Deal')->first();
    expect($opportunity)->not->toBeNull()
        ->and((string) $opportunity->company_id)->toBe((string) $company->id)
        ->and((string) $opportunity->contact_id)->toBe((string) $contact->id);
});

it('imports note with polymorphic entity links to company and person', function (): void {
    $company = Company::factory()->create(['name' => 'Note Corp', 'workspace_id' => $this->workspace->id]);
    $person = People::factory()->create(['name' => 'Note Person', 'workspace_id' => $this->workspace->id]);

    $relationships = json_encode([
        ['relationship' => 'companies', 'action' => 'update', 'id' => (string) $company->id, 'name' => null],
        ['relationship' => 'people', 'action' => 'update', 'id' => (string) $person->id, 'name' => null],
    ]);

    ImportExecutionFixture::readyStore($this, ['Title', 'Company', 'Person'], [
        ImportExecutionFixture::row(2, ['Title' => 'Meeting Notes', 'Company' => 'Note Corp', 'Person' => 'Note Person'], [
            'match_action' => RowMatchAction::Create->value,
            'relationships' => $relationships,
        ]),
    ], [
        ColumnData::toField(source: 'Title', target: 'title'),
        ColumnData::toEntityLink(source: 'Company', matcherKey: 'name', entityLinkKey: 'companies'),
        ColumnData::toEntityLink(source: 'Person', matcherKey: 'name', entityLinkKey: 'people'),
    ], ImportEntityType::Note);

    ImportExecutionFixture::run($this);

    $note = Note::where('workspace_id', $this->workspace->id)->where('title', 'Meeting Notes')->first();
    expect($note)->not->toBeNull();

    expect($note->companies()->pluck('companies.id')->map(fn ($id): string => (string) $id)->all())
        ->toContain((string) $company->id);

    expect($note->people()->pluck('people.id')->map(fn ($id): string => (string) $id)->all())
        ->toContain((string) $person->id);
});

it('imports note with title field only', function (): void {
    ImportExecutionFixture::readyStore($this, ['Title'], [
        ImportExecutionFixture::row(2, ['Title' => 'Quick note'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Title', target: 'title'),
    ], ImportEntityType::Note);

    ImportExecutionFixture::run($this);

    $note = Note::where('workspace_id', $this->workspace->id)->where('title', 'Quick note')->first();
    expect($note)->not->toBeNull()
        ->and($note->creation_source)->toBe(CreationSource::IMPORT);
});

it('imports task with custom attribute values for select fields', function (): void {
    $statusCf = ImportExecutionFixture::customAttribute($this, 'task_status', 'select', 'task', ['To do', 'In progress', 'Done']);
    $priorityCf = ImportExecutionFixture::customAttribute($this, 'task_priority', 'select', 'task', ['Low', 'Medium', 'High']);
    $inProgressOption = $statusCf->options->firstWhere('name', 'In progress');
    $highOption = $priorityCf->options->firstWhere('name', 'High');

    ImportExecutionFixture::readyStore($this, ['Title', 'Status', 'Priority'], [
        ImportExecutionFixture::row(2, ['Title' => 'Urgent Task', 'Status' => 'In progress', 'Priority' => 'High'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Title', target: 'title'),
        ColumnData::toField(source: 'Status', target: "custom_attributes_{$statusCf->code}"),
        ColumnData::toField(source: 'Priority', target: "custom_attributes_{$priorityCf->code}"),
    ], ImportEntityType::Task);

    ImportExecutionFixture::run($this);

    $task = Task::where('workspace_id', $this->workspace->id)->where('title', 'Urgent Task')->first();
    expect($task)->not->toBeNull();

    $statusCfv = ImportExecutionFixture::customAttributeValue($this, (string) $task->id, (string) $statusCf->id);
    expect($statusCfv)->not->toBeNull()
        ->and($statusCfv->string_value)->toBe((string) $inProgressOption->id);

    $priorityCfv = ImportExecutionFixture::customAttributeValue($this, (string) $task->id, (string) $priorityCf->id);
    expect($priorityCfv)->not->toBeNull()
        ->and($priorityCfv->string_value)->toBe((string) $highOption->id);
});

it('imports company with custom attribute values for toggle and link', function (): void {
    $icpCf = ImportExecutionFixture::customAttribute($this, 'is_icp', 'toggle', 'company');
    $linkedinCf = ImportExecutionFixture::customAttribute($this, 'linkedin_url', 'link', 'company');

    ImportExecutionFixture::readyStore($this, ['Name', 'ICP', 'LinkedIn'], [
        ImportExecutionFixture::row(2, ['Name' => 'Great Corp', 'ICP' => 'true', 'LinkedIn' => 'https://linkedin.com/company/great'], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        ColumnData::toField(source: 'ICP', target: "custom_attributes_{$icpCf->code}"),
        ColumnData::toField(source: 'LinkedIn', target: "custom_attributes_{$linkedinCf->code}"),
    ], ImportEntityType::Company);

    ImportExecutionFixture::run($this);

    $company = Company::where('workspace_id', $this->workspace->id)->where('name', 'Great Corp')->first();
    expect($company)->not->toBeNull();

    $icpCfv = ImportExecutionFixture::customAttributeValue($this, (string) $company->id, (string) $icpCf->id);
    expect($icpCfv)->not->toBeNull()
        ->and($icpCfv->boolean_value)->toBeTrue();

    $linkedinCfv = ImportExecutionFixture::customAttributeValue($this, (string) $company->id, (string) $linkedinCf->id);
    expect($linkedinCfv)->not->toBeNull()
        ->and(collect($linkedinCfv->json_value)->all())->toBe(['https://linkedin.com/company/great']);
});

it('validates and imports opportunity stages for non-sales workspace presets', function (OnboardingUseCase $useCase): void {
    $preset = $useCase->stagePreset();
    expect($preset)->not->toBeNull();

    resolve(ApplyStagePreset::class)->execute($this->workspace, $preset, $useCase->stageCategories());

    $stageField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->id)
        ->where('entity_type', 'opportunity')
        ->where('code', OpportunityField::STAGE->value)
        ->with('options')
        ->sole();

    $stageLabel = array_key_first($preset);
    $expectedOption = $stageField->options->firstWhere('name', $stageLabel);
    expect($expectedOption)->not->toBeNull();

    $stageColumn = ColumnData::toField(source: 'Stage', target: "custom_attributes_{$stageField->code}");

    ImportExecutionFixture::readyStore($this, ['Name', 'Stage'], [
        ImportExecutionFixture::row(2, ['Name' => 'Preset Pipeline Deal', 'Stage' => $stageLabel], ['match_action' => RowMatchAction::Create->value]),
    ], [
        ColumnData::toField(source: 'Name', target: 'name'),
        $stageColumn,
    ], ImportEntityType::Opportunity);

    new ValidateColumnJob($this->import->id, $stageColumn)->handle();

    $validatedRow = ImportStore::forRead($this->import->id)->query()->where('row_number', 2)->first();
    expect($validatedRow->validation_errors)->toBeNull();

    ImportExecutionFixture::run($this);

    $opportunity = Opportunity::where('workspace_id', $this->workspace->id)
        ->where('name', 'Preset Pipeline Deal')
        ->sole();

    $stageValue = ImportExecutionFixture::customAttributeValue($this, (string) $opportunity->id, (string) $stageField->id);
    expect($stageValue)->not->toBeNull()
        ->and($stageValue->string_value)->toBe((string) $expectedOption->id);
})->with([
    'recruiting' => [OnboardingUseCase::Recruiting],
    'customer success' => [OnboardingUseCase::CustomerSuccess],
    'fundraising' => [OnboardingUseCase::Fundraising],
]);
