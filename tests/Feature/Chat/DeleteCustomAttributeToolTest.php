<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\DeleteCustomAttribute;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CustomAttributeDefinitionValidator;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Tools\CustomAttribute\DeleteCustomAttributeTool;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(DeleteCustomAttributeTool::class, DeleteCustomAttribute::class, CustomAttributeDefinitionValidator::class);

beforeEach(function (): void {
    $this->owner = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;

    Auth::guard('web')->setUser($this->owner);
    $this->actingAs($this->owner);
    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());

    $this->field = deletableField($this->workspace, 'industry', 'Industry');

    $this->convId = '019df900-8888-7000-8000-000000000005';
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

/**
 * @param  array<string, mixed>  $attributes
 */
function deletableField(Workspace $workspace, string $code, string $name, array $attributes = []): CustomAttribute
{
    return CustomAttribute::factory()->create([
        'tenant_id' => $workspace->getKey(),
        'entity_type' => 'company',
        'code' => $code,
        'name' => $name,
        'type' => 'text',
        'system_defined' => false,
        'active' => true,
        ...$attributes,
    ]);
}

/**
 * @param  list<array<string, mixed>>  $records
 * @return array<string, mixed>
 */
function proposeFieldDelete(string $convId, array $records): array
{
    $tool = resolve(DeleteCustomAttributeTool::class);
    $tool->setConversationId($convId);

    return json_decode($tool->handle(new Request(['records' => $records])), true);
}

function fieldExists(CustomAttribute $field): bool
{
    return DB::table('custom_attributes')->where('id', $field->getKey())->exists();
}

function storedValueCount(CustomAttribute $field): int
{
    return DB::table('custom_attribute_values')->where('custom_attribute_id', $field->getKey())->count();
}

it('proposes deleting a field and removes it with its options on approval', function (): void {
    $select = deletableField($this->workspace, 'tier', 'Tier', ['type' => 'select']);

    CustomAttributeOption::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'custom_attribute_id' => $select->getKey(),
        'name' => 'Gold',
        'sort_order' => 1,
    ]);

    $result = proposeFieldDelete($this->convId, [['entity_type' => 'company', 'code' => 'tier']]);

    expect($result['type'])->toBe('pending_action')
        ->and($result['operation'])->toBe('delete')
        ->and($result['entity_type'])->toBe('custom_attribute')
        ->and($result['data'])->toBe(['records' => [['entity_type' => 'company', 'code' => 'tier']]])
        ->and($result['meta']['agent_should_stop'])->toBeTrue()
        ->and(array_keys($result))->toBe(['type', 'pending_action_id', 'turn_id', 'action', 'entity_type', 'operation', 'data', 'display', 'summary', 'meta']);

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();

    expect($pending->action_class)->toBe(DeleteCustomAttribute::class)
        ->and($pending->operation)->toBe(PendingActionOperation::Delete)
        ->and($pending->status)->toBe(PendingActionStatus::Pending)
        ->and($pending->action_data)->toBe(['_record_ids' => [$select->getKey()], '_model_class' => CustomAttribute::class])
        ->and($pending->display_data['summary'])->toBe('Delete custom attribute "Tier"')
        ->and(collect($pending->display_data['fields'])->pluck('value', 'label')->all())->toBe([
            'Name' => 'Tier',
            'Record type' => 'Company',
            'Values deleted' => 'None. No record holds a value for it.',
            'Options deleted' => 'Gold',
        ]);

    resolve(PendingActionService::class)->approve($pending, $this->owner);

    expect(fieldExists($select))->toBeFalse()
        ->and(DB::table('custom_attribute_options')->where('custom_attribute_id', $select->getKey())->count())->toBe(0)
        ->and(fieldExists($this->field))->toBeTrue();
});

