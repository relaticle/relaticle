<?php

declare(strict_types=1);

use App\Enums\CustomFields\TaskField;
use App\Enums\CustomFieldType;
use App\Mcp\Resources\CompanySchemaResource;
use App\Mcp\Resources\NoteSchemaResource;
use App\Mcp\Resources\OpportunitySchemaResource;
use App\Mcp\Resources\PeopleSchemaResource;
use App\Mcp\Resources\TaskSchemaResource;
use App\Mcp\Schema\CustomFieldSchema;
use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\GetCrmSchemaTool;
use App\Models\CustomField;
use App\Models\CustomFieldOption;
use App\Models\CustomFieldSection;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Queries\CustomFieldFilterSchema;
use App\Support\CustomFields\CustomFieldSchemaCache;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Sanctum\Sanctum;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Facades\CustomFieldsType;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Tests\Helpers\RecordFieldFixture;

mutates(
    AppServiceProvider::class,
    CompanySchemaResource::class,
    CustomFieldFilterSchema::class,
    CustomFieldSchema::class,
    GetCrmSchemaTool::class,
    NoteSchemaResource::class,
    OpportunitySchemaResource::class,
    PeopleSchemaResource::class,
    TaskSchemaResource::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
});

it('returns valid company schema with correct fields', function (): void {
    RelaticleServer::actingAs($this->user)
        ->resource(CompanySchemaResource::class)
        ->assertOk()
        ->assertSee('"entity"')
        ->assertSee('company')
        ->assertSee('"name"')
        ->assertSee('"relationships"')
        ->assertSee('"custom_fields"');
});

it('returns valid people schema with correct fields', function (): void {
    RelaticleServer::actingAs($this->user)
        ->resource(PeopleSchemaResource::class)
        ->assertOk()
        ->assertSee('people')
        ->assertSee('"name"')
        ->assertSee('"company_id"');
});

it('returns valid opportunity schema with correct fields', function (): void {
    RelaticleServer::actingAs($this->user)
        ->resource(OpportunitySchemaResource::class)
        ->assertOk()
        ->assertSee('opportunity')
        ->assertSee('"company_id"')
        ->assertSee('"contact_id"');
});

it('returns valid task schema with correct fields', function (): void {
    RelaticleServer::actingAs($this->user)
        ->resource(TaskSchemaResource::class)
        ->assertOk()
        ->assertSee('task')
        ->assertSee('"title"');
});

it('never tells an mcp client that rich text comes back as markdown', function (): void {
    RelaticleServer::actingAs($this->user)
        ->resource(TaskSchemaResource::class)
        ->assertOk()
        ->assertDontSee('Markdown');
});

it('tells an mcp client that a rich text field is stored and returned as html', function (): void {
    RelaticleServer::actingAs($this->user)
        ->resource(NoteSchemaResource::class)
        ->assertOk()
        ->assertSee('markdown, or HTML when the value starts with <; stored and returned as HTML');
});

it('publishes the checklist hint on the task description and not on the note body', function (): void {
    $hint = substr(json_encode(TaskField::CHECKLIST_INPUT_FORMAT, JSON_THROW_ON_ERROR), 1, -1);
    $entry = substr(json_encode(CustomFieldType::RICH_EDITOR->inputFormat().'; stored and returned as HTML; '.TaskField::CHECKLIST_INPUT_FORMAT.'; '.TaskField::CHECKLIST_HTML_READ_FORMAT, JSON_THROW_ON_ERROR), 1, -1);

    RelaticleServer::actingAs($this->user)
        ->resource(TaskSchemaResource::class)
        ->assertOk()
        ->assertSee($entry);

    RelaticleServer::actingAs($this->user)
        ->resource(NoteSchemaResource::class)
        ->assertOk()
        ->assertDontSee($hint);
});

it('returns valid note schema with correct fields', function (): void {
    RelaticleServer::actingAs($this->user)
        ->resource(NoteSchemaResource::class)
        ->assertOk()
        ->assertSee('note')
        ->assertSee('"title"');
});

it('lets a client cache an entity schema privately for as long as the server does', function (string $uri): void {
    Sanctum::actingAs($this->user, ['*']);

    $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'resources/read',
        'params' => ['uri' => $uri],
    ])
        ->assertOk()
        ->assertJsonPath('result.ttlMs', CustomFieldSchemaCache::TTL * 1000)
        ->assertJsonPath('result.cacheScope', 'private');
})->with([
    'relaticle://schema/company',
    'relaticle://schema/people',
    'relaticle://schema/opportunity',
    'relaticle://schema/task',
    'relaticle://schema/note',
]);

