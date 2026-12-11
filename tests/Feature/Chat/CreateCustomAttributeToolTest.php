<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\User;
use App\Support\Locales;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Tools\CustomAttribute\CreateCustomAttributeTool;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Models\Scopes\ActivableScope;
use Relaticle\CustomAttributes\Models\Scopes\CustomAttributesActivableScope;
use Relaticle\CustomAttributes\Services\TenantContextService;

mutates(CreateCustomAttributeTool::class, CreateCustomAttribute::class);

beforeEach(function (): void {
    $this->owner = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;

    Auth::guard('web')->setUser($this->owner);
    $this->actingAs($this->owner);
    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());

    $this->convId = '019df900-5555-7000-8000-000000000001';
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

function makeCreateFieldTool(string $convId): CreateCustomAttributeTool
{
    $tool = resolve(CreateCustomAttributeTool::class);
    $tool->setConversationId($convId);

    return $tool;
}

/**
 * @param  array<string, mixed>  ...$records
 * @return array<string, mixed>
 */
function proposeCustomAttributes(string $convId, array ...$records): array
{
    return (array) json_decode(makeCreateFieldTool($convId)->handle(new Request(['records' => $records])), true);
}

it('creates a pending proposal for a select field with options', function (): void {
    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => 'Priority',
        'type' => 'select',
        'options' => [['name' => 'High'], ['name' => 'Low']],
    ]);

    expect($decoded['type'])->toBe('pending_action')
        ->and($decoded['operation'])->toBe('create')
        ->and($decoded['entity_type'])->toBe('custom_attribute')
        ->and($decoded['meta']['agent_should_stop'])->toBeTrue()
        ->and(array_keys($decoded))->toBe(['type', 'pending_action_id', 'turn_id', 'action', 'entity_type', 'operation', 'data', 'display', 'summary', 'meta']);

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();

    expect($pending->action_class)->toBe(CreateCustomAttribute::class)
        ->and($pending->operation)->toBe(PendingActionOperation::Create)
        ->and($pending->entity_type)->toBe(ProposalEntity::CustomAttribute)
        ->and($pending->action_data['name'])->toBe('Priority')
        ->and($pending->action_data['type'])->toBe('select')
        ->and($pending->action_data['entity_type'])->toBe('company')
        ->and($pending->action_data['options'])->toHaveCount(2)
        ->and($pending->status)->toBe(PendingActionStatus::Pending);
});

it('executes the approved proposal and creates the field + options in the database', function (): void {
    proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => 'Priority',
        'type' => 'select',
        'options' => [['name' => 'High'], ['name' => 'Low']],
    ]);

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();

    resolve(PendingActionService::class)->approve($pending, $this->owner);

    $field = CustomAttribute::query()->withoutGlobalScope(ActivableScope::class)
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'company')
        ->where('name', 'Priority')
        ->first();

    expect($field)->not->toBeNull()
        ->and($field->type)->toBe('select')
        ->and($field->active)->toBeTrue()
        ->and($field->system_defined)->toBeFalse();

    TenantContextService::setTenantId($this->workspace->getKey());
    $optionNames = CustomAttributeOption::query()
        ->where('custom_attribute_id', $field->getKey())
        ->pluck('name')
        ->sort()
        ->values()
        ->toArray();

    expect($optionNames)->toBe(['High', 'Low']);
});

it('refuses a member with the role error and creates no proposal', function (): void {
    $member = User::factory()->create();
    $member->workspaces()->attach($this->workspace, ['role' => 'member']);
    $member->switchWorkspace($this->workspace);

    Auth::guard('web')->setUser($member);
    $this->actingAs($member);

    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => 'Priority',
        'type' => 'select',
        'options' => [['name' => 'High']],
    ]);

    expect($decoded['error'])->toContain('workspace role does not allow that')
        ->and($decoded['error'])->toContain('Do not link to any page')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('titles the card from the proposal entity in the user language', function (): void {
    Locales::within('fr', fn (): array => proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => 'Priority',
        'type' => 'text',
    ]));

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();

    expect($pending->display_data['title'])->toBe("Créer l'attribut personnalisé");
});

