<?php

declare(strict_types=1);

use App\Actions\Company\CreateCompany;
use App\Actions\Company\DeleteCompany;
use App\Actions\Company\UpdateCompany;
use App\Actions\CustomFields\CreateCustomField;
use App\Enums\CreationSource;
use App\Http\Controllers\Api\V1\CompaniesController;
use App\Http\Resources\V1\CompanyResource;
use App\Models\Company;
use App\Models\CustomField;
use App\Models\CustomFieldSection;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Companies\CompaniesQuery;
use App\Queries\Concerns\ListsEntity;
use App\Support\CustomFields\IncludedCustomFields;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Sanctum\Sanctum;
use Relaticle\CustomFields\Data\CustomFieldSettingsData;
use Relaticle\CustomFields\Models\CustomFieldValue;
use Relaticle\CustomFields\Services\TenantContextService;
use Tests\Helpers\LegacyCompanyDomains;
use Tests\Helpers\WorkspaceCustomField;

mutates(
    CompaniesController::class,
    CreateCompany::class,
    UpdateCompany::class,
    DeleteCompany::class,
    CompaniesQuery::class,
    ListsEntity::class,
    CompanyResource::class,
    IncludedCustomFields::class,
);

beforeEach(function () {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->personalWorkspace();
});

it('requires authentication', function (): void {
    $this->getJson('/api/v1/companies')->assertUnauthorized();
});

it('can list companies', function (): void {
    Sanctum::actingAs($this->user);

    $seeded = Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $this->workspace->id)->count();
    Company::factory(3)->recycle([$this->user, $this->workspace])->create();

    $this->getJson('/api/v1/companies')
        ->assertOk()
        ->assertJsonCount($seeded + 3, 'data')
        ->assertJsonStructure(['data' => [['id', 'type', 'attributes']]]);
});

it('can create a company', function (): void {
    Sanctum::actingAs($this->user);

    $this->postJson('/api/v1/companies', ['name' => 'Acme Corp'])
        ->assertCreated()
        ->assertValid()
        ->assertJson(fn (AssertableJson $json) => $json
            ->has('data', fn (AssertableJson $json) => $json
                ->whereType('id', 'string')
                ->where('type', 'companies')
                ->has('attributes', fn (AssertableJson $json) => $json
                    ->where('name', 'Acme Corp')
                    ->where('creation_source', CreationSource::API->value)
                    ->whereType('created_at', 'string')
                    ->whereType('custom_fields', 'array')
                    ->etc()
                )
                ->etc()
            )
        );

    $this->assertDatabaseHas('companies', ['name' => 'Acme Corp', 'workspace_id' => $this->workspace->id]);
});

it('validates required fields on create', function (): void {
    Sanctum::actingAs($this->user);

    $this->postJson('/api/v1/companies', [])
        ->assertUnprocessable()
        ->assertInvalid(['name']);
});

it('can show a company', function (): void {
    Sanctum::actingAs($this->user);

    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Show Test']);

    $this->getJson("/api/v1/companies/{$company->id}")
        ->assertOk()
        ->assertJson(fn (AssertableJson $json) => $json
            ->has('data', fn (AssertableJson $json) => $json
                ->where('id', $company->id)
                ->where('type', 'companies')
                ->has('attributes', fn (AssertableJson $json) => $json
                    ->where('name', 'Show Test')
                    ->whereType('creation_source', 'string')
                    ->whereType('custom_fields', 'array')
                    ->missing('workspace_id')
                    ->missing('creator_id')
                    ->etc()
                )
                ->etc()
            )
        );
});

it('can update a company', function (): void {
    Sanctum::actingAs($this->user);

    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    $this->putJson("/api/v1/companies/{$company->id}", ['name' => 'Updated Name'])
        ->assertOk()
        ->assertValid()
        ->assertJson(fn (AssertableJson $json) => $json
            ->has('data', fn (AssertableJson $json) => $json
                ->where('id', $company->id)
                ->where('type', 'companies')
                ->has('attributes', fn (AssertableJson $json) => $json
                    ->where('name', 'Updated Name')
                    ->etc()
                )
                ->etc()
            )
        );
});

it('can delete a company', function (): void {
    Sanctum::actingAs($this->user);

    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    $this->deleteJson("/api/v1/companies/{$company->id}")
        ->assertNoContent();

    $this->assertSoftDeleted('companies', ['id' => $company->id]);
});