it('marks every entity schema as high-priority context for the assistant', function (): void {
    Sanctum::actingAs($this->user, ['*']);

    $schemas = collect($this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'resources/list'])
        ->assertOk()
        ->json('result.resources'))
        ->filter(fn (array $resource): bool => str_starts_with((string) $resource['uri'], 'relaticle://schema/'));

    expect($schemas)->toHaveCount(5)
        ->each->toHaveKey('annotations', ['audience' => ['assistant'], 'priority' => 0.8]);
});

it('publishes complete task and note output contracts', function (string $entityType, string $relationship, string $toolsHint): void {
    $toolContract = resolve(GetCrmSchemaTool::class)->toArray();

    expect($toolContract)
        ->toHaveKey('outputSchema.properties.writable_relationships.type', 'object')
        ->toHaveKey('outputSchema.properties.tools_hint.type', 'string');

    RelaticleServer::actingAs($this->user)
        ->tool(GetCrmSchemaTool::class, ['entity_type' => $entityType])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->has("writable_relationships.{$relationship}")
            ->where('tools_hint', $toolsHint)
            ->etc());
})->with([
    'task' => [
        'task',
        'assignee_ids',
        'Use attach-task-to-entities and detach-task-from-entities tools for post-creation relationship management.',
    ],
    'note' => [
        'note',
        'company_ids',
        'Use attach-note-to-entities and detach-note-from-entities tools for post-creation relationship management.',
    ],
]);

it('includes custom fields in schema when they exist', function (): void {
    $workspace = $this->user->personalWorkspace();

    $section = CustomFieldSection::factory()->create([
        'tenant_id' => $workspace->id,
        'entity_type' => 'company',
        'name' => 'Test Section',
        'code' => 'test_section',
        'type' => 'section',
        'sort_order' => 1,
        'active' => true,
    ]);

    CustomField::factory()->create([
        'tenant_id' => $workspace->id,
        'custom_field_section_id' => $section->id,
        'entity_type' => 'company',
        'code' => 'test_field',
        'name' => 'Test Field',
        'type' => 'text',
        'sort_order' => 1,
        'active' => true,
        'validation_rules' => [],
    ]);

    RelaticleServer::actingAs($this->user)
        ->resource(CompanySchemaResource::class)
        ->assertOk()
        ->assertSee('test_field')
        ->assertSee('Test Field');
});

it('reports a required custom field as required in the schema', function (): void {
    $workspace = $this->user->personalWorkspace();

    $section = CustomFieldSection::factory()->create([
        'tenant_id' => $workspace->id,
        'entity_type' => 'company',
        'name' => 'Required Section',
        'code' => 'required_section',
        'type' => 'section',
        'sort_order' => 1,
        'active' => true,
    ]);

    CustomField::factory()->create([
        'tenant_id' => $workspace->id,
        'custom_field_section_id' => $section->id,
        'entity_type' => 'company',
        'code' => 'must_have',
        'name' => 'Must Have',
        'type' => 'text',
        'sort_order' => 1,
        'active' => true,
        'validation_rules' => ['required' => true],
    ]);

    // The old predicate read the pre-migration array-of-objects shape, so every field
    // reported required:false and an agent could not tell what it had to supply.
    // Asserted on this field's own entry. A bare '"required": true' scan is vacuous:
    // the CORE `name` field is always required, so it matches even when every custom
    // field reports false, which is exactly the defect this pins.
    $expected = implode("\n", [
        '        "must_have": {',
        '            "name": "Must Have",',
        '            "type": "text",',
        '            "required": true',
    ]);

    RelaticleServer::actingAs($this->user)
        ->resource(CompanySchemaResource::class)
        ->assertOk()
        ->assertSee($expected);
});

it('describes hyphenated choice and datetime field types correctly', function (): void {
    $workspace = $this->user->personalWorkspace();
    $section = CustomFieldSection::query()->create([
        'tenant_id' => $workspace->id,
        'entity_type' => 'company',
        'name' => 'Advanced Fields',
        'code' => 'advanced_fields',
        'type' => 'section',
        'sort_order' => 1,
        'active' => true,
    ]);

    $multiSelect = CustomField::query()->create([
        'tenant_id' => $workspace->id,
        'custom_field_section_id' => $section->id,
        'entity_type' => 'company',
        'code' => 'markets',
        'name' => 'Markets',
        'type' => 'multi-select',
        'sort_order' => 1,
        'active' => true,
        'validation_rules' => [],
    ]);

    $toggleButtons = CustomField::query()->create([
        'tenant_id' => $workspace->id,
        'custom_field_section_id' => $section->id,
        'entity_type' => 'company',
        'code' => 'priority',
        'name' => 'Priority',
        'type' => 'toggle-buttons',
        'sort_order' => 2,
        'active' => true,
        'validation_rules' => [],
    ]);

    CustomField::query()->create([
        'tenant_id' => $workspace->id,
        'custom_field_section_id' => $section->id,
        'entity_type' => 'company',
        'code' => 'renewal_at',
        'name' => 'Renewal At',
        'type' => 'date-time',
        'sort_order' => 3,
        'active' => true,
        'validation_rules' => [],
    ]);

    foreach ([$multiSelect, $toggleButtons] as $index => $field) {
        CustomFieldOption::query()->create([
            'tenant_id' => $workspace->id,
            'custom_field_id' => $field->id,
            'name' => $index === 0 ? 'Enterprise' : 'High',
            'sort_order' => 1,
        ]);
    }

    RelaticleServer::actingAs($this->user)
        ->resource(CompanySchemaResource::class)
        ->assertOk()
        ->assertSee('array of option labels or IDs')
        ->assertSee('option label or option ID')
        ->assertSee('ISO 8601 datetime string')
        ->assertSee('Enterprise')
        ->assertSee('High');
});