it('keeps the role error in English for a German member', function (): void {
    $member = User::factory()->create();
    $member->workspaces()->attach($this->workspace, ['role' => 'member']);
    $member->switchWorkspace($this->workspace);

    Auth::guard('web')->setUser($member);
    $this->actingAs($member);

    $decoded = Locales::within('de', fn (): array => proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => 'Priority',
        'type' => 'select',
        'options' => [['name' => 'High']],
    ]));

    expect($decoded['error'])->toContain('Tell them a workspace owner or admin can do it')
        ->and($decoded['error'])->toContain('Do not link to any page');
});

it('lets an admin propose a field that lands on approval', function (): void {
    $admin = User::factory()->create();
    $admin->workspaces()->attach($this->workspace, ['role' => 'admin']);
    $admin->switchWorkspace($this->workspace);

    Auth::guard('web')->setUser($admin);
    $this->actingAs($admin);

    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => 'Region',
        'type' => 'text',
    ]);

    expect($decoded['type'])->toBe('pending_action');

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();

    resolve(PendingActionService::class)->approve($pending, $admin);

    expect(CustomAttribute::query()->withoutGlobalScope(ActivableScope::class)
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'company')
        ->where('name', 'Region')
        ->exists())->toBeTrue();
});

it('returns error for a non-allowlisted field type', function (): void {
    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => 'Attachment',
        'type' => 'file-upload',
    ]);

    expect($decoded)->toHaveKey('error')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('refuses to propose a domain field', function (): void {
    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => 'Second domains',
        'type' => 'domain',
    ]);

    expect($decoded)->toHaveKey('error')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('creates a currency field that pins the default currency settings', function (): void {
    proposeCustomAttributes($this->convId, ['entity_type' => 'opportunity', 'name' => 'Retainer', 'type' => 'currency']);

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();

    expect($pending->action_data['settings'])->toEqual(['currency_code' => 'USD', 'display_type' => 'symbol', 'decimal_places' => 2])
        ->and(array_column($pending->display_data['fields'], 'value', 'label'))->toMatchArray(['Type' => 'Currency', 'Currency' => 'USD', 'Display' => 'Symbol', 'Decimal places' => '2'])
        ->and($pending->display_data['summary'])->toBe('Create "Retainer" (Currency) on opportunities')
        ->and(collect($pending->display_data['fields'])->firstWhere('label', 'Type')['icon'])->toStartWith('M');

    $field = approveSoleFieldProposal($pending, $this->owner);

    expect($field->type)->toBe('currency')
        ->and($field->settings->additional)->toEqual(['currency_code' => 'USD', 'display_type' => 'symbol', 'decimal_places' => 2]);
});

it('creates a currency field in the requested currency with its own decimals', function (): void {
    proposeCustomAttributes($this->convId, [
        'entity_type' => 'opportunity',
        'name' => 'Retainer',
        'type' => 'currency',
        'settings' => ['currency_code' => 'JPY', 'display_type' => 'code'],
    ]);

    $field = approveSoleFieldProposal(PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail(), $this->owner);

    expect($field->settings->additional)->toEqual(['currency_code' => 'JPY', 'display_type' => 'code', 'decimal_places' => 0]);
});

it('refuses a setting the field type does not take', function (): void {
    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => 'Region',
        'type' => 'text',
        'settings' => ['currency_code' => 'EUR'],
    ]);

    expect($decoded['error'])->toContain('A text field does not accept: currency_code.')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('refuses the retired searchable setting', function (): void {
    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => 'Region',
        'type' => 'text',
        'settings' => ['searchable' => true],
    ]);

    expect($decoded['error'])->toContain('does not accept: searchable')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('refuses a currency the panel does not offer', function (): void {
    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'opportunity',
        'name' => 'Retainer',
        'type' => 'currency',
        'settings' => ['currency_code' => 'XXX'],
    ]);

    expect($decoded['error'])->toContain('currency_code must be an uppercase ISO 4217 code')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('creates a record field linked to the requested record type', function (): void {
    proposeCustomAttributes($this->convId, [
        'entity_type' => 'opportunity',
        'name' => 'Partner',
        'type' => 'record',
        'lookup_type' => 'company',
    ]);

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();

    expect($pending->action_data['lookup_type'])->toBe('company')
        ->and(array_column($pending->display_data['fields'], 'value', 'label'))->toMatchArray(['Links to' => 'Companies']);

    $field = approveSoleFieldProposal($pending, $this->owner);

    expect($field->type)->toBe('record')
        ->and($field->relationshipDefinition()?->to_entity_type)->toBe('company')
        ->and($field->relationshipDefinition()?->cardinality)->toBe(RelationshipCardinality::ManyToOne);
});

