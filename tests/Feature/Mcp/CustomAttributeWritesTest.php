<?php

declare(strict_types=1);

use App\Enums\MediaCollection;
use App\Http\Resources\V1\Concerns\FormatsCustomAttributes;
use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\BaseCreateTool;
use App\Mcp\Tools\BaseUpdateTool;
use App\Mcp\Tools\Company\UpdateCompanyTool;
use App\Mcp\Tools\Note\CreateNoteTool;
use App\Mcp\Tools\Note\GetNoteTool;
use App\Mcp\Tools\Note\UpdateNoteTool;
use App\Mcp\Tools\Task\CreateTaskTool;
use App\Mcp\Tools\Task\GetTaskTool;
use App\Mcp\Tools\Task\ListTasksTool;
use App\Mcp\Tools\Task\UpdateTaskTool;
use App\Mcp\Tools\UploadFileTool;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeLink;
use App\Models\CustomAttributeOption;
use App\Models\Note;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Rules\ValidCustomAttributes;
use App\Support\ChecklistHtml;
use App\Support\CurrentWorkspace;
use App\Support\CustomAttributes\CustomAttributeInput;
use App\Support\CustomAttributes\CustomAttributeOptionMap;
use App\Support\CustomAttributes\RecordNameResolver;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\Helpers\LegacyCompanyDomains;
use Tests\Helpers\RecordFieldFixture;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(BaseCreateTool::class, BaseUpdateTool::class, ChecklistHtml::class, CustomAttributeInput::class, CustomAttributeOptionMap::class, ValidCustomAttributes::class, RecordNameResolver::class, FormatsCustomAttributes::class);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->personalWorkspace();
    $this->status = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'task')
        ->where('code', 'status')
        ->firstOrFail();
    TenantContextService::setTenantId($this->workspace->getKey());
    resolve(CurrentWorkspace::class)->set($this->workspace);
});

afterEach(function (): void {
    TenantContextService::setTenantId(null);
});

function statusOptionId(CustomAttribute $field, string $label): string
{
    return (string) $field->options->firstWhere('name', $label)->getKey();
}

function workspaceScopedCompanyLookups(): Collection
{
    return collect(DB::getQueryLog())->filter(
        fn (array $query): bool => str_contains($query['query'], 'from "companies"') && str_contains($query['query'], 'where "workspace_id"'),
    );
}

it('creates a task with a select value given as a label', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(CreateTaskTool::class, ['title' => 'Label write', 'custom_attributes' => ['status' => 'done']])
        ->assertOk();

    $task = Task::query()->where('title', 'Label write')->with('customAttributeValues.customAttribute.options')->firstOrFail();

    expect($task->getCustomAttributeValue($this->status))->toBe(statusOptionId($this->status, 'Done'));
});

it('creates a task with a select value given as an option id', function (): void {
    $id = statusOptionId($this->status, 'In progress');

    RelaticleServer::actingAs($this->user)
        ->tool(CreateTaskTool::class, ['title' => 'Id write', 'custom_attributes' => ['status' => $id]])
        ->assertOk();

    expect(Task::query()->where('title', 'Id write')->with('customAttributeValues.customAttribute.options')->firstOrFail()->getCustomAttributeValue($this->status))->toBe($id);
});

it('rejects an unknown label and lists the valid ones', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(CreateTaskTool::class, ['title' => 'Bad', 'custom_attributes' => ['status' => 'Blocked']])
        ->assertHasErrors()
        ->assertSee('Status: option')
        ->assertSee('To do, In progress, Done');
});

it('refuses the retired custom_fields key on create and update', function (): void {
    $task = Task::factory()->create(['workspace_id' => $this->workspace->getKey()]);

    RelaticleServer::actingAs($this->user)
        ->tool(CreateTaskTool::class, ['title' => 'Old key', 'custom_fields' => ['status' => 'done']])
        ->assertHasErrors(['custom_fields was renamed'])
        ->assertSee('custom_attributes');

    RelaticleServer::actingAs($this->user)
        ->tool(UpdateTaskTool::class, ['id' => $task->getKey(), 'custom_fields' => ['status' => 'done']])
        ->assertHasErrors(['custom_fields was renamed'])
        ->assertSee('custom_attributes');

    expect(Task::query()->where('title', 'Old key')->exists())->toBeFalse();
});