it('describes tags-input values as arbitrary strings instead of option IDs', function (): void {
    $workspace = $this->user->personalWorkspace();
    $section = CustomFieldSection::query()->create([
        'tenant_id' => $workspace->id,
        'entity_type' => 'company',
        'name' => 'Tag Fields',
        'code' => 'tag_fields',
        'type' => 'section',
        'sort_order' => 1,
        'active' => true,
    ]);

    CustomField::query()->create([
        'tenant_id' => $workspace->id,
        'custom_field_section_id' => $section->id,
        'entity_type' => 'company',
        'code' => 'labels',
        'name' => 'Labels',
        'type' => 'tags-input',
        'sort_order' => 1,
        'active' => true,
        'validation_rules' => [],
    ]);

    $expected = implode("\n", [
        '        "labels": {',
        '            "name": "Labels",',
        '            "type": "tags-input",',
        '            "required": false,',
        '            "input_format": "array of arbitrary string values",',
        '            "example": [',
        '                "priority",',
        '                "customer"',
        '            ]',
    ]);

    RelaticleServer::actingAs($this->user)
        ->resource(CompanySchemaResource::class)
        ->assertOk()
        ->assertSee($expected);
});

it('publishes the relationship vocabulary of a link field', function (): void {
    $workspace = $this->user->personalWorkspace();

    TenantContextService::setTenantId($workspace->getKey());
    RecordFieldFixture::paired($workspace, 'people', 'company', 'employer', 'staff', RelationshipCardinality::ManyToOne);

    $schema = resolve(PeopleSchemaResource::class)->toSchema($this->user);
    $field = ((array) $schema['custom_fields'])['employer'];

    expect($field['type'])->toBe('relationship')
        ->and($field['target_entity'])->toBe('company')
        ->and($field['multiple'])->toBeFalse()
        ->and($field['input_format'])->toBe('array holding at most one record ID')
        ->and($field['relationship'])->toBe([
            'code' => 'people_employer',
            'cardinality' => 'many_to_one',
            'symmetric' => false,
            'from_entity' => 'people',
            'to_entity' => 'company',
            'other_end_field' => 'staff',
        ]);
});

it('serializes empty custom-field maps as objects in resources and tools', function (): void {
    $workspace = $this->user->personalWorkspace();

    CustomField::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $workspace->getKey())
        ->where('entity_type', 'company')
        ->update(['active' => false]);

    RelaticleServer::actingAs($this->user)
        ->resource(CompanySchemaResource::class)
        ->assertOk()
        ->assertSee('"custom_fields": {}')
        ->assertSee('"types": {}')
        ->assertDontSee('"custom_fields": []');

    RelaticleServer::actingAs($this->user)
        ->tool(GetCrmSchemaTool::class, ['entity_type' => 'company'])
        ->assertOk()
        ->assertSee('"custom_fields":{}')
        ->assertSee('"types":{},"custom_fields":{}},"relationships"')
        ->assertDontSee('"custom_fields":[]');
});

it('invalidates the entity schema cache when an option changes', function (): void {
    $workspace = $this->user->personalWorkspace();
    $section = CustomFieldSection::query()->create([
        'tenant_id' => $workspace->id,
        'entity_type' => 'company',
        'name' => 'Cached Fields',
        'code' => 'cached_fields',
        'type' => 'section',
        'sort_order' => 1,
        'active' => true,
    ]);
    $field = CustomField::query()->create([
        'tenant_id' => $workspace->id,
        'custom_field_section_id' => $section->id,
        'entity_type' => 'company',
        'code' => 'segment',
        'name' => 'Segment',
        'type' => 'select',
        'sort_order' => 1,
        'active' => true,
        'validation_rules' => [],
    ]);

    RelaticleServer::actingAs($this->user)
        ->resource(CompanySchemaResource::class)
        ->assertOk()
        ->assertDontSee('Enterprise Segment');

    CustomFieldOption::query()->create([
        'tenant_id' => $workspace->id,
        'custom_field_id' => $field->id,
        'name' => 'Enterprise Segment',
        'sort_order' => 1,
    ]);

    RelaticleServer::actingAs($this->user)
        ->resource(CompanySchemaResource::class)
        ->assertOk()
        ->assertSee('Enterprise Segment');
});