it('creates a two-way relationship whose paired field shows the link on the other record type', function (): void {
    proposeCustomAttributes($this->convId, [
        'entity_type' => 'opportunity',
        'name' => 'Partners',
        'type' => 'relationship',
        'lookup_type' => 'company',
        'relationship' => ['cardinality' => 'many_to_many', 'paired_field_name' => 'Partner opportunities'],
    ]);

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();

    expect(array_column($pending->display_data['fields'], 'value', 'label'))->toMatchArray([
        'Links to' => 'Companies',
        'How many records' => 'Each opportunity links to many companies, and each company to many opportunities.',
        'Name on companies' => 'Partner opportunities',
    ]);

    $field = approveSoleFieldProposal($pending, $this->owner);
    $paired = CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $this->workspace->getKey())->where('entity_type', 'company')->where('name', 'Partner opportunities')->sole();

    expect($field->relationshipDefinition()?->cardinality)->toBe(RelationshipCardinality::ManyToMany)
        ->and($paired->relationshipDefinition()?->is($field->relationshipDefinition()))->toBeTrue();
});

it('tells the approver a relationship without a paired name stays off the linked record type', function (): void {
    proposeCustomAttributes($this->convId, [
        'entity_type' => 'opportunity',
        'name' => 'Referred by',
        'type' => 'relationship',
        'lookup_type' => 'company',
    ]);

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();

    expect(array_column($pending->display_data['fields'], 'value', 'label'))->toMatchArray([
        'How many records' => 'Each opportunity links to one company, and each company to many opportunities.',
        'Name on companies' => 'Not shown there',
    ]);
});

it('reads a link that is the same both ways as one clause', function (): void {
    proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => 'Sister companies',
        'type' => 'relationship',
        'lookup_type' => 'company',
        'relationship' => ['cardinality' => 'many_to_many', 'is_symmetric' => true],
    ]);

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();
    $rows = array_column($pending->display_data['fields'], 'value', 'label');

    expect($rows['How many records'])->toBe('Each company links to many companies, and each of them lists it back.')
        ->and($rows)->not->toHaveKey('Name on companies');
});

it('refuses a paired field name the linked record type already uses', function (): void {
    CustomAttribute::factory()->create(['tenant_id' => $this->workspace->getKey(), 'entity_type' => 'company', 'name' => 'Partner opportunities', 'type' => 'text']);

    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'opportunity',
        'name' => 'Partners',
        'type' => 'relationship',
        'lookup_type' => 'company',
        'relationship' => ['paired_field_name' => 'partner opportunities'],
    ]);

    expect($decoded['error'])->toContain('A field named "partner opportunities" already exists on company')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('refuses a record field without a lookup type', function (): void {
    $decoded = proposeCustomAttributes($this->convId, ['entity_type' => 'opportunity', 'name' => 'Partner', 'type' => 'record']);

    expect($decoded['error'])->toContain('A record field needs lookup_type')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('refuses a lookup type the workspace cannot link to', function (): void {
    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'opportunity',
        'name' => 'Partner',
        'type' => 'record',
        'lookup_type' => 'user',
    ]);

    expect($decoded['error'])->toContain('Invalid lookup_type "user"')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('refuses a lookup type on a field that is not a record field', function (): void {
    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => 'Region',
        'type' => 'text',
        'lookup_type' => 'company',
    ]);

    expect($decoded['error'])->toContain('Field type "text" does not take a lookup_type.')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('creates a rich editor field', function (): void {
    proposeCustomAttributes($this->convId, ['entity_type' => 'company', 'name' => 'Account plan', 'type' => 'rich-editor']);

    $field = approveSoleFieldProposal(PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail(), $this->owner);

    expect($field->type)->toBe('rich-editor');
});

it('rejects when over the max_custom_attributes_per_entity cap', function (): void {
    config(['chat.max_custom_attributes_per_entity' => 2]);

    $tenantKey = config('custom-attributes.database.column_names.tenant_foreign_key');

    CustomAttribute::factory()->count(2)->create([
        $tenantKey => $this->workspace->getKey(),
        'entity_type' => 'company',
    ]);

    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => 'One More',
        'type' => 'text',
    ]);

    expect($decoded)->toHaveKey('error')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('requires options for choice types', function (): void {
    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => 'Status',
        'type' => 'select',
    ]);

    expect($decoded)->toHaveKey('error')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('creates a text field without options successfully', function (): void {
    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => 'Website',
        'type' => 'text',
    ]);

    expect($decoded['type'])->toBe('pending_action')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(1);
});