it('refuses an argument the tool does not declare instead of dropping it', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(CreateNoteTool::class, ['title' => 'Call with Ana', 'body' => '<p>Discussed pricing</p>'])
        ->assertHasErrors(['body is not an argument of this tool'])
        ->assertSee('custom_attributes');

    expect(Note::query()->where('title', 'Call with Ana')->exists())->toBeFalse();

    $note = Note::factory()->create(['workspace_id' => $this->workspace->getKey(), 'title' => 'Kept title']);

    RelaticleServer::actingAs($this->user)
        ->tool(UpdateNoteTool::class, ['id' => $note->getKey(), 'title' => 'Changed title', 'body' => '<p>Discussed pricing</p>'])
        ->assertHasErrors(['body is not an argument of this tool']);

    expect($note->refresh()->title)->toBe('Kept title');
});

it('rejects a label shared by two options and asks for the id', function (): void {
    CustomAttributeOption::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'custom_attribute_id' => $this->status->getKey(),
        'name' => 'DONE',
        'sort_order' => 99,
    ]);

    RelaticleServer::actingAs($this->user)
        ->tool(CreateTaskTool::class, ['title' => 'Ambiguous', 'custom_attributes' => ['status' => 'done']])
        ->assertHasErrors()
        ->assertSee('Status: option')
        ->assertSee('ambiguous');
});

it('rejects a nested value in a multi-select field', function (): void {
    CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'task',
        'code' => 'markets',
        'name' => 'Markets',
        'type' => 'multi-select',
        'sort_order' => 50,
        'active' => true,
        'system_defined' => false,
    ]);

    RelaticleServer::actingAs($this->user)
        ->tool(CreateTaskTool::class, ['title' => 'Nested', 'custom_attributes' => ['markets' => [['EU']]]])
        ->assertHasErrors()
        ->assertSee('Markets')
        ->assertSee('array of option labels');
});

it('updates a multi-select field from mixed labels and ids', function (): void {
    $field = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'task',
        'code' => 'markets',
        'name' => 'Markets',
        'type' => 'multi-select',
        'sort_order' => 50,
        'active' => true,
        'system_defined' => false,
    ]);
    $eu = CustomAttributeOption::query()->create(['tenant_id' => $this->workspace->getKey(), 'custom_attribute_id' => $field->getKey(), 'name' => 'EU', 'sort_order' => 1]);
    $us = CustomAttributeOption::query()->create(['tenant_id' => $this->workspace->getKey(), 'custom_attribute_id' => $field->getKey(), 'name' => 'US', 'sort_order' => 2]);
    $task = Task::factory()->create(['workspace_id' => $this->workspace->getKey()]);

    RelaticleServer::actingAs($this->user)
        ->tool(UpdateTaskTool::class, ['id' => $task->getKey(), 'custom_attributes' => ['markets' => ['eu', (string) $us->getKey()]]])
        ->assertOk();

    expect($task->fresh('customAttributeValues.customAttribute.options')->getCustomAttributeValue($field))->toBe([(string) $eu->getKey(), (string) $us->getKey()]);
});

it('clears a select field with null', function (): void {
    $task = Task::factory()->create(['workspace_id' => $this->workspace->getKey()]);
    $task->saveCustomAttributeValue($this->status, statusOptionId($this->status, 'Done'));

    RelaticleServer::actingAs($this->user)
        ->tool(UpdateTaskTool::class, ['id' => $task->getKey(), 'custom_attributes' => ['status' => null]])
        ->assertOk();

    expect($task->fresh('customAttributeValues.customAttribute.options')->getCustomAttributeValue($this->status))->toBeNull();
});

it('clears a select field sent a blank string', function (string $blank): void {
    $task = Task::factory()->create(['workspace_id' => $this->workspace->getKey()]);
    $task->saveCustomAttributeValue($this->status, statusOptionId($this->status, 'Done'));

    RelaticleServer::actingAs($this->user)
        ->tool(UpdateTaskTool::class, ['id' => $task->getKey(), 'custom_attributes' => ['status' => $blank]])
        ->assertOk();

    expect($task->fresh('customAttributeValues.customAttribute.options')->getCustomAttributeValue($this->status))->toBeNull();
})->with(['empty' => '', 'whitespace' => '  ']);

