<?php

declare(strict_types=1);

use App\Actions\Company\CreateCompany;
use App\Actions\Company\DeleteCompany;
use App\Actions\Company\UpdateCompany;
use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Data\ListQuery;
use App\Enums\CreationSource;
use App\Http\Controllers\Api\V1\CompaniesController;
use App\Http\Resources\V1\CompanyResource;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Companies\CompaniesQuery;
use App\Queries\Concerns\ListsEntity;
use App\Queries\Sorts\VisibleLastEmailSort;
use App\Support\CurrentWorkspace;
use App\Support\CustomAttributes\IncludedCustomAttributes;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Models\CustomAttributeValue;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailShare;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;
use Tests\Helpers\LegacyCompanyDomains;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(
    CompaniesController::class,
    CreateCompany::class,
    UpdateCompany::class,
    DeleteCompany::class,
    CompaniesQuery::class,
    ListsEntity::class,
    VisibleLastEmailSort::class,
    ListQuery::class,
    CompanyResource::class,
    IncludedCustomAttributes::class,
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
                    ->whereType('custom_attributes', 'array')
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
                    ->whereType('custom_attributes', 'array')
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

    it('returns the custom attributes of people included on show endpoint', function (): void {
        Sanctum::actingAs($this->user);

        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
        $person = People::factory()->recycle([$this->user, $this->workspace])->create(['company_id' => $company->id]);
        $this->putJson("/api/v1/people/{$person->id}", ['custom_attributes' => ['job_title' => 'VP Sales']])->assertOk();

        $this->getJson("/api/v1/companies/{$company->id}?include=people")
            ->assertOk()
            ->assertJsonPath('included.0.attributes.custom_attributes.job_title', 'VP Sales');
    });

    it('loads the custom attributes of nested includes once for every included record', function (): void {
        Sanctum::actingAs($this->user);

        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
        People::factory(3)->recycle([$this->user, $this->workspace])->create(['company_id' => $company->id])
            ->each(fn (People $person) => Opportunity::factory()->recycle([$this->user, $this->workspace])->create([
                'company_id' => $company->id,
                'contact_id' => $person->id,
            ]));

        $valueQueries = 0;
        DB::listen(function (QueryExecuted $query) use (&$valueQueries): void {
            $valueQueries += (int) str_contains($query->sql, 'from "custom_attribute_values"');
        });

        $this->getJson("/api/v1/companies/{$company->id}?include=opportunities.contact")
            ->assertOk()
            ->assertJsonCount(6, 'included');

        expect($valueQueries)->toBe(3);
    });

    it('resolves the record links of included people in one lookup', function (): void {
        Sanctum::actingAs($this->user);

        $field = resolve(CreateCustomAttribute::class)->execute($this->user, ['entity_type' => 'people', 'name' => 'Partner', 'code' => 'partner', 'type' => 'record', 'lookup_type' => 'company']);
        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
        resolve(CurrentWorkspace::class)->within($this->workspace, fn (): Collection => People::factory(3)->recycle([$this->user, $this->workspace])->create(['company_id' => $company->id])
            ->each(fn (People $person) => $person->saveCustomAttributeValue($field, [Company::factory()->recycle([$this->user, $this->workspace])->create()->id])));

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

describe('custom attributes', function (): void {
    it('can create a company with custom attributes', function (): void {
        Sanctum::actingAs($this->user);

        CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->id,
            'entity_type' => 'company',
            'code' => 'industry',
            'name' => 'Industry',
            'type' => 'text',
            'sort_order' => 1,
            'active' => true,
        ]);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_attributes' => [
                'industry' => 'Technology',
            ],
        ])
            ->assertCreated()
            ->assertValid()
            ->assertJson(fn (AssertableJson $json) => $json
                ->has('data', fn (AssertableJson $json) => $json
                    ->has('attributes', fn (AssertableJson $json) => $json
                        ->where('name', 'Acme Corp')
                        ->where('custom_attributes.industry', 'Technology')
                        ->etc()
                    )
                    ->etc()
                )
            );
    });

    it('can update a company with custom attributes', function (): void {
        Sanctum::actingAs($this->user);

        CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->id,
            'entity_type' => 'company',
            'code' => 'industry',
            'name' => 'Industry',
            'type' => 'text',
            'sort_order' => 1,
            'active' => true,
        ]);

        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

        $this->putJson("/api/v1/companies/{$company->id}", [
            'name' => 'Updated Name',
            'custom_attributes' => [
                'industry' => 'Finance',
            ],
        ])
            ->assertOk()
            ->assertValid()
            ->assertJson(fn (AssertableJson $json) => $json
                ->has('data', fn (AssertableJson $json) => $json
                    ->has('attributes', fn (AssertableJson $json) => $json
                        ->where('name', 'Updated Name')
                        ->where('custom_attributes.industry', 'Finance')
                        ->etc()
                    )
                    ->etc()
                )
            );
    });

    it('validates custom attribute values on create', function (): void {
        Sanctum::actingAs($this->user);

        CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->id,
            'entity_type' => 'company',
            'code' => 'annual_revenue',
            'name' => 'Annual Revenue',
            'type' => 'number',
            'sort_order' => 1,
            'active' => true,
        ]);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_attributes' => [
                'annual_revenue' => 'not-a-number',
            ],
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_attributes.annual_revenue']);
    });

    it('rejects unknown custom attribute codes', function (): void {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_attributes' => [
                'nonexistent_field' => 'some value',
            ],
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_attributes']);
    });

    it('does not leak available field names in validation errors', function (): void {
        Sanctum::actingAs($this->user);

        CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->id,
            'entity_type' => 'company',
            'code' => 'secret_field',
            'name' => 'Secret Field',
            'type' => 'text',
            'sort_order' => 1,
            'active' => true,
        ]);

        $response = $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_attributes' => [
                'unknown_key' => 'some value',
            ],
        ]);

        $response->assertUnprocessable()
            ->assertInvalid(['custom_attributes']);

        $errorMessage = $response->json('errors.custom_attributes.0');

        expect($errorMessage)
            ->toContain('unknown_key')
            ->not->toContain('Available fields')
            ->not->toContain('secret_field');
    });

    it('rejects invalid option ID for select custom attribute on create', function (): void {
        Sanctum::actingAs($this->user);

        $field = CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->id,
            'entity_type' => 'company',
            'code' => 'stage',
            'name' => 'Stage',
            'type' => 'select',
            'sort_order' => 1,
            'active' => true,
        ]);

        $field->options()->createMany([
            ['name' => 'Lead', 'sort_order' => 1, 'tenant_id' => $this->workspace->id],
            ['name' => 'Customer', 'sort_order' => 2, 'tenant_id' => $this->workspace->id],
        ]);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_attributes' => [
                'stage' => 'invalid-option-id-xyz',
            ],
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_attributes.stage']);
    });

    it('accepts valid option ID for select custom attribute on create', function (): void {
        Sanctum::actingAs($this->user);

        $field = CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->id,
            'entity_type' => 'company',
            'code' => 'stage',
            'name' => 'Stage',
            'type' => 'select',
            'sort_order' => 1,
            'active' => true,
        ]);

        $option = $field->options()->create([
            'name' => 'Lead',
            'sort_order' => 1,
            'tenant_id' => $this->workspace->id,
        ]);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_attributes' => [
                'stage' => $option->id,
            ],
        ])
            ->assertCreated()
            ->assertValid();
    });

    it('rejects invalid option ID for select custom attribute on update', function (): void {
        Sanctum::actingAs($this->user);

        $field = CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->id,
            'entity_type' => 'company',
            'code' => 'stage',
            'name' => 'Stage',
            'type' => 'select',
            'sort_order' => 1,
            'active' => true,
        ]);

        $field->options()->createMany([
            ['name' => 'Lead', 'sort_order' => 1, 'tenant_id' => $this->workspace->id],
            ['name' => 'Customer', 'sort_order' => 2, 'tenant_id' => $this->workspace->id],
        ]);

        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

        $this->putJson("/api/v1/companies/{$company->id}", [
            'name' => 'Updated Name',
            'custom_attributes' => [
                'stage' => 999999,
            ],
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_attributes.stage']);
    });

    it('rejects invalid option IDs for multi-select custom attribute', function (): void {
        Sanctum::actingAs($this->user);

        $field = CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->id,
            'entity_type' => 'company',
            'code' => 'categories',
            'name' => 'Categories',
            'type' => 'multi-select',
            'sort_order' => 1,
            'active' => true,
        ]);

        $validOption = $field->options()->create([
            'name' => 'Option A',
            'sort_order' => 1,
            'tenant_id' => $this->workspace->id,
        ]);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_attributes' => [
                'categories' => [$validOption->id, 'invalid-id'],
            ],
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_attributes.categories' => 'invalid-id']);
    });

    it('accepts valid option IDs for multi-select custom attribute', function (): void {
        Sanctum::actingAs($this->user);

        $field = CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->id,
            'entity_type' => 'company',
            'code' => 'categories',
            'name' => 'Categories',
            'type' => 'multi-select',
            'sort_order' => 1,
            'active' => true,
        ]);

        $options = $field->options()->createMany([
            ['name' => 'Option A', 'sort_order' => 1, 'tenant_id' => $this->workspace->id],
            ['name' => 'Option B', 'sort_order' => 2, 'tenant_id' => $this->workspace->id],
        ]);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_attributes' => [
                'categories' => $options->pluck('id')->all(),
            ],
        ])
            ->assertCreated()
            ->assertValid();
    });

    it('handles orphaned custom attribute values gracefully', function (): void {
        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

        $customAttribute = CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->getKey(),
            'entity_type' => 'company',
            'code' => 'orphan_field',
            'name' => 'Orphan Field',
            'type' => 'text',
            'sort_order' => 1,
            'active' => true,
        ]);

        TenantContextService::withTenant(
            $this->workspace->getKey(),
            fn () => $company->saveCustomAttributes(['orphan_field' => 'test value']),
        );

        // Simulate an orphaned value by injecting a CustomAttributeValue with a null customAttribute relation
        $company->load('customAttributeValues.customAttribute');
        $orphanedValue = new CustomAttributeValue;
        $orphanedValue->setRelation('customAttribute', null);
        $company->setRelation(
            'customAttributeValues',
            $company->customAttributeValues->push($orphanedValue),
        );

        $resource = new CompanyResource($company);
        $attributes = $resource->toAttributes(request());

        expect($attributes['custom_attributes'])
            ->toBeInstanceOf(stdClass::class)
            ->and($attributes['custom_attributes']->orphan_field)->toBe('test value');
    });

    it('rejects custom_attributes sent as a string', function (): void {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_attributes' => 'not-an-array',
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_attributes']);
    });

    it('rejects custom_attributes sent as an integer', function (): void {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_attributes' => 123,
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_attributes']);
    });

    it('accepts request without custom_attributes key', function (): void {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
        ])
            ->assertCreated();
    });

    it('rejects invalid domain format in link custom attribute', function (): void {
        Sanctum::actingAs($this->user);

        $domainsField = CustomAttribute::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $this->workspace->id)
            ->where('entity_type', 'company')
            ->where('code', 'domains')
            ->first();

        expect($domainsField)->not->toBeNull('domains custom attribute should be auto-created by workspace listener');

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_attributes' => [
                'domains' => ['not a valid domain'],
            ],
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_attributes.domains.0']);
    });

    it('accepts valid items in link custom attribute', function (): void {
        Sanctum::actingAs($this->user);

        $domainsField = CustomAttribute::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $this->workspace->id)
            ->where('entity_type', 'company')
            ->where('code', 'domains')
            ->first();

        expect($domainsField)->not->toBeNull('domains custom attribute should be auto-created by workspace listener');

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_attributes' => [
                'domains' => ['acme.com', 'example.org'],
            ],
        ])
            ->assertCreated();
    });

    it('stores company domains as bare hosts', function (): void {
        Sanctum::actingAs($this->user);

        $id = $this->postJson('/api/v1/companies', [
            'name' => 'Acme',
            'custom_attributes' => ['domains' => ['https://www.Acme.com/pricing']],
        ])->assertCreated()->json('data.id');

        $domains = WorkspaceCustomAttribute::byCode($this->workspace->id, 'company', 'domains');

        expect(collect(Company::query()->withoutGlobalScope(WorkspaceScope::class)->with('customAttributeValues.customAttribute')->findOrFail($id)->getCustomAttributeValue($domains))->all())->toBe(['acme.com']);
    });

    it('rejects a company whose domain another company in the workspace already holds', function (): void {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme',
            'custom_attributes' => ['domains' => ['acme.com']],
        ])->assertCreated();

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Again',
            'custom_attributes' => ['domains' => ['https://www.Acme.com/pricing']],
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_attributes.domains']);

        expect(Company::query()->where('name', 'Acme Again')->exists())->toBeFalse();
    });

    it('lets another workspace use a domain, and a trashed company gives its domain up', function (): void {
        Sanctum::actingAs($this->user);

        $id = $this->postJson('/api/v1/companies', [
            'name' => 'Acme',
            'custom_attributes' => ['domains' => ['acme.com']],
        ])->assertCreated()->json('data.id');

        $otherUser = User::factory()->withPersonalWorkspace()->create();
        Sanctum::actingAs($otherUser);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Elsewhere',
            'custom_attributes' => ['domains' => ['acme.com']],
        ])->assertCreated();

        Sanctum::actingAs($this->user);
        $this->deleteJson("/api/v1/companies/{$id}")->assertNoContent();

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Reborn',
            'custom_attributes' => ['domains' => ['acme.com']],
        ])->assertCreated();
    });

    it('refuses a duplicate domain in the action when transport validation was skipped', function (): void {
        $this->actingAs($this->user);

        resolve(CreateCompany::class)->execute($this->user, ['name' => 'Acme', 'custom_attributes' => ['domains' => ['acme.com']]]);

        expect(fn () => resolve(CreateCompany::class)->execute($this->user, ['name' => 'Acme Again', 'custom_attributes' => ['domains' => ['www.acme.com']]]))
            ->toThrow(ValidationException::class);

        expect(Company::query()->where('name', 'Acme Again')->exists())->toBeFalse();
    });

    it('leaves a workspace that turned the unique setting off unguarded', function (): void {
        $this->actingAs($this->user);

        $domains = WorkspaceCustomAttribute::byCode($this->workspace->id, 'company', 'domains');
        $domains->update(['settings' => new CustomAttributeSettingsData(unique_per_entity_type: false)]);

        resolve(CreateCompany::class)->execute($this->user, ['name' => 'Acme', 'custom_attributes' => ['domains' => ['acme.com']]]);
        $second = resolve(CreateCompany::class)->execute($this->user, ['name' => 'Acme Again', 'custom_attributes' => ['domains' => ['acme.com']]]);

        expect($second->exists)->toBeTrue();
    });

    it('creates the domains field as a domain type with no variant setting', function (): void {
        $domains = WorkspaceCustomAttribute::byCode($this->workspace->id, 'company', 'domains');

        expect($domains->type)->toBe('domain')
            ->and($domains->settings->additional)->toBe([]);
    });

    it('rejects a domain another company already uses in another format', function (): void {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/v1/companies', ['name' => 'Acme', 'custom_attributes' => ['domains' => ['acme.com']]])->assertCreated();

        $this->postJson('/api/v1/companies', ['name' => 'Acme 2', 'custom_attributes' => ['domains' => ['https://www.acme.com/']]])
            ->assertUnprocessable()
            ->assertInvalid(['custom_attributes.domains']);
    });

    it('accepts a company resubmitting its own legacy domain while another company holds the canonical form', function (): void {
        Sanctum::actingAs($this->user);

        ['own' => $own] = LegacyCompanyDomains::seed($this->workspace);

        $this->putJson("/api/v1/companies/{$own->id}", ['custom_attributes' => ['domains' => ['https://acme.com']]])
            ->assertOk();

        $domains = WorkspaceCustomAttribute::byCode($this->workspace->id, 'company', 'domains');

        expect(collect(Company::query()->withoutGlobalScope(WorkspaceScope::class)->with('customAttributeValues.customAttribute')->findOrFail($own->id)->getCustomAttributeValue($domains))->all())->toBe(['acme.com']);
    });

    it('rejects a domain another company holds in a different spelling', function (): void {
        Sanctum::actingAs($this->user);

        ['own' => $own] = LegacyCompanyDomains::seed($this->workspace);

        $this->putJson("/api/v1/companies/{$own->id}", ['custom_attributes' => ['domains' => ['https://acme.com', 'www.other.com']]])
            ->assertUnprocessable()
            ->assertInvalid(['custom_attributes.domains']);
    });

    it('rejects invalid email in email custom attribute', function (): void {
        Sanctum::actingAs($this->user);

        CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->id,
            'entity_type' => 'company',
            'code' => 'emails',
            'name' => 'Emails',
            'type' => 'email',
            'sort_order' => 1,
            'active' => true,
        ]);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_attributes' => [
                'emails' => ['not-an-email'],
            ],
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_attributes.emails.0']);
    });

    it('accepts valid items in email custom attribute', function (): void {
        Sanctum::actingAs($this->user);

        CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->id,
            'entity_type' => 'company',
            'code' => 'emails',
            'name' => 'Emails',
            'type' => 'email',
            'sort_order' => 1,
            'active' => true,
            'settings' => new CustomAttributeSettingsData(allow_multiple: true, max_values: 5),
        ]);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_attributes' => [
                'emails' => ['info@acme.com', 'sales@acme.com'],
            ],
        ])
            ->assertCreated();
    });

    it('rejects invalid phone number in phone custom attribute', function (): void {
        Sanctum::actingAs($this->user);

        CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->id,
            'entity_type' => 'company',
            'code' => 'phones',
            'name' => 'Phones',
            'type' => 'phone',
            'sort_order' => 1,
            'active' => true,
        ]);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_attributes' => [
                'phones' => ['not-a-phone'],
            ],
        ])
            ->assertUnprocessable()
            ->assertInvalid(['custom_attributes.phones.0']);
    });

    it('accepts valid items in phone custom attribute', function (): void {
        Sanctum::actingAs($this->user);

        CustomAttribute::factory()->create([
            'tenant_id' => $this->workspace->id,
            'entity_type' => 'company',
            'code' => 'phones',
            'name' => 'Phones',
            'type' => 'phone',
            'sort_order' => 1,
            'active' => true,
        ]);

        $this->postJson('/api/v1/companies', [
            'name' => 'Acme Corp',
            'custom_attributes' => [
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

    it('sorts companies by their latest visible email with never-emailed companies last', function (): void {
        Sanctum::actingAs($this->user);

        $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->getKey(),
            'user_id' => $this->user->getKey(),
        ]));

        foreach (['Older Email' => '2026-11-01 10:00:00', 'Newer Email' => '2026-12-01 10:00:00', 'Never Emailed' => null] as $name => $sentAt) {
            $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => $name]);

            if ($sentAt !== null) {
                $email = Email::factory()->create([
                    'workspace_id' => $this->workspace->getKey(),
                    'user_id' => $this->user->getKey(),
                    'connected_account_id' => $account->getKey(),
                    'sent_at' => $sentAt,
                    'is_internal' => false,
                ]);
                $company->emails()->attach($email->getKey(), ['link_source' => 'auto']);
            }
        }

        $descending = collect($this->getJson('/api/v1/companies?sort=-last_email_at')->assertOk()->json('data'))
            ->pluck('attributes.name')
            ->intersect(['Older Email', 'Newer Email', 'Never Emailed'])
            ->values();

        $ascending = collect($this->getJson('/api/v1/companies?sort=last_email_at')->assertOk()->json('data'))
            ->pluck('attributes.name')
            ->intersect(['Older Email', 'Newer Email', 'Never Emailed'])
            ->values();

        expect($descending->all())->toBe(['Newer Email', 'Older Email', 'Never Emailed'])
            ->and($ascending->all())->toBe(['Older Email', 'Newer Email', 'Never Emailed']);

        resolve(CurrentWorkspace::class)->forget();

        $unbound = collect(resolve(CompaniesQuery::class)->paginate($this->user, new ListQuery(sort: '-last_email_at'))->items())
            ->pluck('name')
            ->intersect(['Older Email', 'Newer Email', 'Never Emailed'])
            ->values();

        expect($unbound->all())->toBe(['Newer Email', 'Older Email', 'Never Emailed']);
    });

    it('does not leak private teammate email activity when sorting by last_email_at', function (): void {
        $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
        $this->workspace->users()->attach($teammate, ['role' => 'member']);

        $viewerAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->getKey(),
            'user_id' => $this->user->getKey(),
        ]));
        $teammateAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->getKey(),
            'user_id' => $teammate->getKey(),
        ]));

        $visibleCompany = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Visible Co']);
        $visibleEmail = Email::factory()->create([
            'workspace_id' => $this->workspace->getKey(),
            'user_id' => $this->user->getKey(),
            'connected_account_id' => $viewerAccount->getKey(),
            'sent_at' => '2026-11-01 10:00:00',
            'is_internal' => false,
        ]);
        $visibleCompany->emails()->attach($visibleEmail->getKey(), ['link_source' => 'auto']);

        $privateCompany = Company::factory()->recycle([$teammate, $this->workspace])->create(['name' => 'Private Target']);
        $privateCompany->forceFill(['last_email_at' => '2026-12-15 10:00:00'])->save();
        $privateEmail = Email::factory()->private()->create([
            'workspace_id' => $this->workspace->getKey(),
            'user_id' => $teammate->getKey(),
            'connected_account_id' => $teammateAccount->getKey(),
            'sent_at' => '2026-12-15 10:00:00',
            'is_internal' => false,
        ]);
        $privateCompany->emails()->attach($privateEmail->getKey(), ['link_source' => 'auto']);

        Sanctum::actingAs($this->user);

        $descending = collect($this->getJson('/api/v1/companies?sort=-last_email_at')->assertOk()->json('data'))
            ->pluck('attributes.name')
            ->intersect(['Visible Co', 'Private Target'])
            ->values();

        $ascending = collect($this->getJson('/api/v1/companies?sort=last_email_at')->assertOk()->json('data'))
            ->pluck('attributes.name')
            ->intersect(['Visible Co', 'Private Target'])
            ->values();

        expect($descending->all())->toBe(['Visible Co', 'Private Target'])
            ->and($ascending->all())->toBe(['Visible Co', 'Private Target']);
    });

    it('ranks a protected company as having no mail when sorting by last_email_at', function (): void {
        $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->getKey(),
            'user_id' => $this->user->getKey(),
        ]));
        $mail = function (Company $company, string $sentAt) use ($account): void {
            $company->emails()->attach(Email::factory()->create([
                'workspace_id' => $this->workspace->getKey(),
                'user_id' => $this->user->getKey(),
                'connected_account_id' => $account->getKey(),
                'sent_at' => $sentAt,
                'is_internal' => false,
            ])->getKey(), ['link_source' => 'auto']);
        };

        $open = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Open Co']);
        $protected = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Protected Counsel']);
        $vendor = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Vendor Co']);
        LegacyCompanyDomains::write($this->workspace, $protected, ['https://www.counsel-firm.test']);
        LegacyCompanyDomains::write($this->workspace, $vendor, ['vendor.test']);
        WorkspaceEmailBlocklist::factory()->protected()->domain('counsel-firm.test')->includeSubdomains()->create([
            'workspace_id' => $this->workspace->getKey(),
            'created_by' => $this->user->getKey(),
        ]);
        WorkspaceEmailBlocklist::factory()->protected()->email('ceo@vendor.test')->create([
            'workspace_id' => $this->workspace->getKey(),
            'created_by' => $this->user->getKey(),
        ]);

        $mail($open, '2026-11-01 10:00:00');
        $mail($protected, '2026-12-15 10:00:00');
        $mail($vendor, '2026-12-16 10:00:00');

        Sanctum::actingAs($this->user);

        $order = fn (string $sort): array => collect($this->getJson("/api/v1/companies?sort={$sort}")->assertOk()->json('data'))
            ->pluck('attributes.name')
            ->intersect(['Open Co', 'Protected Counsel', 'Vendor Co'])
            ->values()
            ->all();

        expect($order('-last_email_at'))->toBe(['Vendor Co', 'Open Co', 'Protected Counsel'])
            ->and($order('last_email_at'))->toBe(['Open Co', 'Vendor Co', 'Protected Counsel']);
    });

    it('ranks shared teammate mail, skips internal mail and keeps the order under a filter', function (): void {
        $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
        $this->workspace->users()->attach($teammate, ['role' => 'member']);

        $account = fn (User $user): ConnectedAccount => ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->getKey(),
            'user_id' => $user->getKey(),
        ]));
        $viewerAccount = $account($this->user);
        $teammateAccount = $account($teammate);

        $emailCompany = function (string $name, User $sender, ConnectedAccount $from, string $sentAt, array $state = []): Email {
            $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => $name, 'creation_source' => CreationSource::MAILBOX]);
            $email = Email::factory()->create([
                'workspace_id' => $this->workspace->getKey(),
                'user_id' => $sender->getKey(),
                'connected_account_id' => $from->getKey(),
                'sent_at' => $sentAt,
                'is_internal' => false,
                ...$state,
            ]);
            $company->emails()->attach($email->getKey(), ['link_source' => 'auto']);

            return $email;
        };

        $emailCompany('Own Mail', $this->user, $viewerAccount, '2026-11-01 10:00:00');
        $emailCompany('Teammate Shared', $teammate, $teammateAccount, '2026-11-20 10:00:00', ['privacy_tier' => EmailPrivacyTier::METADATA_ONLY]);
        $sharedPrivate = $emailCompany('Shared To Viewer', $teammate, $teammateAccount, '2026-12-01 10:00:00', ['privacy_tier' => EmailPrivacyTier::PRIVATE]);
        EmailShare::factory()->create(['email_id' => $sharedPrivate->getKey(), 'shared_by' => $teammate->getKey(), 'shared_with' => $this->user->getKey(), 'tier' => EmailPrivacyTier::METADATA_ONLY->value]);
        $emailCompany('Internal Only', $this->user, $viewerAccount, '2026-12-10 10:00:00', ['is_internal' => true]);
        Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Typed By Hand']);

        Sanctum::actingAs($this->user);

        $names = fn (string $query): array => collect($this->getJson('/api/v1/companies?'.$query)->assertOk()->json('data'))
            ->pluck('attributes.name')
            ->intersect(['Own Mail', 'Teammate Shared', 'Shared To Viewer', 'Internal Only', 'Typed By Hand'])
            ->values()
            ->all();

        expect($names('sort=-last_email_at'))->toBe(['Shared To Viewer', 'Teammate Shared', 'Own Mail', 'Internal Only', 'Typed By Hand'])
            ->and($names('sort=-last_email_at&filter[creation_source][$in][]=mailbox&per_page=2'))->toBe(['Shared To Viewer', 'Teammate Shared'])
            ->and($names('sort=-last_email_at,last_email_at'))->toBe(['Shared To Viewer', 'Teammate Shared', 'Own Mail', 'Internal Only', 'Typed By Hand']);

        $this->getJson('/api/v1/companies?cursor=true&sort=-last_email_at')->assertStatus(400);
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