it('rejects a duplicate field name at proposal time', function (): void {
    $tenantKey = config('custom-attributes.database.column_names.tenant_foreign_key');
    CustomAttribute::factory()->create([
        $tenantKey => $this->workspace->getKey(),
        'entity_type' => 'people',
        'name' => 'Age',
        'code' => 'age',
        'type' => 'number',
    ]);

    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'people',
        'name' => 'Age',
        'type' => 'number',
    ]);

    expect($decoded)->toHaveKey('error')
        ->and($decoded['error'])->toContain('already exists')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('rejects a duplicate field name even when the existing field is deactivated', function (): void {
    $tenantKey = config('custom-attributes.database.column_names.tenant_foreign_key');
    CustomAttribute::factory()->create([
        $tenantKey => $this->workspace->getKey(),
        'entity_type' => 'people',
        'name' => 'Age',
        'code' => 'age',
        'type' => 'number',
        'active' => false,
    ]);

    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'people',
        'name' => 'Age',
        'type' => 'number',
    ]);

    expect($decoded)->toHaveKey('error')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('allows the same field name on a different entity type', function (): void {
    $tenantKey = config('custom-attributes.database.column_names.tenant_foreign_key');
    CustomAttribute::factory()->create([
        $tenantKey => $this->workspace->getKey(),
        'entity_type' => 'people',
        'name' => 'Age',
        'code' => 'age',
        'type' => 'number',
    ]);

    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => 'Age',
        'type' => 'number',
    ]);

    expect($decoded['type'])->toBe('pending_action')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(1);
});

it('rejects approval when a field with the same name appeared after the proposal', function (): void {
    proposeCustomAttributes($this->convId, [
        'entity_type' => 'people',
        'name' => 'Age',
        'type' => 'number',
    ]);

    $tenantKey = config('custom-attributes.database.column_names.tenant_foreign_key');
    CustomAttribute::factory()->create([
        $tenantKey => $this->workspace->getKey(),
        'entity_type' => 'people',
        'name' => 'Age',
        'code' => 'age',
        'type' => 'number',
    ]);

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();

    expect(fn () => resolve(PendingActionService::class)->approve($pending, $this->owner))
        ->toThrow(ValidationException::class, 'already exists');

    $ageFields = CustomAttribute::query()
        ->withoutGlobalScope(ActivableScope::class)
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'people')
        ->where('name', 'Age')
        ->count();

    expect($ageFields)->toBe(1)
        ->and($pending->refresh()->status)->toBe(PendingActionStatus::Pending);
});

it('rejects a duplicate explicit code at proposal time', function (): void {
    $tenantKey = config('custom-attributes.database.column_names.tenant_foreign_key');
    CustomAttribute::factory()->create([
        $tenantKey => $this->workspace->getKey(),
        'entity_type' => 'people',
        'name' => 'Age',
        'code' => 'age',
        'type' => 'number',
    ]);

    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'people',
        'name' => 'Years',
        'type' => 'number',
        'code' => 'age',
    ]);

    expect($decoded)->toHaveKey('error')
        ->and($decoded['error'])->toContain('already exists')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('rejects approval with a friendly message when the explicit code was taken after the proposal', function (): void {
    proposeCustomAttributes($this->convId, [
        'entity_type' => 'people',
        'name' => 'Reference',
        'type' => 'text',
        'code' => 'ref_no',
    ]);

    $tenantKey = config('custom-attributes.database.column_names.tenant_foreign_key');
    CustomAttribute::factory()->create([
        $tenantKey => $this->workspace->getKey(),
        'entity_type' => 'people',
        'name' => 'Ref Number',
        'code' => 'ref_no',
        'type' => 'text',
    ]);

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();

    expect(fn () => resolve(PendingActionService::class)->approve($pending, $this->owner))
        ->toThrow(ValidationException::class, 'already exists');
});