it('clears a date or date-time field sent a blank string instead of storing the current time', function (string $code, string $blank): void {
    $this->travelTo('2026-10-05 12:00:00');
    $field = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'task', 'due_date');
    $field = $code === 'due_date' ? $field : CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'task',
        'code' => $code,
        'name' => 'Starts on',
        'type' => 'date',
        'sort_order' => 99,
        'active' => true,
        'settings' => $field->settings,
    ]);
    $task = Task::factory()->create(['workspace_id' => $this->workspace->getKey()]);
    $task->saveCustomAttributeValue($field, '2026-01-15 09:00:00');

    RelaticleServer::actingAs($this->user)
        ->tool(UpdateTaskTool::class, ['id' => $task->getKey(), 'custom_attributes' => [$code => $blank]])
        ->assertOk();

    expect($task->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($field))->toBeNull();
})->with([
    'date-time, empty' => ['due_date', ''],
    'date-time, whitespace' => ['due_date', '  '],
    'date, empty' => ['starts_on', ''],
    'date, whitespace' => ['starts_on', '  '],
]);

it('clears a multi-select field sent an empty string', function (): void {
    $field = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'task',
        'code' => 'markets',
        'name' => 'Markets',
        'type' => 'multi-select',
        'sort_order' => 50,
        'active' => true,
        'system_defined' => false,
    ]);
    $eu = CustomAttributeOption::query()->create(['tenant_id' => $this->workspace->getKey(), 'custom_attribute_id' => $field->getKey(), 'name' => 'EU', 'sort_order' => 1]);
    $task = Task::factory()->create(['workspace_id' => $this->workspace->getKey()]);
    $task->saveCustomAttributeValue($field, [(string) $eu->getKey()]);

    RelaticleServer::actingAs($this->user)
        ->tool(UpdateTaskTool::class, ['id' => $task->getKey(), 'custom_attributes' => ['markets' => '']])
        ->assertOk();

    expect(blank($task->fresh('customAttributeValues.customAttribute.options')->getCustomAttributeValue($field)))->toBeTrue();
});

it('stores markdown for a rich editor field as html', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(CreateTaskTool::class, ['title' => 'Md', 'custom_attributes' => ['description' => "## Plan\n\n- call **Ada**"]])
        ->assertOk();

    $description = CustomAttribute::query()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'task')
        ->where('code', 'description')
        ->firstOrFail();
    $stored = Task::query()->where('title', 'Md')->with('customAttributeValues.customAttribute.options')->firstOrFail()->getCustomAttributeValue($description);

    expect($stored)->toContain('<h2>Plan</h2>')->toContain('<strong>Ada</strong>');
});

it('stores markdown checklist items through the create task tool', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(CreateTaskTool::class, ['title' => 'Checklist', 'custom_attributes' => ['description' => '- [ ] Call Bob']])
        ->assertOk();

    $description = CustomAttribute::query()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'task')
        ->where('code', 'description')
        ->firstOrFail();
    $stored = Task::query()->where('title', 'Checklist')->with('customAttributeValues.customAttribute.options')->firstOrFail()->getCustomAttributeValue($description);

    expect(substr_count($stored, 'data-type="taskItem"'))->toBe(1)
        ->and($stored)->toContain('data-checked="false"')
        ->toContain('<div><p>Call Bob</p></div>');
});

it('passes html through untouched for a rich editor field', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(CreateTaskTool::class, ['title' => 'Html', 'custom_attributes' => ['description' => '<p>Already <em>html</em></p>']])
        ->assertOk();

    $description = CustomAttribute::query()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'task')
        ->where('code', 'description')
        ->firstOrFail();

    expect(Task::query()->where('title', 'Html')->with('customAttributeValues.customAttribute.options')->firstOrFail()->getCustomAttributeValue($description))->toBe('<p>Already <em>html</em></p>');
});

it('escapes inline html inside markdown', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(CreateTaskTool::class, ['title' => 'Esc', 'custom_attributes' => ['description' => 'Hi <script>alert(1)</script>']])
        ->assertOk();

    $description = CustomAttribute::query()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'task')
        ->where('code', 'description')
        ->firstOrFail();

    expect(Task::query()->where('title', 'Esc')->with('customAttributeValues.customAttribute.options')->firstOrFail()->getCustomAttributeValue($description))->not->toContain('<script>');
});

