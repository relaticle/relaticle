<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Models\CustomAttribute;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Tools\CustomAttribute\ListCustomAttributesTool;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Services\TenantContextService;

mutates(ListCustomAttributesTool::class);

beforeEach(function (): void {
    $this->owner = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;

    Auth::guard('web')->setUser($this->owner);
    $this->actingAs($this->owner);
    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());

    $tenantKey = config('custom-attributes.database.column_names.tenant_foreign_key');

    $this->select = CustomAttribute::factory()->create([
        $tenantKey => $this->workspace->getKey(),
        'entity_type' => 'company',
        'name' => 'Account Tier',
        'type' => 'select',
        'system_defined' => false,
        'active' => true,
    ]);
    $this->select->options()->create([
        $tenantKey => $this->workspace->getKey(),
        'name' => 'Gold',
        'sort_order' => 0,
    ]);

    $this->inactive = CustomAttribute::factory()->create([
        $tenantKey => $this->workspace->getKey(),
        'entity_type' => 'opportunity',
        'name' => 'Legacy',
        'type' => 'text',
        'system_defined' => false,
        'active' => false,
    ]);
});

afterEach(function (): void {
    TenantContextService::setTenantId(null);
});

it('lists custom attribute definitions with code, type, active status and options', function (): void {
    $result = resolve(ListCustomAttributesTool::class)->handle(new Request([]));
    $decoded = json_decode($result, true);

    $fields = collect($decoded['custom_attributes']);

    $account = $fields->firstWhere('code', $this->select->code);
    expect($account)->not->toBeNull()
        ->and($account['entity_type'])->toBe('company')
        ->and($account['name'])->toBe('Account Tier')
        ->and($account['type'])->toBe('select')
        ->and($account['active'])->toBeTrue()
        ->and($account['options'])->toContain('Gold');

    $legacy = $fields->firstWhere('code', $this->inactive->code);
    expect($legacy)->not->toBeNull()
        ->and($legacy['active'])->toBeFalse();
});

it('filters by entity_type', function (): void {
    $result = resolve(ListCustomAttributesTool::class)->handle(new Request(['entity_type' => 'company']));
    $decoded = json_decode($result, true);

    $entities = collect($decoded['custom_attributes'])->pluck('entity_type')->unique()->values()->all();

    expect($entities)->toBe(['company']);
});

it('does not leak custom attributes from another workspace', function (): void {
    $otherOwner = User::factory()->withPersonalWorkspace()->create();
    $tenantKey = config('custom-attributes.database.column_names.tenant_foreign_key');
    CustomAttribute::factory()->create([
        $tenantKey => $otherOwner->currentWorkspace->getKey(),
        'entity_type' => 'company',
        'name' => 'Secret Field',
        'type' => 'text',
        'system_defined' => false,
        'active' => true,
    ]);

    $result = resolve(ListCustomAttributesTool::class)->handle(new Request([]));
    $codes = collect(json_decode($result, true)['custom_attributes'])->pluck('name')->all();

    expect($codes)->not->toContain('Secret Field');
});

it('returns the current settings and the settable ones so a change starts from the real value', function (): void {
    $amount = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where(config('custom-attributes.database.column_names.tenant_foreign_key'), $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'amount')
        ->firstOrFail();

    $amount->forceFill(['settings' => new CustomAttributeSettingsData(additional: [
        'currency_code' => 'EUR',
        'display_type' => 'code',
        'decimal_places' => 0,
    ])])->save();

    $payload = json_decode(resolve(ListCustomAttributesTool::class)->handle(new Request(['entity_type' => 'opportunity'])), true);
    $amount = collect($payload['custom_attributes'])->firstWhere('code', 'amount');

    expect($amount['settings'])->toMatchArray([
        'currency_code' => 'EUR',
        'display_type' => 'code',
        'decimal_places' => 0,
    ])
        ->and($amount['settings'])->not->toHaveKeys(['visible_in_list', 'visible_in_view', 'list_toggleable_hidden']);
});