it('publishes an input format for every custom field type', function (string $type, string $expectedFormat): void {
    $workspace = $this->user->personalWorkspace();
    $section = CustomFieldSection::query()->create([
        'tenant_id' => $workspace->id,
        'entity_type' => 'company',
        'name' => 'Types',
        'code' => 'types',
        'type' => 'section',
        'sort_order' => 1,
        'active' => true,
    ]);
    $recordField5 = CustomField::query()->create([
        'tenant_id' => $workspace->id,
        'custom_field_section_id' => $section->id,
        'entity_type' => 'company',
        'code' => 'probe',
        'name' => 'Probe',
        'type' => $type,
        'sort_order' => 1,
        'active' => true,
        'validation_rules' => [],
    ]);

    if (in_array($type, ['record', 'relationship'], true)) {
        RecordFieldFixture::pointAt($recordField5, 'company');
    }

    RelaticleServer::actingAs($this->user)
        ->resource(CompanySchemaResource::class)
        ->assertOk()
        ->assertSee($expectedFormat);
})->with(customFieldHintRows());

/** @return list<array{0: string, 1: string}> */
function customFieldHintRows(): array
{
    return [
        ['text', '"input_format": "string"'],
        ['textarea', '"input_format": "string"'],
        ['number', 'numeric value'],
        ['currency', 'numeric value (amount)'],
        ['email', 'array of email strings'],
        ['phone', 'array of phone strings'],
        ['link', 'array of URL strings'],
        ['domain', 'array of domain strings'],
        ['checkbox', '"input_format": "boolean"'],
        ['toggle', '"input_format": "boolean"'],
        ['select', 'option label or option ID'],
        ['radio', 'option label or option ID'],
        ['toggle-buttons', 'option label or option ID'],
        ['multi-select', 'array of option labels or IDs'],
        ['checkbox-list', 'array of option labels or IDs'],
        ['tags-input', 'array of arbitrary string values'],
        ['rich-editor', 'markdown, or HTML when the value starts with'],
        ['color-picker', 'hex color string'],
        ['date', 'ISO 8601 date"'],
        ['date-time', 'ISO 8601 datetime string'],
        ['record', 'array of record IDs'],
        ['status', 'option label or option ID'],
        ['relationship', 'array of record IDs'],
    ];
}

it('exercises the hint of every custom field type a tenant can create', function (): void {
    $exercised = array_column(customFieldHintRows(), 0);

    $configurator = config('custom-fields.field_type_configuration');

    $creatable = array_values(array_filter(
        array_map(fn (CustomFieldType $case): string => $case->value, CustomFieldType::cases()),
        fn (string $type): bool => $configurator->isFieldTypeAllowed($type),
    ));

    expect($exercised)->toEqualCanonicalizing($creatable);
});

it('has a custom field type case for every type the package registers', function (): void {
    $missing = CustomFieldsType::toCollection()
        ->pluck('key')
        ->filter(fn (string $key): bool => CustomFieldType::tryFrom($key) === null)
        ->values()
        ->all();

    expect($missing)->toBe([], 'Every enabled package field type needs an App\\Enums\\CustomFieldType case, or the MCP schema throws on it.');
});

it('serves the schema when a stored field carries a retired type with no enum case', function (): void {
    $workspace = $this->user->personalWorkspace();

    CustomField::query()->create([
        'tenant_id' => $workspace->id,
        'entity_type' => 'company',
        'code' => 'legacy_brief',
        'name' => 'Legacy Brief',
        'type' => 'markdown-editor',
        'sort_order' => 1,
        'active' => true,
        'validation_rules' => [],
    ]);

    CustomField::query()->create([
        'tenant_id' => $workspace->id,
        'entity_type' => 'company',
        'code' => 'live_note',
        'name' => 'Live Note',
        'type' => 'text',
        'sort_order' => 2,
        'active' => true,
        'validation_rules' => [],
    ]);

    RelaticleServer::actingAs($this->user)
        ->resource(CompanySchemaResource::class)
        ->assertOk()
        ->assertHasNoErrors()
        ->assertSee('live_note')
        ->assertDontSee('legacy_brief');
});