it('rejects a record id from another workspace', function (): void {
    $recordField1 = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'task',
        'code' => 'related_company',
        'name' => 'Related Company',
        'type' => 'record',
        'sort_order' => 91,
        'active' => true,
        'system_defined' => false,
    ]);

    RecordFieldFixture::pointAt($recordField1, 'company');
    $otherWorkspace = User::factory()->withPersonalWorkspace()->create()->personalWorkspace();
    $foreign = Company::factory()->create(['workspace_id' => $otherWorkspace->getKey()]);

    RelaticleServer::actingAs($this->user)
        ->tool(CreateTaskTool::class, ['title' => 'Foreign', 'custom_attributes' => ['related_company' => [$foreign->getKey()]]])
        ->assertHasErrors()
        ->assertSee('do not belong to this workspace');
});

it('accepts a record id from the caller workspace', function (): void {
    $field = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'task',
        'code' => 'related_company',
        'name' => 'Related Company',
        'type' => 'record',
        'sort_order' => 91,
        'active' => true,
        'system_defined' => false,
    ]);

    RecordFieldFixture::pointAt($field, 'company');
    $own = Company::factory()->create(['workspace_id' => $this->workspace->getKey()]);

    RelaticleServer::actingAs($this->user)
        ->tool(CreateTaskTool::class, ['title' => 'Own', 'custom_attributes' => ['related_company' => [$own->getKey()]]])
        ->assertOk();

    expect(Task::query()->where('title', 'Own')->with('customAttributeValues.customAttribute.options')->firstOrFail()->getCustomAttributeValue($field))->toBe([$own->getKey()]);
});

it('rejects a soft-deleted record id from the caller workspace', function (): void {
    $recordField2 = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'task',
        'code' => 'related_company',
        'name' => 'Related Company',
        'type' => 'record',
        'sort_order' => 91,
        'active' => true,
        'system_defined' => false,
    ]);

    RecordFieldFixture::pointAt($recordField2, 'company');
    $trashed = Company::factory()->create(['workspace_id' => $this->workspace->getKey()]);
    $trashed->delete();

    RelaticleServer::actingAs($this->user)
        ->tool(CreateTaskTool::class, ['title' => 'Trashed', 'custom_attributes' => ['related_company' => [$trashed->getKey()]]])
        ->assertHasErrors()
        ->assertSee('do not belong');
});

it('rejects a nested value in a record field', function (): void {
    $recordField3 = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'task',
        'code' => 'related_company',
        'name' => 'Related Company',
        'type' => 'record',
        'sort_order' => 91,
        'active' => true,
        'system_defined' => false,
    ]);

    RecordFieldFixture::pointAt($recordField3, 'company');

    RelaticleServer::actingAs($this->user)
        ->tool(CreateTaskTool::class, ['title' => 'Nested record', 'custom_attributes' => ['related_company' => [['id' => 'x']]]])
        ->assertHasErrors()
        ->assertSee('array of record IDs');
});

it('returns record values as id and name pairs', function (): void {
    $field = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'task',
        'code' => 'related_company',
        'name' => 'Related Company',
        'type' => 'record',
        'sort_order' => 91,
        'active' => true,
        'system_defined' => false,
    ]);

    RecordFieldFixture::pointAt($field, 'company');
    $company = Company::factory()->create(['workspace_id' => $this->workspace->getKey(), 'name' => 'Globex']);
    $task = Task::factory()->create(['workspace_id' => $this->workspace->getKey()]);
    $task->saveCustomAttributeValue($field, [$company->getKey()]);

    RelaticleServer::actingAs($this->user)
        ->tool(GetTaskTool::class, ['id' => $task->getKey()])
        ->assertOk()
        ->assertSee('Globex');
});

it('lists tasks with record names in one workspace-scoped query per lookup type', function (): void {
    $field = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'task',
        'code' => 'related_company',
        'name' => 'Related Company',
        'type' => 'record',
        'sort_order' => 91,
        'active' => true,
        'system_defined' => false,
    ]);

    RecordFieldFixture::pointAt($field, 'company');
    $companies = Company::factory()->count(5)->create(['workspace_id' => $this->workspace->getKey()]);
    foreach ($companies as $company) {
        Task::factory()->create(['workspace_id' => $this->workspace->getKey()])->saveCustomAttributeValue($field, [$company->getKey()]);
    }

    DB::enableQueryLog();
    DB::flushQueryLog();

    RelaticleServer::actingAs($this->user)->tool(ListTasksTool::class, [])->assertOk();

    expect(workspaceScopedCompanyLookups())->toHaveCount(1);
});

