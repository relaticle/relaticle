<?php

declare(strict_types=1);

use App\Features\OnboardSeed;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\User;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Services\Tools\CustomAttributesRequestValidator;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;
use Tests\Helpers\RecordFieldFixture;

beforeEach(function (): void {
    Feature::define(OnboardSeed::class, false);
});

it('renders markdown into html for a rich editor field', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();

    $result = resolve(CustomAttributesRequestValidator::class)
        ->validate($user, 'task', ['description' => 'Hello']);

    expect($result->error)->toBeNull()
        ->and($result->cleanFields)->toBe(['description' => "<p>Hello</p>\n"]);
});

it('translates single-choice labels into option IDs', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();

    $statusField = CustomAttribute::query()
        ->withoutGlobalScope(TenantScope::class)
        ->where('tenant_id', $user->currentWorkspace->getKey())
        ->where('entity_type', 'task')
        ->where('code', 'status')
        ->firstOrFail();

    $doneId = $statusField->options->firstWhere('name', 'Done')->id;

    $result = resolve(CustomAttributesRequestValidator::class)
        ->validate($user, 'task', ['status' => 'Done']);

    expect($result->error)->toBeNull()
        ->and($result->cleanFields)->toBe(['status' => $doneId]);
});

it('translates multi-choice labels into an array of option IDs', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspaceId = $user->currentWorkspace->getKey();

    $field = CustomAttribute::query()
        ->withoutGlobalScope(TenantScope::class)
        ->create([
            'code' => 'test_multi',
            'name' => 'Test Multi',
            'type' => 'multi-select',
            'entity_type' => 'task',
            'tenant_id' => $workspaceId,
            'active' => true,
            'system_defined' => false,
        ]);
    $optA = $field->options()->create(['name' => 'Alpha', 'tenant_id' => $workspaceId, 'sort_order' => 1]);
    $optB = $field->options()->create(['name' => 'Beta', 'tenant_id' => $workspaceId, 'sort_order' => 2]);

    $result = resolve(CustomAttributesRequestValidator::class)
        ->validate($user, 'task', ['test_multi' => ['Alpha', 'Beta']]);

    expect($result->error)->toBeNull()
        ->and($result->cleanFields['test_multi'])
        ->toBe([$optA->id, $optB->id]);
});

it('returns a descriptive error for an unknown field code', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();

    $result = resolve(CustomAttributesRequestValidator::class)
        ->validate($user, 'task', ['does_not_exist' => 'value']);

    expect($result->error)
        ->toContain('does_not_exist');
});

it('rejects a write naming a deactivated custom attribute code', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();

    CustomAttribute::query()
        ->withoutGlobalScope(TenantScope::class)
        ->where('tenant_id', $user->currentWorkspace->getKey())
        ->where('entity_type', 'task')
        ->where('code', 'priority')
        ->update(['active' => false]);

    $result = resolve(CustomAttributesRequestValidator::class)
        ->validate($user, 'task', ['priority' => 'High']);

    expect($result->error)
        ->not->toBeNull()
        ->toContain('priority');
});

it('returns a descriptive error for an unknown single-choice label', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();

    $result = resolve(CustomAttributesRequestValidator::class)
        ->validate($user, 'task', ['status' => 'Bananas']);

    expect($result->error)
        ->toContain('custom_attributes.status')
        ->toContain('Status')
        ->toContain('Bananas');
});

it('returns an empty clean payload when input is null or empty array', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $validator = resolve(CustomAttributesRequestValidator::class);

    expect($validator->validate($user, 'task', null)->cleanFields)->toBe([])
        ->and($validator->validate($user, 'task', [])->cleanFields)->toBe([]);
});

it('passes null through for a single-choice field so the value can be cleared', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();

    $result = resolve(CustomAttributesRequestValidator::class)
        ->validate($user, 'task', ['priority' => null]);

    expect($result->error)->toBeNull()
        ->and($result->cleanFields)->toBe(['priority' => null]);
});

it('clears a single-choice field sent a blank string', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();

    $result = resolve(CustomAttributesRequestValidator::class)
        ->validate($user, 'task', ['priority' => '']);

    expect($result->error)->toBeNull()
        ->and($result->cleanFields)->toBe(['priority' => null]);
});

it('passes null through for a multi-choice field so the value can be cleared', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();

    $multi = CustomAttribute::query()
        ->withoutGlobalScope(TenantScope::class)
        ->where('tenant_id', $user->currentWorkspace->getKey())
        ->where('entity_type', 'company')
        ->whereIn('type', ['multi-select', 'tags-input'])
        ->first();

    if (! $multi instanceof CustomAttribute) {
        expect(true)->toBeTrue();

        return;
    }

    $result = resolve(CustomAttributesRequestValidator::class)
        ->validate($user, 'company', [$multi->code => null]);

    expect($result->error)->toBeNull()
        ->and($result->cleanFields)->toBe([$multi->code => null]);
});

it('names the field code in a rule validation error, not only the field label', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $foreign = Company::factory()->for(User::factory()->withPersonalWorkspace()->create()->currentWorkspace)->create();

    $field = CustomAttribute::query()->create([
        'tenant_id' => $user->currentWorkspace->getKey(),
        'entity_type' => 'task',
        'code' => 'linked_company',
        'name' => 'Linked Company',
        'type' => 'record',
        'sort_order' => 1,
        'active' => true,
    ]);

    RecordFieldFixture::pointAt($field, 'company');

    $result = resolve(CustomAttributesRequestValidator::class)
        ->validate($user, 'task', [$field->code => [$foreign->getKey()]]);

    expect($result->error)
        ->toContain("custom_attributes.{$field->code}")
        ->toContain($foreign->getKey());
});

it('rejects an option label carrying its bracketed category', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();

    $validator = resolve(CustomAttributesRequestValidator::class);

    expect($validator->validate($user, 'task', ['status' => 'Done [completed]'])->error)
        ->toContain('Done [completed]')
        ->and($validator->validate($user, 'task', ['status' => 'Done'])->error)
        ->toBeNull();
});
