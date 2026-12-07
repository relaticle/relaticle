<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\CustomAttributesController;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Models\Workspace;
use Laravel\Sanctum\Sanctum;
use Relaticle\CustomAttributes\Data\CustomAttributeOptionSettingsData;
use Relaticle\CustomAttributes\Enums\OptionCategory;

mutates(CustomAttributesController::class);

beforeEach(function () {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->personalWorkspace();

    $this->seededCount = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->id)
        ->where('active', true)
        ->count();
});

it('requires authentication', function (): void {
    $this->getJson('/api/v1/custom-attributes')->assertUnauthorized();
});

it('can list custom attributes with expected structure', function (): void {
    Sanctum::actingAs($this->user);

    CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->id,
        'entity_type' => 'company',
        'code' => 'cf_industry',
        'name' => 'Industry',
        'type' => 'text',
        'sort_order' => 1,
        'active' => true,
    ]);

    $response = $this->getJson('/api/v1/custom-attributes?per_page=100');

    $response->assertOk()
        ->assertJsonCount($this->seededCount + 1, 'data');

    $field = collect($response->json('data'))
        ->first(fn ($item) => ($item['attributes']['code'] ?? null) === 'cf_industry');

    expect($field)
        ->not->toBeNull()
        ->and($field['attributes']['name'])->toBe('Industry')
        ->and($field['attributes']['type'])->toBe('text')
        ->and($field['attributes']['entity_type'])->toBe('company')
        ->and($field['attributes'])->toHaveKeys(['code', 'name', 'type', 'entity_type', 'required', 'unique', 'created_at', 'updated_at'])
        ->and($field)->toHaveKeys(['id', 'type'])
        ->and($field['type'])->toBe('custom_attributes');
});

it('returns required as false for every custom attribute', function (): void {
    Sanctum::actingAs($this->user);

    CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->id,
        'entity_type' => 'company',
        'code' => 'cf_notes',
        'name' => 'Notes',
        'type' => 'text',
        'sort_order' => 1,
        'active' => true,
    ]);

    $response = $this->getJson('/api/v1/custom-attributes?per_page=100');

    $response->assertOk();

    $field = collect($response->json('data'))
        ->first(fn ($item) => ($item['attributes']['code'] ?? null) === 'cf_notes');

    expect($field)->not->toBeNull()
        ->and($field['attributes']['required'])->toBeFalse();
});

it('reports which fields are unique per entity type', function (): void {
    Sanctum::actingAs($this->user);

    $fields = collect($this->getJson('/api/v1/custom-attributes?per_page=100')->assertOk()->json('data'))
        ->mapWithKeys(fn (array $item): array => ["{$item['attributes']['entity_type']}.{$item['attributes']['code']}" => $item['attributes']['unique']]);

    expect($fields['people.emails'])->toBeTrue()
        ->and($fields['company.domains'])->toBeTrue()
        ->and($fields['people.job_title'])->toBeFalse();
});

it('can filter by entity_type', function (): void {
    Sanctum::actingAs($this->user);

    CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->id,
        'entity_type' => 'company',
        'code' => 'cf_industry',
        'name' => 'Industry',
        'type' => 'text',
        'sort_order' => 1,
        'active' => true,
    ]);

    CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->id,
        'entity_type' => 'people',
        'code' => 'cf_birthday',
        'name' => 'Birthday',
        'type' => 'date',
        'sort_order' => 1,
        'active' => true,
    ]);

    $response = $this->getJson('/api/v1/custom-attributes?entity_type=company&per_page=100');

    $response->assertOk();

    $entityTypes = collect($response->json('data'))->pluck('attributes.entity_type')->unique();

    expect($entityTypes->all())->toBe(['company']);

    $codes = collect($response->json('data'))->pluck('attributes.code');
    expect($codes)->toContain('cf_industry');
    expect($codes)->not->toContain('cf_birthday');
});

it('does not return custom attributes from other workspaces', function (): void {
    Sanctum::actingAs($this->user);

    $otherWorkspace = Workspace::factory()->create();

    CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->id,
        'entity_type' => 'company',
        'code' => 'cf_own_field',
        'name' => 'Own Field',
        'type' => 'text',
        'sort_order' => 1,
        'active' => true,
    ]);

    CustomAttribute::factory()->create([
        'tenant_id' => $otherWorkspace->id,
        'entity_type' => 'company',
        'code' => 'cf_secret_field',
        'name' => 'Secret Field',
        'type' => 'text',
        'sort_order' => 1,
        'active' => true,
    ]);

    $response = $this->getJson('/api/v1/custom-attributes?per_page=100');

    $response->assertOk();

    $codes = collect($response->json('data'))->pluck('attributes.code');
    expect($codes)->toContain('cf_own_field');
    expect($codes)->not->toContain('cf_secret_field');
});