it('reads a foreign-workspace record value as a null name', function (): void {
    $field = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'task',
        'code' => 'related_company',
        'name' => 'Related Company',
        'type' => 'record',
        'sort_order' => 91,
        'active' => true,
        'system_defined' => false,
    ]);

    RecordFieldFixture::pointAt($field, 'company');
    $otherWorkspace = User::factory()->withPersonalWorkspace()->create()->personalWorkspace();
    $foreign = Company::factory()->create(['workspace_id' => $otherWorkspace->getKey(), 'name' => 'Initech']);
    $task = Task::factory()->create(['workspace_id' => $this->workspace->getKey()]);
    CustomAttributeLink::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'relationship_id' => $field->relationshipDefinition()->getKey(),
        'from_entity_type' => 'task',
        'from_entity_id' => $task->getKey(),
        'to_entity_type' => 'company',
        'to_entity_id' => $foreign->getKey(),
        'sort_order' => 0,
        'active_from' => now(),
        'source' => WriteSource::Migration,
    ]);

    $response = RelaticleServer::actingAs($this->user)
        ->tool(GetTaskTool::class, ['id' => $task->getKey()])
        ->assertOk();

    $response->assertDontSee('Initech');
    $response->assertSee('"name":null');
});

it('resolves a record field with several own-workspace ids in one workspace-scoped query', function (): void {
    $field = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'task',
        'code' => 'related_company',
        'name' => 'Related Company',
        'type' => 'record',
        'sort_order' => 91,
        'active' => true,
        'system_defined' => false,
    ]);

    RecordFieldFixture::pointAt($field, 'company');
    $companies = Company::factory()->count(3)->create(['workspace_id' => $this->workspace->getKey()]);
    $task = Task::factory()->create(['workspace_id' => $this->workspace->getKey()]);
    $task->saveCustomAttributeValue($field, $companies->pluck('id')->all());

    DB::enableQueryLog();
    DB::flushQueryLog();

    RelaticleServer::actingAs($this->user)
        ->tool(GetTaskTool::class, ['id' => $task->getKey()])
        ->assertOk();

    expect(workspaceScopedCompanyLookups())->toHaveCount(1);
});

it('resolves a dangling record reference without one query per row', function (): void {
    $field = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'task',
        'code' => 'related_company',
        'name' => 'Related Company',
        'type' => 'record',
        'sort_order' => 91,
        'active' => true,
        'system_defined' => false,
    ]);

    RecordFieldFixture::pointAt($field, 'company');
    $trashed = Company::factory()->create(['workspace_id' => $this->workspace->getKey()]);
    foreach (range(1, 3) as $ignored) {
        Task::factory()->create(['workspace_id' => $this->workspace->getKey()])->saveCustomAttributeValue($field, [$trashed->getKey()]);
    }

    $trashed->delete();

    DB::enableQueryLog();
    DB::flushQueryLog();

    RelaticleServer::actingAs($this->user)->tool(ListTasksTool::class, [])->assertOk();

    expect(workspaceScopedCompanyLookups())->toHaveCount(1);
});

it('rejects a record field whose lookup type is not a CRM entity', function (): void {
    $recordField4 = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'task',
        'code' => 'owning_workspace',
        'name' => 'Owning Workspace',
        'type' => 'record',
        'sort_order' => 60,
        'active' => true,
        'system_defined' => false,
    ]);

    RecordFieldFixture::pointAt($recordField4, 'workspace');

    RelaticleServer::actingAs($this->user)
        ->tool(CreateTaskTool::class, ['title' => 'Bad lookup', 'custom_attributes' => ['owning_workspace' => [$this->workspace->getKey()]]])
        ->assertHasErrors()
        ->assertSee('Owning Workspace')
        ->assertSee('cannot be written by API, MCP, or chat');
});