it('scopes companies to current workspace', function (): void {
    $otherCompany = Company::withoutEvents(fn () => Company::factory()->create(['workspace_id' => Workspace::factory()->create()->id]));

    Sanctum::actingAs($this->user);

    $ownCompany = Company::factory()->recycle([$this->user, $this->workspace])->create();

    $response = $this->getJson('/api/v1/companies');

    $response->assertOk();

    $ids = collect($response->json('data'))->pluck('id');
    expect($ids)->toContain($ownCompany->id);
    expect($ids)->not->toContain($otherCompany->id);
});

describe('cross-tenant isolation', function (): void {
    it('cannot show a company from another workspace', function (): void {
        Sanctum::actingAs($this->user);

        $otherWorkspace = Workspace::factory()->create();
        $otherCompany = Company::withoutEvents(fn () => Company::factory()->create(['workspace_id' => $otherWorkspace->id]));

        $this->getJson("/api/v1/companies/{$otherCompany->id}")
            ->assertNotFound();
    });

    it('cannot update a company from another workspace', function (): void {
        Sanctum::actingAs($this->user);

        $otherWorkspace = Workspace::factory()->create();
        $otherCompany = Company::withoutEvents(fn () => Company::factory()->create(['workspace_id' => $otherWorkspace->id]));

        $this->putJson("/api/v1/companies/{$otherCompany->id}", ['name' => 'Hacked'])
            ->assertNotFound();
    });

    it('cannot delete a company from another workspace', function (): void {
        Sanctum::actingAs($this->user);

        $otherWorkspace = Workspace::factory()->create();
        $otherCompany = Company::withoutEvents(fn () => Company::factory()->create(['workspace_id' => $otherWorkspace->id]));

        $this->deleteJson("/api/v1/companies/{$otherCompany->id}")
            ->assertNotFound();
    });
});

describe('includes', function (): void {
    it('can include relations on list endpoint', function (): void {
        Sanctum::actingAs($this->user);

        Company::factory()->recycle([$this->user, $this->workspace])->create();

        $this->getJson('/api/v1/companies?include=creator')
            ->assertOk()
            ->assertJson(fn (AssertableJson $json) => $json
                ->has('data.0.relationships.creator')
                ->has('included')
                ->etc()
            );
    });

    it('returns the custom fields of people included on show endpoint', function (): void {
        Sanctum::actingAs($this->user);

        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
        $person = People::factory()->recycle([$this->user, $this->workspace])->create(['company_id' => $company->id]);
        $this->putJson("/api/v1/people/{$person->id}", ['custom_fields' => ['job_title' => 'VP Sales']])->assertOk();

        $this->getJson("/api/v1/companies/{$company->id}?include=people")
            ->assertOk()
            ->assertJsonPath('included.0.attributes.custom_fields.job_title', 'VP Sales');
    });

    it('loads the custom fields of nested includes once for every included record', function (): void {
        Sanctum::actingAs($this->user);

        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
        People::factory(3)->recycle([$this->user, $this->workspace])->create(['company_id' => $company->id])
            ->each(fn (People $person) => Opportunity::factory()->recycle([$this->user, $this->workspace])->create([
                'company_id' => $company->id,
                'contact_id' => $person->id,
            ]));

        $valueQueries = 0;
        DB::listen(function (QueryExecuted $query) use (&$valueQueries): void {
            $valueQueries += (int) str_contains($query->sql, 'from "custom_field_values"');
        });

        $this->getJson("/api/v1/companies/{$company->id}?include=opportunities.contact")
            ->assertOk()
            ->assertJsonCount(6, 'included');

        expect($valueQueries)->toBe(3);
    });

    it('resolves the record links of included people in one lookup', function (): void {
        Sanctum::actingAs($this->user);

        $field = resolve(CreateCustomField::class)->execute($this->user, ['entity_type' => 'people', 'name' => 'Partner', 'code' => 'partner', 'type' => 'record', 'lookup_type' => 'company']);
        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
        People::factory(3)->recycle([$this->user, $this->workspace])->create(['company_id' => $company->id])
            ->each(fn (People $person) => $person->saveCustomFieldValue($field, [Company::factory()->recycle([$this->user, $this->workspace])->create()->id]));

        $nameLookups = 0;
        DB::listen(function (QueryExecuted $query) use (&$nameLookups): void {
            $nameLookups += (int) str_starts_with($query->sql, 'select "name", "id" from "companies"');
        });

        $this->getJson("/api/v1/companies/{$company->id}?include=people")
            ->assertOk()
            ->assertJsonCount(3, 'included');

        expect($nameLookups)->toBe(1);
    });

    it('expands an include sent as a list', function (): void {
        Sanctum::actingAs($this->user);

        Company::factory()->recycle([$this->user, $this->workspace])->create();

        $this->getJson('/api/v1/companies?include[]=creator&include[]=accountOwner')
            ->assertOk()
            ->assertJson(fn (AssertableJson $json) => $json
                ->has('data.0.relationships.creator')
                ->has('included')
                ->etc()
            );
    });

    it('can include relations on show endpoint with full structure', function (): void {
        Sanctum::actingAs($this->user);

        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

        $this->getJson("/api/v1/companies/{$company->id}?include=creator")
            ->assertOk()
            ->assertJson(fn (AssertableJson $json) => $json
                ->has('data.relationships.creator.data', fn (AssertableJson $json) => $json
                    ->whereType('id', 'string')
                    ->where('type', 'users')
                )
                ->has('included.0', fn (AssertableJson $json) => $json
                    ->whereType('id', 'string')
                    ->where('type', 'users')
                    ->has('attributes', fn (AssertableJson $json) => $json
                        ->has('name')
                        ->has('email')
                    )
                    ->etc()
                )
                ->etc()
            );
    });

    it('can include multiple relations', function (): void {
        Sanctum::actingAs($this->user);

        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

        $this->getJson("/api/v1/companies/{$company->id}?include=creator,people")
            ->assertOk()
            ->assertJson(fn (AssertableJson $json) => $json
                ->has('data.relationships.creator')
                ->has('data.relationships.people')
                ->etc()
            );
    });

    it('does not expose MCP-only task relationships through the public API', function (): void {
        Sanctum::actingAs($this->user);

        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

        $this->getJson("/api/v1/companies/{$company->id}?include=tasks")
            ->assertOk()
            ->assertJsonMissingPath('data.relationships.tasks')
            ->assertJsonMissingPath('included');
    });

    it('does not include relations when not requested', function (): void {
        Sanctum::actingAs($this->user);

        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

        $response = $this->getJson("/api/v1/companies/{$company->id}")
            ->assertOk();

        expect($response->json('data.relationships'))->toBeNull();
    });

    it('can include relationship counts', function (): void {
        Sanctum::actingAs($this->user);

        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
        People::factory(3)->recycle([$this->user, $this->workspace])->create(['company_id' => $company->id]);

        $response = $this->getJson('/api/v1/companies?include=peopleCount');

        $response->assertOk();

        $companyData = collect($response->json('data'))
            ->firstWhere('id', $company->id);
        expect($companyData['attributes']['people_count'])->toBe(3);
    });

    it('rejects disallowed includes on list endpoint', function (): void {
        Sanctum::actingAs($this->user);

        $this->getJson('/api/v1/companies?include=secret')
            ->assertStatus(400);
    });
});