it('includes options for select fields', function (): void {
    Sanctum::actingAs($this->user);

    $field = CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->id,
        'entity_type' => 'company',
        'code' => 'cf_status',
        'name' => 'Status',
        'type' => 'status',
        'sort_order' => 1,
        'active' => true,
    ]);

    $field->options()->createMany([
        ['name' => 'Active', 'sort_order' => 1, 'tenant_id' => $this->workspace->id, 'settings' => new CustomAttributeOptionSettingsData(category: OptionCategory::Started)],
        ['name' => 'Inactive', 'sort_order' => 2, 'tenant_id' => $this->workspace->id],
    ]);

    $response = $this->getJson('/api/v1/custom-attributes?per_page=100');

    $response->assertOk();

    $fieldData = collect($response->json('data'))
        ->first(fn ($item) => ($item['attributes']['code'] ?? null) === 'cf_status');

    expect($fieldData)->not->toBeNull()
        ->and($fieldData['attributes']['options'])->toHaveCount(2)
        ->and($fieldData['attributes']['options'][0]['label'])->toBe('Active')
        ->and($fieldData['attributes']['options'][0])->toHaveKey('value')
        ->and($fieldData['attributes']['options'][0]['category'])->toBe('started')
        ->and($fieldData['attributes']['options'][1]['category'])->toBeNull();
});

it('paginates results by default', function (): void {
    Sanctum::actingAs($this->user);

    foreach (range(1, 20) as $i) {
        CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->id,
            'entity_type' => 'company',
            'code' => "cf_field_{$i}",
            'name' => "Field {$i}",
            'type' => 'text',
            'sort_order' => $i,
            'active' => true,
        ]);
    }

    $response = $this->getJson('/api/v1/custom-attributes');

    $response->assertOk()
        ->assertJsonStructure(['data', 'links', 'meta'])
        ->assertJsonPath('meta.per_page', 15);

    expect($response->json('data'))->toHaveCount(min(15, $this->seededCount + 20));
});

it('respects per_page parameter', function (): void {
    Sanctum::actingAs($this->user);

    foreach (range(1, 10) as $i) {
        CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->id,
            'entity_type' => 'company',
            'code' => "cf_page_field_{$i}",
            'name' => "Page Field {$i}",
            'type' => 'text',
            'sort_order' => $i,
            'active' => true,
        ]);
    }

    $response = $this->getJson('/api/v1/custom-attributes?per_page=5');

    $response->assertOk()
        ->assertJsonPath('meta.per_page', 5);

    expect($response->json('data'))->toHaveCount(5);
});

it('caps per_page at 100', function (): void {
    Sanctum::actingAs($this->user);

    $response = $this->getJson('/api/v1/custom-attributes?per_page=200');

    $response->assertUnprocessable();
});

it('rejects non-integer per_page', function (): void {
    Sanctum::actingAs($this->user);

    $response = $this->getJson('/api/v1/custom-attributes?per_page=abc');

    $response->assertUnprocessable();
});

it('supports page navigation', function (): void {
    Sanctum::actingAs($this->user);

    foreach (range(1, 5) as $i) {
        CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->id,
            'entity_type' => 'company',
            'code' => "cf_nav_field_{$i}",
            'name' => "Nav Field {$i}",
            'type' => 'text',
            'sort_order' => $i,
            'active' => true,
        ]);
    }

    $totalFields = $this->seededCount + 5;

    $page1 = $this->getJson('/api/v1/custom-attributes?per_page=3');
    $page1->assertOk()
        ->assertJsonPath('meta.per_page', 3)
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.total', $totalFields);

    expect($page1->json('data'))->toHaveCount(3);

    $page2 = $this->getJson('/api/v1/custom-attributes?per_page=3&page=2');
    $page2->assertOk()
        ->assertJsonPath('meta.current_page', 2);

    expect($page2->json('data'))->toHaveCount(min(3, $totalFields - 3));
});

it('excludes inactive custom attributes', function (): void {
    Sanctum::actingAs($this->user);

    CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->id,
        'entity_type' => 'company',
        'code' => 'cf_active_field',
        'name' => 'Active Field',
        'type' => 'text',
        'sort_order' => 1,
        'active' => true,
    ]);

    CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->id,
        'entity_type' => 'company',
        'code' => 'cf_inactive_field',
        'name' => 'Inactive Field',
        'type' => 'text',
        'sort_order' => 2,
        'active' => false,
    ]);

    $response = $this->getJson('/api/v1/custom-attributes?per_page=100');

    $response->assertOk();

    $codes = collect($response->json('data'))->pluck('attributes.code');
    expect($codes)->toContain('cf_active_field');
    expect($codes)->not->toContain('cf_inactive_field');
});

it('rejects a page number past the last one the custom attribute list serves', function (int $page): void {
    Sanctum::actingAs($this->user);

    $this->getJson("/api/v1/custom-attributes?page={$page}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['page']);
})->with([
    'one past the cap' => [1_000_001],
    'the largest integer' => [PHP_INT_MAX],
]);