it('sets then clears a value for every writable custom attribute type', function (string $type, mixed $value, mixed $stored): void {
    $field = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'task',
        'code' => 'probe',
        'name' => 'Probe',
        'type' => $type,
        'sort_order' => 70,
        'active' => true,
        'system_defined' => false,
    ]);

    if ($type === 'record') {
        RecordFieldFixture::pointAt($field, 'company');
    }

    if (in_array($type, ['select', 'radio', 'toggle-buttons', 'multi-select', 'checkbox-list'], true)) {
        CustomAttributeOption::query()->create(['tenant_id' => $this->workspace->getKey(), 'custom_attribute_id' => $field->getKey(), 'name' => 'Gold', 'sort_order' => 1]);
    }

    if ($type === 'record') {
        $value = [Company::factory()->create(['workspace_id' => $this->workspace->getKey()])->getKey()];
        $stored = $value;
    }

    if ($stored === 'OPTION_ID') {
        $stored = (string) $field->fresh('options')->options->firstWhere('name', 'Gold')->getKey();
        $value = 'gold';
    }

    if ($stored === 'OPTION_ID_LIST') {
        $stored = [(string) $field->fresh('options')->options->firstWhere('name', 'Gold')->getKey()];
        $value = ['gold'];
    }

    $task = Task::factory()->create(['workspace_id' => $this->workspace->getKey()]);

    RelaticleServer::actingAs($this->user)
        ->tool(UpdateTaskTool::class, ['id' => $task->getKey(), 'custom_attributes' => ['probe' => $value]])
        ->assertOk();

    $written = $task->fresh('customAttributeValues.customAttribute.options')->getCustomAttributeValue($field);

    expect($written instanceof CarbonInterface ? $written->toIso8601String() : $written)->toEqual($stored);

    RelaticleServer::actingAs($this->user)
        ->tool(UpdateTaskTool::class, ['id' => $task->getKey(), 'custom_attributes' => ['probe' => null]])
        ->assertOk();

    expect(blank($task->fresh('customAttributeValues.customAttribute.options')->getCustomAttributeValue($field)))->toBeTrue();
})->with([
    'text' => ['text', 'Acme renewal', 'Acme renewal'],
    'textarea' => ['textarea', "line one\nline two", "line one\nline two"],
    'number' => ['number', 42, 42],
    'currency' => ['currency', 1500.5, 1500.5],
    'email' => ['email', ['ada@example.com'], ['ada@example.com']],
    'phone' => ['phone', ['+14155552671'], ['+14155552671']],
    'link' => ['link', ['https://Example.com/Pricing/'], ['https://example.com/Pricing']],
    'domain' => ['domain', ['https://www.Acme.com/pricing?x=1#top'], ['acme.com']],
    'checkbox' => ['checkbox', true, true],
    'toggle' => ['toggle', true, true],
    'tags-input' => ['tags-input', ['priority', 'customer'], ['priority', 'customer']],
    'color-picker' => ['color-picker', '#0A80EA', '#0A80EA'],
    'date' => ['date', '2026-09-10', '2026-09-10T00:00:00+00:00'],
    'date-time' => ['date-time', '2026-09-10T10:30:00Z', '2026-09-10T10:30:00+00:00'],
    'date-time with an offset' => ['date-time', '2026-09-10T10:30:00+05:00', '2026-09-10T05:30:00+00:00'],
    'rich-editor' => ['rich-editor', '**bold**', '<p><strong>bold</strong></p>'],
    'select' => ['select', null, 'OPTION_ID'],
    'radio' => ['radio', null, 'OPTION_ID'],
    'toggle-buttons' => ['toggle-buttons', null, 'OPTION_ID'],
    'multi-select' => ['multi-select', null, 'OPTION_ID_LIST'],
    'checkbox-list' => ['checkbox-list', null, 'OPTION_ID_LIST'],
    'record' => ['record', null, null],
]);