describe('custom fields', function (): void {
    beforeEach(function (): void {
        $this->section = CustomFieldSection::factory()->create([
            'tenant_id' => $this->workspace->id,
            'entity_type' => 'company',
            'name' => 'General',
            'code' => 'general',
            'type' => 'section',
            'sort_order' => 1,
            'active' => true,
        ]);
    });

    it('can create a company with custom fields', function (): void {
        Sanctum::actingAs($this->user);

        CustomField::factory()->create([
            'tenant_id' => $this->workspace->id,
            'custom_field_section_id' => $this->section->id,
            'entity_type' => 'company',
            'code' => 'industry',
            'name' => 'Industry',
            'type' => 'text',
            'sort_order' => 1,
            'active' => true,
            'validation_rules' => [],
        ]);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_fields' => [
                'industry' => 'Technology',
            ],
        ])
            ->assertCreated()
            ->assertValid()
            ->assertJson(fn (AssertableJson $json) => $json
                ->has('data', fn (AssertableJson $json) => $json
                    ->has('attributes', fn (AssertableJson $json) => $json
                        ->where('name', 'Acme Corp')
                        ->where('custom_fields.industry', 'Technology')
                        ->etc()
                    )
                    ->etc()
                )
            );
    });

    it('can update a company with custom fields', function (): void {
        Sanctum::actingAs($this->user);

        CustomField::factory()->create([
            'tenant_id' => $this->workspace->id,
            'custom_field_section_id' => $this->section->id,
            'entity_type' => 'company',
            'code' => 'industry',
            'name' => 'Industry',
            'type' => 'text',
            'sort_order' => 1,
            'active' => true,
            'validation_rules' => [],
        ]);

        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

        $this->putJson("/api/v1/companies/{$company->id}", [
            'name' => 'Updated Name',
            'custom_fields' => [
                'industry' => 'Finance',
            ],
        ])
            ->assertOk()
            ->assertValid()
            ->assertJson(fn (AssertableJson $json) => $json
                ->has('data', fn (AssertableJson $json) => $json
                    ->has('attributes', fn (AssertableJson $json) => $json
                        ->where('name', 'Updated Name')
                        ->where('custom_fields.industry', 'Finance')
                        ->etc()
                    )
                    ->etc()
                )
            );
    });

    it('validates custom field values on create', function (): void {
        Sanctum::actingAs($this->user);

        CustomField::factory()->create([
            'tenant_id' => $this->workspace->id,
            'custom_field_section_id' => $this->section->id,
            'entity_type' => 'company',
            'code' => 'annual_revenue',
            'name' => 'Annual Revenue',
            'type' => 'number',
            'sort_order' => 1,
            'active' => true,
            'validation_rules' => [
                ['name' => 'numeric', 'parameters' => []],
            ],
        ]);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_fields' => [
                'annual_revenue' => 'not-a-number',
            ],
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_fields.annual_revenue']);
    });

    it('rejects unknown custom field codes', function (): void {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_fields' => [
                'nonexistent_field' => 'some value',
            ],
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_fields']);
    });

    it('does not leak available field names in validation errors', function (): void {
        Sanctum::actingAs($this->user);

        CustomField::factory()->create([
            'tenant_id' => $this->workspace->id,
            'custom_field_section_id' => $this->section->id,
            'entity_type' => 'company',
            'code' => 'secret_field',
            'name' => 'Secret Field',
            'type' => 'text',
            'sort_order' => 1,
            'active' => true,
            'validation_rules' => [],
        ]);

        $response = $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_fields' => [
                'unknown_key' => 'some value',
            ],
        ]);

        $response->assertUnprocessable()
            ->assertInvalid(['custom_fields']);

        $errorMessage = $response->json('errors.custom_fields.0');

        expect($errorMessage)
            ->toContain('unknown_key')
            ->not->toContain('Available fields')
            ->not->toContain('secret_field');
    });

    it('rejects invalid option ID for select custom field on create', function (): void {
        Sanctum::actingAs($this->user);

        $field = CustomField::factory()->create([
            'tenant_id' => $this->workspace->id,
            'custom_field_section_id' => $this->section->id,
            'entity_type' => 'company',
            'code' => 'stage',
            'name' => 'Stage',
            'type' => 'select',
            'sort_order' => 1,
            'active' => true,
            'validation_rules' => [],
        ]);

        $field->options()->createMany([
            ['name' => 'Lead', 'sort_order' => 1, 'tenant_id' => $this->workspace->id],
            ['name' => 'Customer', 'sort_order' => 2, 'tenant_id' => $this->workspace->id],
        ]);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_fields' => [
                'stage' => 'invalid-option-id-xyz',
            ],
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_fields.stage']);
    });

    it('accepts valid option ID for select custom field on create', function (): void {
        Sanctum::actingAs($this->user);

        $field = CustomField::factory()->create([
            'tenant_id' => $this->workspace->id,
            'custom_field_section_id' => $this->section->id,
            'entity_type' => 'company',
            'code' => 'stage',
            'name' => 'Stage',
            'type' => 'select',
            'sort_order' => 1,
            'active' => true,
            'validation_rules' => [],
        ]);

        $option = $field->options()->create([
            'name' => 'Lead',
            'sort_order' => 1,
            'tenant_id' => $this->workspace->id,
        ]);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_fields' => [
                'stage' => $option->id,
            ],
        ])
            ->assertCreated()
            ->assertValid();
    });

    it('rejects invalid option ID for select custom field on update', function (): void {
        Sanctum::actingAs($this->user);

        $field = CustomField::factory()->create([
            'tenant_id' => $this->workspace->id,
            'custom_field_section_id' => $this->section->id,
            'entity_type' => 'company',
            'code' => 'stage',
            'name' => 'Stage',
            'type' => 'select',
            'sort_order' => 1,
            'active' => true,
            'validation_rules' => [],
        ]);

        $field->options()->createMany([
            ['name' => 'Lead', 'sort_order' => 1, 'tenant_id' => $this->workspace->id],
            ['name' => 'Customer', 'sort_order' => 2, 'tenant_id' => $this->workspace->id],
        ]);

        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

        $this->putJson("/api/v1/companies/{$company->id}", [
            'name' => 'Updated Name',
            'custom_fields' => [
                'stage' => 999999,
            ],
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_fields.stage']);
    });

    it('rejects invalid option IDs for multi-select custom field', function (): void {
        Sanctum::actingAs($this->user);

        $field = CustomField::factory()->create([
            'tenant_id' => $this->workspace->id,
            'custom_field_section_id' => $this->section->id,
            'entity_type' => 'company',
            'code' => 'categories',
            'name' => 'Categories',
            'type' => 'multi-select',
            'sort_order' => 1,
            'active' => true,
            'validation_rules' => [],
        ]);

        $validOption = $field->options()->create([
            'name' => 'Option A',
            'sort_order' => 1,
            'tenant_id' => $this->workspace->id,
        ]);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_fields' => [
                'categories' => [$validOption->id, 'invalid-id'],
            ],
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_fields.categories' => 'invalid-id']);
    });

    it('accepts valid option IDs for multi-select custom field', function (): void {
        Sanctum::actingAs($this->user);

        $field = CustomField::factory()->create([
            'tenant_id' => $this->workspace->id,
            'custom_field_section_id' => $this->section->id,
            'entity_type' => 'company',
            'code' => 'categories',
            'name' => 'Categories',
            'type' => 'multi-select',
            'sort_order' => 1,
            'active' => true,
            'validation_rules' => [],
        ]);

        $options = $field->options()->createMany([
            ['name' => 'Option A', 'sort_order' => 1, 'tenant_id' => $this->workspace->id],
            ['name' => 'Option B', 'sort_order' => 2, 'tenant_id' => $this->workspace->id],
        ]);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_fields' => [
                'categories' => $options->pluck('id')->all(),
            ],
        ])
            ->assertCreated()
            ->assertValid();
    });

    it('handles orphaned custom field values gracefully', function (): void {
        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

        $customField = CustomField::factory()->create([
            'tenant_id' => $this->workspace->getKey(),
            'custom_field_section_id' => $this->section->id,
            'entity_type' => 'company',
            'code' => 'orphan_field',
            'name' => 'Orphan Field',
            'type' => 'text',
            'sort_order' => 1,
            'active' => true,
            'validation_rules' => [],
        ]);

        TenantContextService::withTenant(
            $this->workspace->getKey(),
            fn () => $company->saveCustomFields(['orphan_field' => 'test value']),
        );

        // Simulate an orphaned value by injecting a CustomFieldValue with a null customField relation
        $company->load('customFieldValues.customField');
        $orphanedValue = new CustomFieldValue;
        $orphanedValue->setRelation('customField', null);
        $company->setRelation(
            'customFieldValues',
            $company->customFieldValues->push($orphanedValue),
        );

        $resource = new CompanyResource($company);
        $attributes = $resource->toAttributes(request());

        expect($attributes['custom_fields'])
            ->toBeInstanceOf(stdClass::class)
            ->and($attributes['custom_fields']->orphan_field)->toBe('test value');
    });

    it('rejects custom_fields sent as a string', function (): void {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_fields' => 'not-an-array',
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_fields']);
    });

    it('rejects custom_fields sent as an integer', function (): void {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_fields' => 123,
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_fields']);
    });

    it('accepts request without custom_fields key', function (): void {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
        ])
            ->assertCreated();
    });

    it('rejects invalid domain format in link custom field', function (): void {
        Sanctum::actingAs($this->user);

        $domainsField = CustomField::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $this->workspace->id)
            ->where('entity_type', 'company')
            ->where('code', 'domains')
            ->first();

        expect($domainsField)->not->toBeNull('domains custom field should be auto-created by workspace listener');

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_fields' => [
                'domains' => ['not a valid domain'],
            ],
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_fields.domains.0']);
    });

    it('accepts valid items in link custom field', function (): void {
        Sanctum::actingAs($this->user);

        $domainsField = CustomField::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $this->workspace->id)
            ->where('entity_type', 'company')
            ->where('code', 'domains')
            ->first();

        expect($domainsField)->not->toBeNull('domains custom field should be auto-created by workspace listener');

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_fields' => [
                'domains' => ['acme.com', 'example.org'],
            ],
        ])
            ->assertCreated();
    });

    it('stores company domains as bare hosts', function (): void {
        Sanctum::actingAs($this->user);

        $id = $this->postJson('/api/v1/companies', [
            'name' => 'Acme',
            'custom_fields' => ['domains' => ['https://www.Acme.com/pricing']],
        ])->assertCreated()->json('data.id');

        $domains = WorkspaceCustomField::byCode($this->workspace->id, 'company', 'domains');

        expect(collect(Company::query()->withoutGlobalScope(WorkspaceScope::class)->with('customFieldValues.customField')->findOrFail($id)->getCustomFieldValue($domains))->all())->toBe(['acme.com']);
    });

    it('creates the domains field as a domain type with no variant setting', function (): void {
        $domains = WorkspaceCustomField::byCode($this->workspace->id, 'company', 'domains');

        expect($domains->type)->toBe('domain')
            ->and($domains->settings->additional)->toBe([]);
    });

    it('rejects a domain another company already uses in another format', function (): void {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/companies', ['name' => 'Acme', 'custom_fields' => ['domains' => ['acme.com']]])->assertCreated();

        $this->postJson('/api/v1/companies', ['name' => 'Acme 2', 'custom_fields' => ['domains' => ['https://www.acme.com/']]])
            ->assertUnprocessable()
            ->assertInvalid(['custom_fields.domains']);
    });

    it('accepts a company resubmitting its own legacy domain while another company holds the canonical form', function (): void {
        Sanctum::actingAs($this->user);

        ['own' => $own] = LegacyCompanyDomains::seed($this->workspace);

        $this->putJson("/api/v1/companies/{$own->id}", ['custom_fields' => ['domains' => ['https://acme.com']]])
            ->assertOk();

        $domains = WorkspaceCustomField::byCode($this->workspace->id, 'company', 'domains');

        expect(collect(Company::query()->withoutGlobalScope(WorkspaceScope::class)->with('customFieldValues.customField')->findOrFail($own->id)->getCustomFieldValue($domains))->all())->toBe(['acme.com']);
    });

    it('rejects a domain another company holds in a different spelling', function (): void {
        Sanctum::actingAs($this->user);

        ['own' => $own] = LegacyCompanyDomains::seed($this->workspace);

        $this->putJson("/api/v1/companies/{$own->id}", ['custom_fields' => ['domains' => ['https://acme.com', 'www.other.com']]])
            ->assertUnprocessable()
            ->assertInvalid(['custom_fields.domains']);
    });

    it('rejects invalid email in email custom field', function (): void {
        Sanctum::actingAs($this->user);

        CustomField::factory()->create([
            'tenant_id' => $this->workspace->id,
            'custom_field_section_id' => $this->section->id,
            'entity_type' => 'company',
            'code' => 'emails',
            'name' => 'Emails',
            'type' => 'email',
            'sort_order' => 1,
            'active' => true,
            'validation_rules' => [],
        ]);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_fields' => [
                'emails' => ['not-an-email'],
            ],
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_fields.emails.0']);
    });

    it('accepts valid items in email custom field', function (): void {
        Sanctum::actingAs($this->user);

        CustomField::factory()->create([
            'tenant_id' => $this->workspace->id,
            'custom_field_section_id' => $this->section->id,
            'entity_type' => 'company',
            'code' => 'emails',
            'name' => 'Emails',
            'type' => 'email',
            'sort_order' => 1,
            'active' => true,
            'validation_rules' => [],
            'settings' => new CustomFieldSettingsData(allow_multiple: true, max_values: 5),
        ]);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_fields' => [
                'emails' => ['info@acme.com', 'sales@acme.com'],
            ],
        ])
            ->assertCreated();
    });

    it('rejects invalid phone number in phone custom field', function (): void {
        Sanctum::actingAs($this->user);

        CustomField::factory()->create([
            'tenant_id' => $this->workspace->id,
            'custom_field_section_id' => $this->section->id,
            'entity_type' => 'company',
            'code' => 'phones',
            'name' => 'Phones',
            'type' => 'phone',
            'sort_order' => 1,
            'active' => true,
            'validation_rules' => [],
        ]);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_fields' => [
                'phones' => ['not-a-phone'],
            ],
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_fields.phones.0']);
    });

    it('accepts valid items in phone custom field', function (): void {
        Sanctum::actingAs($this->user);

        CustomField::factory()->create([
            'tenant_id' => $this->workspace->id,
            'custom_field_section_id' => $this->section->id,
            'entity_type' => 'company',
            'code' => 'phones',
            'name' => 'Phones',
            'type' => 'phone',
            'sort_order' => 1,
            'active' => true,
            'validation_rules' => [],
        ]);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_fields' => [
                'phones' => ['+14155552671'],
            ],
        ])
            ->assertCreated();
    });
});