it('rejects an empty field name', function (): void {
    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => '   ',
        'type' => 'text',
    ]);

    expect($decoded)->toHaveKey('error')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('rejects a field name longer than 50 characters', function (): void {
    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => str_repeat('a', 51),
        'type' => 'text',
    ]);

    expect($decoded)->toHaveKey('error')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('rejects a code with invalid characters', function (): void {
    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => 'Reference',
        'type' => 'text',
        'code' => 'bad code!',
    ]);

    expect($decoded)->toHaveKey('error')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('rejects duplicate option names within the options array', function (): void {
    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => 'Priority',
        'type' => 'select',
        'options' => [['name' => 'High'], ['name' => 'High']],
    ]);

    expect($decoded)->toHaveKey('error')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('rejects empty option names', function (): void {
    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'company',
        'name' => 'Priority',
        'type' => 'select',
        'options' => [['name' => ''], ['name' => 'Low']],
    ]);

    expect($decoded)->toHaveKey('error')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('rejects a field name that differs from an existing one only by case', function (): void {
    $tenantKey = config('custom-attributes.database.column_names.tenant_foreign_key');
    CustomAttribute::factory()->create([
        $tenantKey => $this->workspace->getKey(),
        'entity_type' => 'people',
        'name' => 'Age',
        'code' => 'age',
        'type' => 'number',
    ]);

    $decoded = json_decode((new CreateCustomAttributeTool)->handle(new Request(['records' => [[
        'entity_type' => 'people',
        'name' => 'age',
        'type' => 'number',
    ]]])), true);

    expect($decoded)->toHaveKey('error')
        ->and($decoded['error'])->toContain('already exists')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('rejects a recased duplicate at approval time, not just at proposal time', function (): void {
    $tenantKey = config('custom-attributes.database.column_names.tenant_foreign_key');

    expect(fn () => resolve(CreateCustomAttribute::class)->execute($this->owner, [
        'entity_type' => 'people',
        'name' => 'Renewal Date',
        'type' => 'date',
    ]))->not->toThrow(ValidationException::class);

    expect(fn () => resolve(CreateCustomAttribute::class)->execute($this->owner, [
        'entity_type' => 'people',
        'name' => 'RENEWAL DATE',
        'type' => 'date',
    ]))->toThrow(ValidationException::class, 'already exists');

    expect(CustomAttribute::query()
        ->withoutGlobalScope(ActivableScope::class)
        ->where($tenantKey, $this->workspace->getKey())
        ->where('entity_type', 'people')
        ->whereRaw('lower(name) = ?', ['renewal date'])
        ->count())->toBe(1);
});

it('still allows a name that merely shares a prefix with an existing field', function (): void {
    $tenantKey = config('custom-attributes.database.column_names.tenant_foreign_key');
    CustomAttribute::factory()->create([
        $tenantKey => $this->workspace->getKey(),
        'entity_type' => 'people',
        'name' => 'Age',
        'code' => 'age',
        'type' => 'number',
    ]);

    $decoded = json_decode((new CreateCustomAttributeTool)->handle(new Request(['records' => [[
        'entity_type' => 'people',
        'name' => 'Age Bracket',
        'type' => 'text',
    ]]])), true);

    expect($decoded)->not->toHaveKey('error');
});

it('proposes fields across two entities as one batch approved item by item', function (): void {
    $decoded = proposeCustomAttributes(
        $this->convId,
        ['entity_type' => 'company', 'name' => 'Priority', 'type' => 'select', 'options' => [['name' => 'High'], ['name' => 'Low']]],
        ['entity_type' => 'company', 'name' => 'Region', 'type' => 'text'],
        ['entity_type' => 'people', 'name' => 'Tier', 'type' => 'select', 'options' => [['name' => 'Gold'], ['name' => 'Silver']]],
    );

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->sole();

    expect($decoded['data']['_batch'])->toBeTrue()
        ->and($decoded)->not->toHaveKey('skipped_records')
        ->and($pending->action_data['records'])->toHaveCount(3)
        ->and($pending->display_data['summary'])->toBe('Create 3 custom attributes')
        ->and($pending->display_data['items'][2]['summary'])->toBe('Create "Tier" (Select) on people with options: Gold, Silver');

    $service = resolve(PendingActionService::class);
    $service->approveItem($pending, $this->owner, 0);
    $service->approveItem($pending->fresh(), $this->owner, 1);
    $service->approveItem($pending->fresh(), $this->owner, 2);

    $created = CustomAttribute::query()->withoutGlobalScope(ActivableScope::class)
        ->where('tenant_id', $this->workspace->getKey())
        ->where('system_defined', false)
        ->whereIn('name', ['Priority', 'Region', 'Tier'])
        ->pluck('entity_type', 'name')
        ->sortKeys()
        ->all();

    $tier = CustomAttribute::query()->withoutGlobalScope(ActivableScope::class)
        ->where('tenant_id', $this->workspace->getKey())
        ->where('name', 'Tier')
        ->firstOrFail();

    TenantContextService::setTenantId($this->workspace->getKey());
    $tierOptions = CustomAttributeOption::query()
        ->where('custom_attribute_id', $tier->getKey())
        ->orderBy('sort_order')
        ->pluck('name')
        ->all();

    expect($created)->toBe(['Priority' => 'company', 'Region' => 'company', 'Tier' => 'people'])
        ->and($tierOptions)->toBe(['Gold', 'Silver'])
        ->and($pending->refresh()->status)->toBe(PendingActionStatus::Approved);
});

it('skips a field whose name repeats an earlier one in the batch on the same entity, ignoring case', function (): void {
    $decoded = proposeCustomAttributes(
        $this->convId,
        ['entity_type' => 'people', 'name' => 'Tier', 'type' => 'select', 'options' => [['name' => 'Gold']]],
        ['entity_type' => 'people', 'name' => 'tier', 'type' => 'text'],
        ['entity_type' => 'company', 'name' => 'Tier', 'type' => 'text'],
    );

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->sole();

    expect($decoded['data']['_batch'])->toBeTrue()
        ->and(array_column($pending->action_data['records'], 'entity_type'))->toBe(['people', 'company'])
        ->and($decoded['skipped_records'])->toBe([
            ['record' => 'tier', 'reason' => 'A field named "tier" is already in this batch on people.'],
        ])
        ->and($decoded['skipped_note'])->toContain('NOT part of the proposal');
});

it('skips a field whose explicit code repeats an earlier one in the batch on the same entity', function (): void {
    $decoded = proposeCustomAttributes(
        $this->convId,
        ['entity_type' => 'company', 'name' => 'Region', 'type' => 'text', 'code' => 'region'],
        ['entity_type' => 'company', 'name' => 'Territory', 'type' => 'text', 'code' => 'region'],
    );

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->sole();

    expect($pending->action_data['name'])->toBe('Region')
        ->and($decoded['skipped_records'])->toBe([
            ['record' => 'Territory', 'reason' => 'A field with code "region" is already in this batch on company.'],
        ]);
});

it('skips an explicit code that matches the code generated for an earlier field in the batch', function (): void {
    $decoded = proposeCustomAttributes(
        $this->convId,
        ['entity_type' => 'company', 'name' => 'Region', 'type' => 'text'],
        ['entity_type' => 'company', 'name' => 'Territory', 'type' => 'text', 'code' => 'region'],
    );

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->sole();

    expect($pending->action_data['name'])->toBe('Region')
        ->and($decoded['skipped_records'])->toBe([
            ['record' => 'Territory', 'reason' => 'A field with code "region" is already in this batch on company.'],
        ]);
});

it('skips a field whose generated code matches an earlier explicit code in the batch', function (): void {
    $decoded = proposeCustomAttributes(
        $this->convId,
        ['entity_type' => 'company', 'name' => 'Territory', 'type' => 'text', 'code' => 'region'],
        ['entity_type' => 'company', 'name' => 'Region', 'type' => 'text'],
    );

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->sole();

    expect($pending->action_data['name'])->toBe('Territory')
        ->and($decoded['skipped_records'])->toBe([
            ['record' => 'Region', 'reason' => 'A field with code "region" is already in this batch on company.'],
        ]);
});

it('skips the fields that would cross the per-entity cap', function (): void {
    CustomAttribute::factory()->create([
        config('custom-attributes.database.column_names.tenant_foreign_key') => $this->workspace->getKey(),
        'entity_type' => 'company',
        'name' => 'Founded',
        'code' => 'founded',
        'type' => 'date',
    ]);

    $cap = DB::table('custom_attributes')
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'company')
        ->count() + 2;

    config(['chat.max_custom_attributes_per_entity' => $cap]);

    $decoded = proposeCustomAttributes(
        $this->convId,
        ['entity_type' => 'company', 'name' => 'Region', 'type' => 'text'],
        ['entity_type' => 'company', 'name' => 'Industry', 'type' => 'text'],
        ['entity_type' => 'company', 'name' => 'Segment', 'type' => 'text'],
    );

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->sole();

    expect($decoded['data']['_batch'])->toBeTrue()
        ->and(array_column($pending->action_data['records'], 'name'))->toBe(['Region', 'Industry'])
        ->and($decoded['skipped_records'])->toBe([
            ['record' => 'Segment', 'reason' => "Cannot create more than {$cap} custom attributes for entity type \"company\"."],
        ]);

    $service = resolve(PendingActionService::class);
    $service->approveItem($pending, $this->owner, 0);
    $service->approveItem($pending->fresh(), $this->owner, 1);

    expect(CustomAttribute::query()->withoutGlobalScope(ActivableScope::class)
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'company')
        ->whereIn('name', ['Region', 'Industry'])
        ->count())->toBe(2);
});