describe('rich editor images', function (): void {
    beforeEach(function (): void {
        Storage::fake('local');
        $this->body = CustomAttribute::query()
            ->where('tenant_id', $this->workspace->getKey())
            ->where('entity_type', 'note')
            ->where('code', 'body')
            ->firstOrFail();
    });

    it('claims an image an agent embedded through the suggested markdown', function (): void {
        RelaticleServer::actingAs($this->user)
            ->tool(UploadFileTool::class, ['base64' => base64_encode(onePixelPng()), 'filename' => 'shot.png'])
            ->assertOk();
        $media = Media::query()->latest('id')->firstOrFail();
        $markdown = '![shot]('.route('media.show', ['media' => $media->uuid]).')';

        RelaticleServer::actingAs($this->user)
            ->tool(CreateNoteTool::class, ['title' => 'Md image', 'custom_attributes' => ['body' => "Look:\n\n{$markdown}"]])
            ->assertOk();

        $note = Note::query()->where('title', 'Md image')->firstOrFail();

        expect($media->refresh()->model_id)->toBe($note->getKey())
            ->and($media->collection_name)->toBe(MediaCollection::Attachments->value)
            ->and((string) $note->getCustomAttributeValue($this->body))->toContain("data-id=\"{$media->uuid}\"");
    });

    it('leaves an image another workspace owns untagged and unclaimed', function (): void {
        $stranger = User::factory()->withPersonalWorkspace()->create()->personalWorkspace();
        $foreign = $stranger->addMediaFromString(onePixelPng())->usingFileName('theirs.png')
            ->withAttributes(['workspace_id' => $stranger->getKey()])
            ->toMediaCollection(MediaCollection::PendingUploads->value);

        RelaticleServer::actingAs($this->user)
            ->tool(CreateNoteTool::class, ['title' => 'Foreign image', 'custom_attributes' => ['body' => "![theirs]({$foreign->getUrl()})"]])
            ->assertOk();

        $note = Note::query()->where('title', 'Foreign image')->firstOrFail();

        expect((string) $note->getCustomAttributeValue($this->body))->not->toContain('data-id=')
            ->and($foreign->refresh()->collection_name)->toBe(MediaCollection::PendingUploads->value);
    });

    it('rewrites rich editor image sources on read', function (): void {
        $this->freezeTime();
        $media = $this->workspace->addMediaFromString(onePixelPng())->usingFileName('a.png')
            ->withAttributes(['workspace_id' => $this->workspace->getKey()])
            ->toMediaCollection(MediaCollection::PendingUploads->value);

        RelaticleServer::actingAs($this->user)
            ->tool(CreateNoteTool::class, ['title' => 'Img', 'custom_attributes' => ['body' => "<p><img src=\"stale\" data-id=\"{$media->uuid}\"></p>"]])
            ->assertOk();
        $note = Note::query()->where('title', 'Img')->firstOrFail();

        RelaticleServer::actingAs($this->user)
            ->tool(GetNoteTool::class, ['id' => $note->getKey()])
            ->assertOk()
            ->assertSee('/media/'.$media->uuid)
            ->assertSee(signedUrlSignature($media->refresh()->getUrl()))
            ->assertDontSee('stale');
    });
});

it('accepts a company resubmitting its own legacy domain while another company holds the canonical form', function (): void {
    ['own' => $own] = LegacyCompanyDomains::seed($this->workspace);

    RelaticleServer::actingAs($this->user)
        ->tool(UpdateCompanyTool::class, ['id' => $own->getKey(), 'custom_attributes' => ['domains' => ['https://acme.com']]])
        ->assertOk();

    $domains = CustomAttribute::query()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'company')
        ->where('code', 'domains')
        ->firstOrFail();

    expect(collect($own->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($domains))->all())->toBe(['acme.com']);
});

it('rejects a domain another company holds in a different spelling', function (): void {
    ['own' => $own] = LegacyCompanyDomains::seed($this->workspace);

    RelaticleServer::actingAs($this->user)
        ->tool(UpdateCompanyTool::class, ['id' => $own->getKey(), 'custom_attributes' => ['domains' => ['https://acme.com', 'www.other.com']]])
        ->assertHasErrors(['The value "www.other.com" is already assigned to another record.']);
});

function domainProbeField(Workspace $workspace): CustomAttribute
{
    return CustomAttribute::query()->create([
        'tenant_id' => $workspace->getKey(),
        'entity_type' => 'company',
        'code' => 'probe_domains',
        'name' => 'Probe domains',
        'type' => 'domain',
        'sort_order' => 70,
        'active' => true,
        'system_defined' => true,
        'settings' => new CustomAttributeSettingsData(allow_multiple: true, max_values: 5),
    ]);
}