describe('filtering and sorting', function (): void {
    it('can filter companies by name', function (): void {
        Sanctum::actingAs($this->user);

        Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']);
        Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Beta Inc']);

        $response = $this->getJson('/api/v1/companies?filter[name][$contains]=Acme');

        $response->assertOk();

        $names = collect($response->json('data'))->pluck('attributes.name');
        expect($names)->toContain('Acme Corp');
        expect($names)->not->toContain('Beta Inc');
    });

    it('can filter companies by creation source', function (): void {
        Sanctum::actingAs($this->user);

        Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Sample Corp', 'creation_source' => CreationSource::SAMPLE]);
        Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Real Corp', 'creation_source' => CreationSource::WEB]);

        $names = collect($this->getJson('/api/v1/companies?filter[creation_source][$eq]=sample')->assertOk()->json('data'))->pluck('attributes.name');

        expect($names->all())->toBe(['Sample Corp']);
    });

    it('can sort companies by name ascending', function (): void {
        Sanctum::actingAs($this->user);

        Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Zulu Corp']);
        Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Alpha Inc']);

        $response = $this->getJson('/api/v1/companies?sort=name');

        $response->assertOk();

        $names = collect($response->json('data'))->pluck('attributes.name')->values();
        $alphaIndex = $names->search('Alpha Inc');
        $zuluIndex = $names->search('Zulu Corp');
        expect($alphaIndex)->toBeLessThan($zuluIndex);
    });

    it('can sort companies by name descending', function (): void {
        Sanctum::actingAs($this->user);

        Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Alpha Inc']);
        Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Zulu Corp']);

        $response = $this->getJson('/api/v1/companies?sort=-name');

        $response->assertOk();

        $names = collect($response->json('data'))->pluck('attributes.name')->values();
        $zuluIndex = $names->search('Zulu Corp');
        $alphaIndex = $names->search('Alpha Inc');
        expect($zuluIndex)->toBeLessThan($alphaIndex);
    });

    it('rejects disallowed filter fields', function (): void {
        Sanctum::actingAs($this->user);

        $this->getJson('/api/v1/companies?filter[workspace_id]=fake')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['filter.workspace_id']);
    });

    it('rejects disallowed sort fields', function (): void {
        Sanctum::actingAs($this->user);

        $this->getJson('/api/v1/companies?sort=workspace_id')
            ->assertStatus(400);
    });
});