it('lists no searchable setting for a field', function (): void {
    $payload = json_decode(resolve(ListCustomAttributesTool::class)->handle(new Request(['entity_type' => 'company'])), true);

    expect($payload['custom_attributes'])->not->toBeEmpty()
        ->and(collect($payload['custom_attributes'])->every(fn (array $field): bool => ! array_key_exists('searchable', $field['settings'])))->toBeTrue();
});

it('offers uniqueness on a regular text field but not on a system one', function (): void {
    $tenantKey = config('custom-attributes.database.column_names.tenant_foreign_key');

    foreach ([['Region', false], ['Legal name', true]] as [$name, $systemDefined]) {
        CustomAttribute::factory()->create([
            $tenantKey => $this->workspace->getKey(),
            'entity_type' => 'people',
            'name' => $name,
            'type' => 'text',
            'system_defined' => $systemDefined,
            'active' => true,
        ]);
    }

    $payload = json_decode(resolve(ListCustomAttributesTool::class)->handle(new Request(['entity_type' => 'people'])), true);
    $fields = collect($payload['custom_attributes']);

    expect($fields->firstWhere('name', 'Region')['settings'])->toHaveKey('unique_per_entity_type')
        ->and($fields->firstWhere('name', 'Legal name')['settings'])->not->toHaveKey('unique_per_entity_type');
});

it('reports whether each field rejects duplicates, including system fields that cannot change it', function (): void {
    $tenantKey = config('custom-attributes.database.column_names.tenant_foreign_key');

    foreach ([['Emails', true, true], ['Region', false, false]] as [$name, $systemDefined, $unique]) {
        CustomAttribute::factory()->create([
            $tenantKey => $this->workspace->getKey(),
            'entity_type' => 'people',
            'name' => $name,
            'type' => 'text',
            'system_defined' => $systemDefined,
            'active' => true,
            'settings' => new CustomAttributeSettingsData(unique_per_entity_type: $unique),
        ]);
    }

    $fields = collect(json_decode(resolve(ListCustomAttributesTool::class)->handle(new Request(['entity_type' => 'people'])), true)['custom_attributes']);

    expect($fields->firstWhere('name', 'Emails')['unique'])->toBeTrue()
        ->and($fields->firstWhere('name', 'Emails')['settings'])->not->toHaveKey('unique_per_entity_type')
        ->and($fields->firstWhere('name', 'Region')['unique'])->toBeFalse();
});

it('shows each status option with its category and each relationship with its other side', function (): void {
    $partners = resolve(CreateCustomAttribute::class)->execute($this->owner, [
        'entity_type' => 'opportunity',
        'name' => 'Partners',
        'type' => 'relationship',
        'lookup_type' => 'company',
        'relationship' => ['cardinality' => 'many_to_many', 'paired_field_name' => 'Partner opportunities'],
    ]);
    resolve(CreateCustomAttribute::class)->execute($this->owner, [
        'entity_type' => 'task',
        'name' => 'Review state',
        'type' => 'status',
        'options' => [['name' => 'Waiting'], ['name' => 'Approved', 'category' => 'completed'], ['name' => 'Rejected', 'category' => 'cancelled']],
    ]);

    $fields = collect(json_decode(resolve(ListCustomAttributesTool::class)->handle(new Request([])), true)['custom_attributes']);

    expect($fields->firstWhere('name', 'Review state')['options'])->toBe(['Waiting', 'Approved [completed]', 'Rejected [cancelled]'])
        ->and($fields->firstWhere('code', $partners->code)['link'])->toBe(['links_to' => 'company', 'cardinality' => 'many_to_many', 'symmetric' => false, 'paired_field' => 'Partner opportunities'])
        ->and($fields->firstWhere('name', 'Partner opportunities')['link']['paired_field'])->toBe('Partners')
        ->and($fields->firstWhere('name', 'Account Tier'))->not->toHaveKey('link');
});
