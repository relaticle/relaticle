<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Actions\CustomAttributes\UpdateCustomAttribute;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Support\CustomAttributeDefinitionValidator;
use App\Support\CustomAttributeSettingsSchema;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Tools\CustomAttribute\UpdateCustomAttributeTool;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Models\Scopes\ActivableScope;
use Relaticle\CustomAttributes\Services\TenantContextService;

mutates(UpdateCustomAttributeTool::class, UpdateCustomAttribute::class, CustomAttributeSettingsSchema::class, CustomAttributeDefinitionValidator::class);

beforeEach(function (): void {
    $this->owner = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;

    Auth::guard('web')->setUser($this->owner);
    $this->actingAs($this->owner);
    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());

    $tenantKey = config('custom-attributes.database.column_names.tenant_foreign_key');
    $this->field = CustomAttribute::factory()->create([
        $tenantKey => $this->workspace->getKey(),
        'entity_type' => 'company',
        'name' => 'Industry',
        'type' => 'text',
        'system_defined' => false,
        'active' => true,
    ]);

    $this->convId = '019df900-6666-7000-8000-000000000001';
    DB::table('agent_conversations')->insert([
        'id' => $this->convId,
        'participant_type' => 'user',
        'participant_id' => (string) $this->owner->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'title' => '',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

afterEach(function (): void {
    TenantContextService::setTenantId(null);
});

function makeUpdateFieldTool(string $convId): UpdateCustomAttributeTool
{
    $tool = resolve(UpdateCustomAttributeTool::class);
    $tool->setConversationId($convId);

    return $tool;
}

it('proposes renaming a custom attribute and updates name on approval', function (): void {
    $tool = makeUpdateFieldTool($this->convId);

    $result = $tool->handle(new Request(['records' => [[
        'entity_type' => 'company',
        'code' => $this->field->code,
        'name' => 'Sector',
    ]]]));

    $decoded = json_decode($result, true);

    expect($decoded['type'])->toBe('pending_action')
        ->and($decoded['operation'])->toBe('update')
        ->and($decoded['entity_type'])->toBe('custom_attribute')
        ->and($decoded['meta']['agent_should_stop'])->toBeTrue()
        ->and(array_keys($decoded))->toBe(['type', 'pending_action_id', 'turn_id', 'action', 'entity_type', 'operation', 'data', 'display', 'summary', 'meta']);

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();

    expect($pending->action_class)->toBe(UpdateCustomAttribute::class)
        ->and($pending->operation)->toBe(PendingActionOperation::Update)
        ->and($pending->status)->toBe(PendingActionStatus::Pending);

    $service = resolve(PendingActionService::class);
    $service->approve($pending, $this->owner);

    $this->field->refresh();

    expect($this->field->name)->toBe('Sector');
});

it('refuses a member with the role error and creates no proposal', function (): void {
    $member = User::factory()->create();
    $member->workspaces()->attach($this->workspace, ['role' => 'member']);
    $member->switchWorkspace($this->workspace);

    Auth::guard('web')->setUser($member);
    $this->actingAs($member);

    $tool = makeUpdateFieldTool($this->convId);
    $result = $tool->handle(new Request(['records' => [[
        'entity_type' => 'company',
        'code' => $this->field->code,
        'name' => 'Sector',
    ]]]));

    $decoded = json_decode($result, true);

    expect($decoded['error'])->toContain('workspace role does not allow that')
        ->and($decoded['error'])->toContain('Do not link to any page')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('returns error when trying to update a system_defined field', function (): void {
    $tenantKey = config('custom-attributes.database.column_names.tenant_foreign_key');
    $systemField = CustomAttribute::factory()->create([
        $tenantKey => $this->workspace->getKey(),
        'entity_type' => 'company',
        'name' => 'System Field',
        'type' => 'text',
        'system_defined' => true,
    ]);

    $tool = makeUpdateFieldTool($this->convId);
    $result = $tool->handle(new Request(['records' => [[
        'entity_type' => 'company',
        'code' => $systemField->code,
        'name' => 'Hacked',
    ]]]));

    $decoded = json_decode($result, true);

    expect($decoded)->toHaveKey('error')
        ->and($decoded['error'])->toContain('System-defined')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('proposes reactivating an inactive system-defined field, as the panel allows', function (): void {
    $tenantKey = config('custom-attributes.database.column_names.tenant_foreign_key');
    $priorityField = CustomAttribute::factory()->create([
        $tenantKey => $this->workspace->getKey(),
        'entity_type' => 'task',
        'name' => 'Priority',
        'type' => 'select',
        'system_defined' => true,
        'active' => false,
    ]);

    $tool = makeUpdateFieldTool($this->convId);
    $result = $tool->handle(new Request(['records' => [[
        'entity_type' => 'task',
        'code' => $priorityField->code,
        'active' => true,
    ]]]));

    expect(json_decode($result, true)['type'])->toBe('pending_action')
        ->and(PendingAction::query()->where('entity_type', 'custom_attribute')->count())->toBe(1);
});

it('refuses to deactivate a system-defined field', function (): void {
    $amount = makeSystemAmountField($this);

    $result = makeUpdateFieldTool($this->convId)->handle(new Request(['records' => [[
        'entity_type' => 'opportunity',
        'code' => $amount->code,
        'active' => false,
    ]]]));

    expect($result)->toContain('System-defined')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('rejects renaming to a name that already exists on the entity at proposal time', function (): void {
    $tenantKey = config('custom-attributes.database.column_names.tenant_foreign_key');
    CustomAttribute::factory()->create([
        $tenantKey => $this->workspace->getKey(),
        'entity_type' => 'company',
        'name' => 'Sector',
        'code' => 'sector',
        'type' => 'text',
    ]);

    $tool = makeUpdateFieldTool($this->convId);
    $result = $tool->handle(new Request(['records' => [[
        'entity_type' => 'company',
        'code' => $this->field->code,
        'name' => 'Sector',
    ]]]));

    $decoded = json_decode($result, true);

    expect($decoded)->toHaveKey('error')
        ->and($decoded['error'])->toContain('already exists')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('allows renaming a field to its own current name', function (): void {
    $tool = makeUpdateFieldTool($this->convId);
    $result = $tool->handle(new Request(['records' => [[
        'entity_type' => 'company',
        'code' => $this->field->code,
        'name' => 'Industry',
    ]]]));

    $decoded = json_decode($result, true);

    expect($decoded['type'])->toBe('pending_action');
});

it('proposes nothing when asked to deactivate a field that is already inactive', function (): void {
    $this->field->update(['active' => false]);

    $decoded = json_decode(makeUpdateFieldTool($this->convId)->handle(new Request(['records' => [[
        'entity_type' => 'company',
        'code' => $this->field->code,
        'active' => false,
    ]]])), true);

    expect($decoded['error'])->toContain('Nothing to update')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('rejects approval when the new name was taken after the proposal', function (): void {
    $tool = makeUpdateFieldTool($this->convId);
    $tool->handle(new Request(['records' => [[
        'entity_type' => 'company',
        'code' => $this->field->code,
        'name' => 'Sector',
    ]]]));

    $tenantKey = config('custom-attributes.database.column_names.tenant_foreign_key');
    CustomAttribute::factory()->create([
        $tenantKey => $this->workspace->getKey(),
        'entity_type' => 'company',
        'name' => 'Sector',
        'code' => 'sector',
        'type' => 'text',
    ]);

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();

    expect(fn () => resolve(PendingActionService::class)->approve($pending, $this->owner))
        ->toThrow(ValidationException::class, 'already exists');

    expect($this->field->refresh()->name)->toBe('Industry');
});

it('rejects renaming to a name longer than 50 characters', function (): void {
    $tool = makeUpdateFieldTool($this->convId);
    $result = $tool->handle(new Request(['records' => [[
        'entity_type' => 'company',
        'code' => $this->field->code,
        'name' => str_repeat('a', 51),
    ]]]));

    $decoded = json_decode($result, true);

    expect($decoded)->toHaveKey('error')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('proposes toggling active status and applies it on approval', function (): void {
    $tool = makeUpdateFieldTool($this->convId);

    $result = $tool->handle(new Request(['records' => [[
        'entity_type' => 'company',
        'code' => $this->field->code,
        'active' => false,
    ]]]));

    $decoded = json_decode($result, true);
    expect($decoded['type'])->toBe('pending_action');

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();

    $service = resolve(PendingActionService::class);
    $service->approve($pending, $this->owner);

    TenantContextService::setTenantId($this->workspace->getKey());
    $refreshed = CustomAttribute::query()
        ->withoutGlobalScope(ActivableScope::class)
        ->find($this->field->getKey());

    expect($refreshed->active)->toBeFalse();
});

it('batches several field definitions into one per-item proposal', function (): void {
    $second = CustomAttribute::factory()->create([
        config('custom-attributes.database.column_names.tenant_foreign_key') => $this->workspace->getKey(), 'entity_type' => 'company', 'name' => 'Region', 'code' => 'region', 'type' => 'text', 'active' => true,
    ]);

    $tool = makeUpdateFieldTool($this->convId);

    $result = json_decode($tool->handle(new Request(['records' => [
        ['entity_type' => 'company', 'code' => $this->field->code, 'name' => 'Sector'],
        ['entity_type' => 'company', 'code' => $second->code, 'active' => false],
    ]])), true);

    $pending = PendingAction::query()->latest()->firstOrFail();

    expect($result['data']['_batch'])->toBeTrue()
        ->and($pending->action_data['records'])->toHaveCount(2)
        ->and($pending->action_data['records'][1]['_model_class'])->toBe(CustomAttribute::class)
        ->and($pending->display_data['summary'])->toBe('Update 2 custom attributes')
        ->and(array_column($result['summary']['records'], 'label'))->toBe(['Sector', 'Region'])
        ->and($pending->display_data['items'][1]['fields'][0])->toEqual(['label' => 'Record type', 'value' => 'Company', 'group' => 'Companies', 'attribute_icon' => 'lucide-shapes', 'keeps_label' => false]);

    $service = resolve(PendingActionService::class);
    $service->approveItem($pending, $this->owner, 0);
    $service->approveItem($pending->fresh(), $this->owner, 1);

    expect($this->field->refresh()->name)->toBe('Sector')
        ->and(CustomAttribute::withoutGlobalScopes()->find($second->getKey())->active)->toBeFalse();
});

function makeSystemAmountField(object $context): CustomAttribute
{
    return CustomAttribute::factory()->create([
        config('custom-attributes.database.column_names.tenant_foreign_key') => $context->workspace->getKey(),
        'entity_type' => 'opportunity',
        'name' => 'Amount',
        'type' => 'currency',
        'system_defined' => true,
        'active' => true,
        'settings' => new CustomAttributeSettingsData(additional: [
            'currency_code' => 'USD',
            'display_type' => 'symbol',
            'decimal_places' => 2,
        ]),
    ]);
}

it('proposes removing cents from a system currency field and applies it on approval', function (): void {
    $amount = makeSystemAmountField($this);

    $result = makeUpdateFieldTool($this->convId)->handle(new Request(['records' => [[
        'entity_type' => 'opportunity',
        'code' => $amount->code,
        'settings' => ['decimal_places' => 0],
    ]]]));

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->latest('id')->firstOrFail();

    expect(json_decode($result, true)['type'])->toBe('pending_action')
        ->and($pending->display_data['fields'])->toContainEqual([
            'label' => __('custom-attributes::custom-attributes.currency.decimal_places'),
            'old' => '2',
            'new' => '0',
        ]);

    resolve(PendingActionService::class)->approve($pending, $this->owner);

    $amount->refresh();

    expect($amount->getCurrencySettings()->decimalPlaces)->toBe(0)
        ->and($amount->getCurrencySettings()->currencyCode)->toBe('USD')
        ->and($amount->name)->toBe('Amount');
});

it('applies a uniqueness setting on a regular field', function (): void {
    $result = makeUpdateFieldTool($this->convId)->handle(new Request(['records' => [[
        'entity_type' => 'company',
        'code' => $this->field->code,
        'settings' => ['unique_per_entity_type' => true],
    ]]]));

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->latest('id')->firstOrFail();

    expect(json_decode($result, true)['type'])->toBe('pending_action');

    resolve(PendingActionService::class)->approve($pending, $this->owner);

    expect($this->field->fresh()->settings->unique_per_entity_type)->toBeTrue();
});

it('colors the options of a :dataset attribute, as the panel toggle does', function (string $type): void {
    $field = CustomAttribute::factory()->create([
        config('custom-attributes.database.column_names.tenant_foreign_key') => $this->workspace->getKey(),
        'entity_type' => 'company',
        'name' => 'Segments',
        'type' => $type,
        'system_defined' => false,
        'active' => true,
    ]);

    makeUpdateFieldTool($this->convId)->handle(new Request(['records' => [[
        'entity_type' => 'company',
        'code' => $field->code,
        'settings' => ['enable_option_colors' => true],
    ]]]));

    resolve(PendingActionService::class)->approve(PendingAction::query()->where('conversation_id', $this->convId)->sole(), $this->owner);

    expect($field->fresh()->settings->enable_option_colors)->toBeTrue();
})->with(['select', 'multi-select', 'status', 'tags-input']);

it('refuses a setting that does not apply to the field type and names the ones that do', function (): void {
    $result = makeUpdateFieldTool($this->convId)->handle(new Request(['records' => [[
        'entity_type' => 'company',
        'code' => $this->field->code,
        'settings' => ['decimal_places' => 0],
    ]]]));

    expect($result)->toContain('decimal_places')
        ->and($result)->toContain('unique_per_entity_type')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('names only the description when a retired setting is asked of a field type with no other settings', function (): void {
    $this->field->update(['type' => 'date']);

    $result = makeUpdateFieldTool($this->convId)->handle(new Request(['records' => [[
        'entity_type' => 'company',
        'code' => $this->field->code,
        'settings' => ['visible_in_list' => false],
    ]]]));

    expect($result)->toContain('does not accept: visible_in_list')
        ->toContain('It accepts: description.')
        ->not->toContain('max_values');
});

it('refuses settings the panel locks once a field exists', function (): void {
    $result = makeUpdateFieldTool($this->convId)->handle(new Request(['records' => [[
        'entity_type' => 'company',
        'code' => $this->field->code,
        'settings' => ['encrypted' => true],
    ]]]));

    expect($result)->toContain('encrypted')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('refuses the retired :dataset setting', function (string $key, mixed $value, bool $encrypted): void {
    $this->field->update(['settings' => new CustomAttributeSettingsData(encrypted: $encrypted)]);

    $result = makeUpdateFieldTool($this->convId)->handle(new Request(['records' => [[
        'entity_type' => 'company',
        'code' => $this->field->code,
        'settings' => [$key => $value],
    ]]]));

    expect($result)->toContain("does not accept: {$key}")
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
})->with([
    'searchable on a plain field' => ['searchable', true, false],
    'searchable on an encrypted field' => ['searchable', true, true],
    'visible_in_list' => ['visible_in_list', false, false],
    'visible_in_view' => ['visible_in_view', false, false],
    'list_toggleable_hidden' => ['list_toggleable_hidden', true, false],
]);

it('keeps a stored searchable value when another setting changes', function (): void {
    $this->field->update(['settings' => new CustomAttributeSettingsData(searchable: true)]);

    $result = makeUpdateFieldTool($this->convId)->handle(new Request(['records' => [[
        'entity_type' => 'company',
        'code' => $this->field->code,
        'settings' => ['unique_per_entity_type' => true],
    ]]]));

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();
    resolve(PendingActionService::class)->approve($pending, $this->owner);

    $settings = $this->field->fresh()->settings;

    expect($result)->toContain('pending_action')
        ->and($settings->unique_per_entity_type)->toBeTrue()
        ->and($settings->searchable)->toBeTrue();
});

it('does not describe a search setting to the model', function (): void {
    expect(makeUpdateFieldTool($this->convId)->description())->not->toContain('search');
});

it('refuses a setting value the panel does not offer', function (string $type, array $settings, string $key): void {
    $field = CustomAttribute::factory()->create([
        config('custom-attributes.database.column_names.tenant_foreign_key') => $this->workspace->getKey(),
        'entity_type' => 'company',
        'name' => 'Edge field',
        'type' => $type,
        'system_defined' => false,
        'active' => true,
    ]);

    $result = makeUpdateFieldTool($this->convId)->handle(new Request(['records' => [[
        'entity_type' => 'company',
        'code' => $field->code,
        'settings' => $settings,
    ]]]));

    expect($result)->toContain($key)
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
})->with([
    'a lowercase currency code' => ['currency', ['currency_code' => 'usd'], 'currency_code'],
    'more than twenty values' => ['email', ['allow_multiple' => true, 'max_values' => 21], 'max_values'],
    'option colours on a text field' => ['text', ['enable_option_colors' => true], 'enable_option_colors'],
    'a description past 500 characters' => ['text', ['description' => str_repeat('a', 501)], 'description'],
]);

it('sets the description the attribute dialog shows', function (): void {
    $result = makeUpdateFieldTool($this->convId)->handle(new Request(['records' => [[
        'entity_type' => 'company',
        'code' => $this->field->code,
        'settings' => ['description' => 'The industry the company sells into'],
    ]]]));

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();
    resolve(PendingActionService::class)->approve($pending, $this->owner);

    expect($result)->toContain('pending_action')
        ->and($this->field->fresh()->settings->description)->toBe('The industry the company sells into');
});

it('refuses a uniqueness change on a system field', function (): void {
    $systemText = CustomAttribute::factory()->create([
        config('custom-attributes.database.column_names.tenant_foreign_key') => $this->workspace->getKey(),
        'entity_type' => 'company',
        'name' => 'Domains',
        'type' => 'text',
        'system_defined' => true,
        'active' => true,
    ]);

    $result = makeUpdateFieldTool($this->convId)->handle(new Request(['records' => [[
        'entity_type' => 'company',
        'code' => $systemText->code,
        'settings' => ['unique_per_entity_type' => true],
    ]]]));

    expect($result)->toContain('unique_per_entity_type')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('refuses a decimal count the panel does not offer and names the ones it does', function (): void {
    $amount = makeSystemAmountField($this);

    $result = makeUpdateFieldTool($this->convId)->handle(new Request(['records' => [[
        'entity_type' => 'opportunity',
        'code' => $amount->code,
        'settings' => ['decimal_places' => 7],
    ]]]));

    expect($result)->toContain('decimal_places must be 0, 2, 3 or 4')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('keeps the decimals when only the currency changes on a field still using its defaults', function (): void {
    $amount = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where(config('custom-attributes.database.column_names.tenant_foreign_key'), $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'amount')
        ->firstOrFail();

    expect($amount->settings->additional)->toBe([]);

    makeUpdateFieldTool($this->convId)->handle(new Request(['records' => [[
        'entity_type' => 'opportunity',
        'code' => 'amount',
        'settings' => ['currency_code' => 'JPY'],
    ]]]));

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->latest('id')->firstOrFail();

    expect($pending->display_data['fields'])->toHaveCount(2);

    resolve(PendingActionService::class)->approve($pending, $this->owner);

    $amount->refresh();

    expect($amount->getCurrencySettings()->currencyCode)->toBe('JPY')
        ->and($amount->getCurrencySettings()->decimalPlaces)->toBe(2);
});

it('raises the value limit when allowing multiple values, as the panel toggle does', function (): void {
    $email = CustomAttribute::factory()->create([
        config('custom-attributes.database.column_names.tenant_foreign_key') => $this->workspace->getKey(),
        'entity_type' => 'company',
        'name' => 'Billing emails',
        'type' => 'email',
        'system_defined' => false,
        'active' => true,
    ]);

    makeUpdateFieldTool($this->convId)->handle(new Request(['records' => [[
        'entity_type' => 'company',
        'code' => $email->code,
        'settings' => ['allow_multiple' => true],
    ]]]));

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->latest('id')->firstOrFail();

    expect($pending->display_data['fields'])->toContainEqual([
        'label' => __('custom-attributes::custom-attributes.field.form.max_values'),
        'old' => '1',
        'new' => '2',
    ]);

    resolve(PendingActionService::class)->approve($pending, $this->owner);

    expect($email->fresh()->settings->allow_multiple)->toBeTrue()
        ->and($email->fresh()->settings->max_values)->toBe(2);
});

it('re-validates settings at approval time', function (): void {
    $amount = makeSystemAmountField($this);

    expect(fn () => resolve(UpdateCustomAttribute::class)->execute($this->owner, $amount, ['settings' => ['encrypted' => true]]))
        ->toThrow(ValidationException::class);
});

it('lets an admin remove cents from a currency field on approval', function (): void {
    $amount = makeSystemAmountField($this);

    $admin = User::factory()->create();
    $admin->workspaces()->attach($this->workspace, ['role' => 'admin']);
    $admin->switchWorkspace($this->workspace);

    Auth::guard('web')->setUser($admin);
    $this->actingAs($admin);

    $result = makeUpdateFieldTool($this->convId)->handle(new Request(['records' => [[
        'entity_type' => 'opportunity',
        'code' => $amount->code,
        'settings' => ['decimal_places' => 0],
    ]]]));

    expect(json_decode($result, true)['type'])->toBe('pending_action');

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->latest('id')->firstOrFail();

    resolve(PendingActionService::class)->approve($pending, $admin);

    expect($amount->refresh()->getCurrencySettings()->decimalPlaces)->toBe(0);
});

it('asks before narrowing a relationship and resizes it once keep_first is passed', function (): void {
    $field = resolve(CreateCustomAttribute::class)->execute($this->owner, [
        'entity_type' => 'opportunity',
        'name' => 'Partners',
        'type' => 'relationship',
        'lookup_type' => 'company',
        'relationship' => ['cardinality' => 'many_to_many', 'paired_field_name' => 'Partner opportunities'],
    ]);
    $propose = fn (array $relationship): array => json_decode(makeUpdateFieldTool($this->convId)->handle(new Request(['records' => [[
        'entity_type' => 'opportunity',
        'code' => $field->code,
        'relationship' => $relationship,
    ]]])), true);

    expect($propose(['cardinality' => 'many_to_one'])['error'])->toContain('keep_first')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);

    $decoded = $propose(['cardinality' => 'many_to_one', 'keep_first' => true]);
    $pending = PendingAction::query()->findOrFail($decoded['pending_action_id']);

    expect($pending->action_data['relationship'])->toEqual(['cardinality' => 'many_to_one', 'keep_first' => true]);

    resolve(PendingActionService::class)->approve($pending, $this->owner);

    expect($field->fresh()->relationshipDefinition()?->orientCardinality($field->fresh(), $field->fresh()->relationshipDefinition()->cardinality))->toBe(RelationshipCardinality::ManyToOne);
});