describe('soft deletes', function (): void {
    it('excludes soft-deleted companies from list', function (): void {
        Sanctum::actingAs($this->user);

        $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Deleted Corp']);
        $company->delete();

        $active = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Active Corp']);

        $response = $this->getJson('/api/v1/companies');

        $ids = collect($response->json('data'))->pluck('id');
        expect($ids)->toContain($active->id);
        expect($ids)->not->toContain($company->id);
    });

    it('cannot show a soft-deleted company', function (): void {
        Sanctum::actingAs($this->user);

        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
        $company->delete();

        $this->getJson("/api/v1/companies/{$company->id}")
            ->assertNotFound();
    });

    it('cannot update a soft-deleted company', function (): void {
        Sanctum::actingAs($this->user);

        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
        $company->delete();

        $this->putJson("/api/v1/companies/{$company->id}", ['name' => 'Revived'])
            ->assertNotFound();
    });
});

describe('pagination', function (): void {
    it('paginates with per_page parameter', function (): void {
        Sanctum::actingAs($this->user);

        Company::factory(5)->recycle([$this->user, $this->workspace])->create();

        $this->getJson('/api/v1/companies?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    });

    it('returns second page of results', function (): void {
        Sanctum::actingAs($this->user);

        Company::factory(5)->recycle([$this->user, $this->workspace])->create();

        $page1 = $this->getJson('/api/v1/companies?per_page=3&page=1');
        $page2 = $this->getJson('/api/v1/companies?per_page=3&page=2');

        $page1->assertOk()->assertJsonCount(3, 'data');
        $page2->assertOk();

        $page1Ids = collect($page1->json('data'))->pluck('id');
        $page2Ids = collect($page2->json('data'))->pluck('id');
        expect($page1Ids->intersect($page2Ids))->toBeEmpty();
    });

    it('caps per_page at maximum allowed value', function (): void {
        Sanctum::actingAs($this->user);

        $this->getJson('/api/v1/companies?per_page=500')
            ->assertUnprocessable()
            ->assertInvalid(['per_page']);
    });

    it('returns empty data array for page beyond results', function (): void {
        Sanctum::actingAs($this->user);

        Company::factory(2)->recycle([$this->user, $this->workspace])->create();

        $this->getJson('/api/v1/companies?page=999')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    });
});

describe('mass assignment protection', function (): void {
    it('ignores workspace_id in create request', function (): void {
        Sanctum::actingAs($this->user);

        $otherWorkspace = Workspace::factory()->create();

        $this->postJson('/api/v1/companies', [
            'name' => 'Test Corp',
            'workspace_id' => $otherWorkspace->id,
        ])
            ->assertCreated();

        $company = Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('name', 'Test Corp')->first();
        expect($company->workspace_id)->toBe($this->workspace->id);
    });

    it('ignores creator_id in create request', function (): void {
        Sanctum::actingAs($this->user);

        $otherUser = User::factory()->create();

        $this->postJson('/api/v1/companies', [
            'name' => 'Test Corp',
            'creator_id' => $otherUser->id,
        ])
            ->assertCreated();

        $company = Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('name', 'Test Corp')->first();
        expect($company->creator_id)->toBe($this->user->id);
    });

    it('ignores workspace_id in update request', function (): void {
        Sanctum::actingAs($this->user);

        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
        $otherWorkspace = Workspace::factory()->create();

        $this->putJson("/api/v1/companies/{$company->id}", [
            'name' => 'Updated',
            'workspace_id' => $otherWorkspace->id,
        ])
            ->assertOk();

        expect($company->refresh()->workspace_id)->toBe($this->workspace->id);
    });
});

describe('input validation', function (): void {
    it('rejects name exceeding 255 characters', function (): void {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/companies', ['name' => str_repeat('a', 256)])
            ->assertUnprocessable()
            ->assertInvalid(['name']);
    });

    it('rejects non-string name', function (): void {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/companies', ['name' => 12345])
            ->assertUnprocessable()
            ->assertInvalid(['name']);
    });

    it('rejects array as name', function (): void {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/companies', ['name' => ['nested' => 'value']])
            ->assertUnprocessable()
            ->assertInvalid(['name']);
    });

    it('accepts name at exactly 255 characters', function (): void {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/companies', ['name' => str_repeat('a', 255)])
            ->assertCreated();
    });
});

describe('non-existent record', function (): void {
    it('returns 404 for non-existent company', function (): void {
        Sanctum::actingAs($this->user);

        $this->getJson('/api/v1/companies/'.Str::ulid())
            ->assertNotFound();
    });
});

it('can update a company via PATCH', function (): void {
    Sanctum::actingAs($this->user);

    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    $response = $this->patchJson("/api/v1/companies/{$company->id}", [
        'name' => 'Patched Name',
    ]);

    $response->assertOk();
    expect($company->refresh()->name)->toBe('Patched Name');
});

it('requires authentication for write operations', function (string $method, string $url): void {
    $response = $this->json($method, $url, ['name' => 'Test']);
    $response->assertUnauthorized();
})->with([
    'POST' => ['POST', '/api/v1/companies'],
    'PUT' => ['PUT', '/api/v1/companies/fake-id'],
    'DELETE' => ['DELETE', '/api/v1/companies/fake-id'],
]);

describe('cursor pagination', function (): void {
    it('returns cursor-paginated results', function (): void {
        Sanctum::actingAs($this->user);

        Company::factory()->count(5)->recycle([$this->user, $this->workspace])->create();

        $response = $this->getJson('/api/v1/companies?cursor=true&per_page=2');

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure([
                'data',
                'meta' => ['path', 'per_page'],
                'links' => ['next', 'prev'],
            ]);

        expect($response->json('meta.per_page'))->toBe(2);
        expect($response->json('links.next'))->not->toBeNull();
        expect($response->json('links.prev'))->toBeNull();

        $firstIds = collect($response->json('data'))->pluck('id');
        expect($firstIds)->toHaveCount(2);
    });
});

it('sets the account owner on create', function (): void {
    Sanctum::actingAs($this->user);
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => 'admin']);

    $this->postJson('/api/v1/companies', ['name' => 'Acme Corp', 'account_owner_id' => $member->getKey()])
        ->assertCreated()
        ->assertValid()
        ->assertJsonPath('data.attributes.account_owner_id', $member->getKey());
});

it('changes the account owner on update', function (): void {
    Sanctum::actingAs($this->user);
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => 'admin']);
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    $this->patchJson("/api/v1/companies/{$company->getKey()}", ['account_owner_id' => $member->getKey()])
        ->assertOk()
        ->assertJsonPath('data.attributes.account_owner_id', $member->getKey());

    expect($company->refresh()->account_owner_id)->toBe($member->getKey());
});

it('rejects an account owner outside the workspace', function (): void {
    Sanctum::actingAs($this->user);
    $outsider = User::factory()->create();

    $this->postJson('/api/v1/companies', ['name' => 'Acme Corp', 'account_owner_id' => $outsider->getKey()])
        ->assertUnprocessable()
        ->assertInvalid('account_owner_id');
});