it('returns one error and no proposal when every field fails', function (): void {
    $decoded = proposeCustomAttributes(
        $this->convId,
        ['entity_type' => 'company', 'name' => 'Attachment', 'type' => 'file-upload'],
        ['entity_type' => 'company', 'name' => 'Status', 'type' => 'select'],
    );

    expect($decoded['error'])->toStartWith('No proposal was created; every record failed validation.')
        ->and($decoded['error'])->toContain('Attachment: ')
        ->and($decoded['error'])->toContain('Status: ')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('refuses more fields than one proposal holds', function (): void {
    config(['chat.max_batch_size' => 1]);

    $decoded = proposeCustomAttributes(
        $this->convId,
        ['entity_type' => 'company', 'name' => 'Region', 'type' => 'text'],
        ['entity_type' => 'company', 'name' => 'Industry', 'type' => 'text'],
    );

    expect($decoded['error'])->toBe('Too many records: at most 1 per proposal.')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

function approveSoleFieldProposal(PendingAction $pending, User $owner): CustomAttribute
{
    resolve(PendingActionService::class)->approve($pending, $owner);

    TenantContextService::setTenantId($owner->currentWorkspace->getKey());

    return CustomAttribute::query()
        ->withoutGlobalScope(ActivableScope::class)
        ->where('tenant_id', $owner->currentWorkspace->getKey())
        ->where('name', $pending->action_data['name'])
        ->sole();
}

it('creates a status field with its options', function (): void {
    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'task',
        'name' => 'Workflow',
        'type' => 'status',
        'options' => [['name' => 'Open', 'category' => 'unstarted'], ['name' => 'Shipped', 'category' => 'completed']],
    ]);

    expect($decoded)->not->toHaveKey('error');

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();

    resolve(PendingActionService::class)->approve($pending, $this->owner);

    $field = CustomAttribute::query()
        ->withoutGlobalScope(CustomAttributesActivableScope::class)
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'task')
        ->where('name', 'Workflow')
        ->firstOrFail();

    TenantContextService::setTenantId($this->workspace->getKey());

    expect($field->type)->toBe('status')
        ->and(CustomAttributeOption::query()->where('custom_attribute_id', $field->getKey())->pluck('name')->sort()->values()->all())
        ->toBe(['Open', 'Shipped'])
        ->and($field->optionIdsIn(OptionCategory::Completed))
        ->toBe([(string) $field->options->firstWhere('name', 'Shipped')->getKey()]);
});

it('refuses a status field with no completed option', function (): void {
    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'task',
        'name' => 'Workflow',
        'type' => 'status',
        'options' => [['name' => 'Open', 'category' => 'unstarted'], ['name' => 'Shipped', 'category' => 'started']],
    ]);

    expect($decoded['error'])->toContain('A status field needs at least one option in the Completed category.')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->exists())->toBeFalse();
});

it('rejects a status field with no options', function (): void {
    $decoded = proposeCustomAttributes($this->convId, [
        'entity_type' => 'task',
        'name' => 'Workflow',
        'type' => 'status',
    ]);

    expect($decoded)->toHaveKey('error');
});