it('deletes an inactive field together with the values records hold, and says how many on the card', function (): void {
    Company::factory()->count(2)->for($this->workspace)->create()
        ->each(fn (Company $company) => $company->saveCustomAttributeValue($this->field, 'SaaS'));
    $this->field->deactivate();

    proposeFieldDelete($this->convId, [['entity_type' => 'company', 'code' => 'industry']]);

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();

    expect(collect($pending->display_data['fields'])->pluck('value', 'label')->all())
        ->toBe(['Name' => 'Industry', 'Record type' => 'Company', 'Values deleted' => 'The values on 2 records'])
        ->and(storedValueCount($this->field))->toBe(2);

    resolve(PendingActionService::class)->approve($pending, $this->owner);

    expect(fieldExists($this->field))->toBeFalse()
        ->and(storedValueCount($this->field))->toBe(0);
});

it('refuses an active field that records still hold values for and names deactivation', function (): void {
    Company::factory()->for($this->workspace)->create()->saveCustomAttributeValue($this->field, 'SaaS');

    $result = proposeFieldDelete($this->convId, [['entity_type' => 'company', 'code' => 'industry']]);

    expect($result['error'])->toContain('Deactivate the field first')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0)
        ->and(fieldExists($this->field))->toBeTrue();
});

it('refuses a system-defined field', function (): void {
    deletableField($this->workspace, 'locked', 'Locked', ['system_defined' => true, 'active' => false]);

    $result = proposeFieldDelete($this->convId, [['entity_type' => 'company', 'code' => 'locked']]);

    expect($result['error'])->toContain('system-defined field and cannot be deleted')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('refuses a member with the role error and creates no proposal', function (): void {
    $member = User::factory()->create();
    $member->workspaces()->attach($this->workspace, ['role' => 'member']);
    $member->switchWorkspace($this->workspace);

    Auth::guard('web')->setUser($member);
    $this->actingAs($member);

    $result = proposeFieldDelete($this->convId, [['entity_type' => 'company', 'code' => 'industry']]);

    expect($result['error'])->toContain('workspace role does not allow that')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('does not reach a field of another workspace', function (): void {
    $other = User::factory()->withPersonalWorkspace()->create();
    $foreign = deletableField($other->currentWorkspace, 'foreign_only', 'Foreign');

    $result = proposeFieldDelete($this->convId, [['entity_type' => 'company', 'code' => 'foreign_only']]);

    expect($result['error'])->toContain('No custom attribute with code "foreign_only"')
        ->and(fieldExists($foreign))->toBeTrue();
});

it('refuses the same field twice in one proposal', function (): void {
    $result = proposeFieldDelete($this->convId, [
        ['entity_type' => 'company', 'code' => 'industry'],
        ['entity_type' => 'company', 'code' => 'industry'],
    ]);

    expect($result['error'])->toContain('already in this proposal')
        ->and(PendingAction::query()->where('conversation_id', $this->convId)->count())->toBe(0);
});

it('fails approval when a record got a value after the proposal, and keeps the field', function (): void {
    proposeFieldDelete($this->convId, [['entity_type' => 'company', 'code' => 'industry']]);

    Company::factory()->for($this->workspace)->create()->saveCustomAttributeValue($this->field, 'SaaS');

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();

    expect(fn () => resolve(PendingActionService::class)->approve($pending, $this->owner))
        ->toThrow(ValidationException::class, 'Deactivate the field first');

    expect(fieldExists($this->field))->toBeTrue()
        ->and(storedValueCount($this->field))->toBe(1);
});

it('refuses a member who approves a proposal an owner filed', function (): void {
    proposeFieldDelete($this->convId, [['entity_type' => 'company', 'code' => 'industry']]);

    $member = User::factory()->create();
    $member->workspaces()->attach($this->workspace, ['role' => 'member']);
    $member->switchWorkspace($this->workspace);

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();

    expect(fn () => resolve(PendingActionService::class)->approve($pending, $member))
        ->toThrow(HttpException::class);

    expect(fieldExists($this->field))->toBeTrue();
});

it('batches several fields into one per-item proposal and deletes each on its own approval', function (): void {
    $region = deletableField($this->workspace, 'region', 'Region');
    $legacy = deletableField($this->workspace, 'legacy', 'Legacy', ['active' => false]);

    $result = proposeFieldDelete($this->convId, [
        ['entity_type' => 'company', 'code' => 'industry'],
        ['entity_type' => 'company', 'code' => 'region'],
        ['entity_type' => 'company', 'code' => 'legacy'],
    ]);

    $pending = PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail();

    expect($result['data']['records'])->toHaveCount(3)
        ->and($pending->action_data['_batch'])->toBeTrue()
        ->and($pending->action_data['records'][2])->toBe(['_record_id' => $legacy->getKey(), '_model_class' => CustomAttribute::class])
        ->and($pending->display_data['summary'])->toBe('Delete 3 custom attributes')
        ->and($pending->display_data['items'])->toHaveCount(3);

    DB::table('custom_attributes')->where('id', $region->getKey())->delete();

    $service = resolve(PendingActionService::class);
    $service->approveItem($pending, $this->owner, 0);
    expect(fn () => $service->approveItem($pending->fresh(), $this->owner, 1))->toThrow(RuntimeException::class);
    $service->approveItem($pending->fresh(), $this->owner, 2);

    expect(fieldExists($this->field))->toBeFalse()
        ->and(fieldExists($legacy))->toBeFalse();
});

it('names the options of an encrypted field in plain text on the card', function (): void {
    $select = deletableField($this->workspace, 'tier', 'Tier', [
        'type' => 'select',
        'settings' => new CustomAttributeSettingsData(encrypted: true),
    ]);

    foreach (['Gold', 'Silver'] as $index => $name) {
        CustomAttributeOption::query()->create([
            'tenant_id' => $this->workspace->getKey(),
            'custom_attribute_id' => $select->getKey(),
            'name' => $name,
            'sort_order' => $index + 1,
        ]);
    }

    $result = proposeFieldDelete($this->convId, [['entity_type' => 'company', 'code' => 'tier']]);

    expect($result['display']['fields'])->toContain(['label' => 'Options deleted', 'value' => 'Gold, Silver', 'type' => 'badges', 'values' => ['Gold', 'Silver']]);
});

it('proposes deleting an active field whose only value rows are empty', function (): void {
    $company = Company::factory()->for($this->workspace)->create();

    DB::table('custom_attribute_values')->insert([
        'id' => (string) Str::ulid(),
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'company',
        'entity_id' => $company->getKey(),
        'custom_attribute_id' => $this->field->getKey(),
    ]);

    $result = proposeFieldDelete($this->convId, [['entity_type' => 'company', 'code' => 'industry']]);

    expect($result['type'])->toBe('pending_action')
        ->and($result['display']['fields'])->toContain(['label' => 'Values deleted', 'value' => 'None. No record holds a value for it.']);

    resolve(PendingActionService::class)->approve(PendingAction::query()->where('conversation_id', $this->convId)->firstOrFail(), $this->owner);

    expect(fieldExists($this->field))->toBeFalse()
        ->and(storedValueCount($this->field))->toBe(0);
});

it('treats a multi-select field holding only empty lists as unused', function (): void {
    $segments = deletableField($this->workspace, 'segments', 'Segments', ['type' => 'multi-select']);
    $company = Company::factory()->for($this->workspace)->create();

    DB::table('custom_attribute_values')->insert([
        'id' => (string) Str::ulid(),
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'company',
        'entity_id' => $company->getKey(),
        'custom_attribute_id' => $segments->getKey(),
        'json_value' => '[]',
    ]);

    expect($segments->hasValues())->toBeFalse();

    DB::table('custom_attribute_values')->where('custom_attribute_id', $segments->getKey())->update(['json_value' => '["a"]']);

    expect($segments->hasValues())->toBeTrue();
});