it('stores every spelling of a domain as its bare lowercase host', function (string $input): void {
    $field = domainProbeField($this->workspace);
    $company = Company::factory()->for($this->workspace)->create();

    $company->saveCustomAttributeValue($field, [$input]);

    expect(collect($company->refresh()->getCustomAttributeValue($field))->all())->toBe(['acme.com']);
})->with([
    'scheme, www and path' => 'https://www.Acme.com/pricing?x=1#top',
    'bare' => 'acme.com',
    'userinfo and port' => 'http://user:secret@acme.com:8080/',
    'trailing dot' => 'ACME.COM.',
    'padded' => '  www.acme.com  ',
    'at sign in the query' => 'acme.com?ref=a@b.com',
    'repeated www' => 'www.www.acme.com',
    'non-breaking space' => "\u{00A0}https://acme.com",
    'zero-width characters' => "https://\u{200B}acme.com\u{FEFF}",
    'stacked schemes split by whitespace' => "http:// HTTPS://\thttp://\u{00A0}acme.com",
    'two hundred stacked schemes' => str_repeat('http://', 200).'Acme.com/x',
]);

it('keeps a domain value it cannot read as a host', function (string $input, string $stored): void {
    $field = domainProbeField($this->workspace);
    $company = Company::factory()->for($this->workspace)->create();

    $company->saveCustomAttributeValue($field, [$input]);

    expect(collect($company->refresh()->getCustomAttributeValue($field))->all())->toBe([$stored]);
})->with([
    'not a link' => ['N/A', 'N/A'],
    'tel uri' => ['tel:+14155550100', 'tel:+14155550100'],
    'www host with no registrable part' => ['WWW.CO', 'www.co'],
]);

it('drops a domain value that holds no host', function (string $empty): void {
    $field = domainProbeField($this->workspace);
    $company = Company::factory()->for($this->workspace)->create();

    $company->saveCustomAttributeValue($field, [$empty, 'https://www.Acme.com/x']);

    expect(collect($company->refresh()->getCustomAttributeValue($field))->all())->toBe(['acme.com']);
})->with(['scheme only' => 'https://', 'slash' => '/', 'www only' => 'www.']);

function storedDueDateOf(Task $task): ?string
{
    $field = WorkspaceCustomAttribute::byCode((string) $task->workspace_id, 'task', 'due_date');

    return DB::table('custom_attribute_values')
        ->where('entity_id', $task->getKey())
        ->where('custom_attribute_id', $field->getKey())
        ->value('datetime_value');
}

it('stores a date with no time as the start of that day in the token user timezone through mcp', function (): void {
    $this->user->forceFill(['timezone' => 'America/New_York'])->save();
    $task = Task::factory()->create(['workspace_id' => $this->workspace->getKey()]);

    RelaticleServer::actingAs($this->user)
        ->tool(CreateTaskTool::class, ['title' => 'Renewal', 'custom_attributes' => ['due_date' => '2026-09-15']])
        ->assertOk();
    RelaticleServer::actingAs($this->user)
        ->tool(UpdateTaskTool::class, ['id' => $task->getKey(), 'custom_attributes' => ['due_date' => '2026-09-15']])
        ->assertOk();

    $created = Task::query()->where('title', 'Renewal')->firstOrFail();

    expect(storedDueDateOf($created))->toStartWith('2026-09-15 04:00:00')
        ->and(storedDueDateOf($task))->toStartWith('2026-09-15 04:00:00');
});

it('keeps reading a time with no offset as utc through mcp and does not refuse it', function (): void {
    $this->user->forceFill(['timezone' => 'America/New_York'])->save();
    $task = Task::factory()->create(['workspace_id' => $this->workspace->getKey()]);

    RelaticleServer::actingAs($this->user)
        ->tool(UpdateTaskTool::class, ['id' => $task->getKey(), 'custom_attributes' => ['due_date' => '2026-09-15T10:00:00']])
        ->assertOk();

    expect(storedDueDateOf($task))->toStartWith('2026-09-15 10:00:00');
});

it('keeps storing a date with no time as a utc midnight through the api for a user with a timezone', function (): void {
    $this->user->forceFill(['timezone' => 'America/New_York'])->save();
    Sanctum::actingAs($this->user);

    $id = $this->postJson('/api/v1/tasks', ['title' => 'Renewal', 'custom_attributes' => ['due_date' => '2026-09-15']])
        ->assertCreated()
        ->json('data.id');

    expect(storedDueDateOf(Task::query()->withoutGlobalScopes()->findOrFail($id)))->toStartWith('2026-09-15 00:00:00');
});
