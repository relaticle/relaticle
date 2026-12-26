<?php

declare(strict_types=1);

use App\Enums\CreationSource;
use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\BaseCreateTool;
use App\Mcp\Tools\BaseDeleteTool;
use App\Mcp\Tools\BaseListTool;
use App\Mcp\Tools\BaseShowTool;
use App\Mcp\Tools\BaseUpdateTool;
use App\Mcp\Tools\Company\CreateCompanyTool;
use App\Mcp\Tools\Company\DeleteCompanyTool;
use App\Mcp\Tools\Company\GetCompanyTool;
use App\Mcp\Tools\Company\ListCompaniesTool;
use App\Mcp\Tools\Company\UpdateCompanyTool;
use App\Mcp\Tools\Concerns\SerializesRelatedModels;
use App\Models\Company;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Sanctum\Sanctum;

mutates(
    BaseCreateTool::class,
    BaseDeleteTool::class,
    BaseListTool::class,
    BaseShowTool::class,
    BaseUpdateTool::class,
    CreateCompanyTool::class,
    DeleteCompanyTool::class,
    GetCompanyTool::class,
    ListCompaniesTool::class,
    SerializesRelatedModels::class,
    UpdateCompanyTool::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->personalWorkspace();
});

function companyPageUrl(Workspace $workspace, Company $company): string
{
    return rtrim((string) config('app.url'), '/')."/app/{$workspace->slug}/companies/{$company->getKey()}";
}

it('can get a company by ID', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']);

    RelaticleServer::actingAs($this->user)
        ->tool(GetCompanyTool::class, ['id' => $company->id])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('data.id', $company->getKey())
            ->where('data.attributes.name', 'Acme Corp')
            ->missing('relationship_meta')
            ->etc());
});

it('links a fetched company to its page in the app', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    RelaticleServer::actingAs($this->user)
        ->tool(GetCompanyTool::class, ['id' => $company->id])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('data.url', companyPageUrl($this->workspace, $company))
            ->etc());
});

it('links a created company to its page in the app', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(CreateCompanyTool::class, ['name' => 'Linked On Create'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('data.url', companyPageUrl($this->workspace, Company::query()->where('name', 'Linked On Create')->sole()))
            ->etc());
});

it('links an updated company to its page in the app', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    RelaticleServer::actingAs($this->user)
        ->tool(UpdateCompanyTool::class, ['id' => $company->id, 'name' => 'Renamed'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('data.url', companyPageUrl($this->workspace, $company))
            ->etc());
});

it('returns bounded related tasks with count and truncation metadata', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $tasks = Task::factory()->count(27)->recycle([$this->user, $this->workspace])->create();
    $company->tasks()->attach($tasks);

    RelaticleServer::actingAs($this->user)
        ->tool(GetCompanyTool::class, [
            'id' => $company->id,
            'include' => ['tasks'],
        ])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->has('data.tasks', 25)
            ->where('relationship_meta.tasks.returned', 25)
            ->where('relationship_meta.tasks.total', 27)
            ->where('relationship_meta.tasks.truncated', true)
            ->etc());
});

it('bounds every to-many relationship expanded by a show tool', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $people = People::factory()->count(27)->recycle([$this->user, $this->workspace])
        ->sequence(fn (Sequence $sequence): array => ['created_at' => now()->subDays(26 - $sequence->index)])
        ->create(['company_id' => $company->getKey()]);
    $newestFirst = $people->sortByDesc('created_at')->pluck('id')->values();

    RelaticleServer::actingAs($this->user)
        ->tool(GetCompanyTool::class, [
            'id' => $company->getKey(),
            'include' => ['people'],
        ])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->has('data.people', 25)
            ->where('data.people.0.id', $newestFirst[0])
            ->where('data.people.24.id', $newestFirst[24])
            ->where('relationship_meta.people.returned', 25)
            ->where('relationship_meta.people.total', 27)
            ->where('relationship_meta.people.truncated', true)
            ->etc());
});

it('caps the to-many records a list tool expands for each item, not for the page', function (): void {
    $crowded = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Alpha Crowded']);
    $small = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Beta Small']);
    $crowdedPeople = People::factory()->count(12)->recycle([$this->user, $this->workspace])
        ->sequence(fn (Sequence $sequence): array => ['created_at' => now()->subDays(11 - $sequence->index)])
        ->create(['company_id' => $crowded->getKey()]);
    People::factory()->count(3)->recycle([$this->user, $this->workspace])->create(['company_id' => $small->getKey()]);
    $newestFirst = $crowdedPeople->sortByDesc('created_at')->pluck('id')->values();

    RelaticleServer::actingAs($this->user)
        ->tool(ListCompaniesTool::class, ['include' => ['people'], 'sort' => ['field' => 'name']])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->has('items.0.people', 10)
            ->where('items.0.people.0.id', $newestFirst[0])
            ->where('items.0.people.9.id', $newestFirst[9])
            ->where('items.0.relationship_meta.people', ['returned' => 10, 'total' => 12, 'truncated' => true])
            ->has('items.1.people', 3)
            ->where('items.1.relationship_meta.people', ['returned' => 3, 'total' => 3, 'truncated' => false])
            ->etc());
});

it('names the plural when a list tool gets a singular include', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(ListCompaniesTool::class, ['include' => ['opportunity']])
        ->assertHasErrors(['Did you mean `opportunities`?']);
});

it('returns actionable MCP errors without successful structured content', function (): void {
    $token = $this->user->createToken('mcp-error-contract', ['*']);

    $this->withHeader('Authorization', 'Bearer '.$token->plainTextToken)
        ->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => [
                'name' => 'update-company-tool',
                'arguments' => [
                    'id' => '01K00000000000000000000000',
                    'name' => 'Unreachable',
                ],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('result.isError', true)
        ->assertJsonPath('result.content.0.type', 'text')
        ->assertJsonPath('result.content.0.text', 'Company with ID [01K00000000000000000000000] not found.')
        ->assertJsonMissingPath('result.structuredContent');
});

it('can create, update, and clear a company account owner', function (): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => 'member']);

    RelaticleServer::actingAs($this->user)
        ->tool(CreateCompanyTool::class, [
            'name' => 'Owned Company',
            'account_owner_id' => $member->id,
        ])
        ->assertOk()
        ->assertSee($member->id);

    $company = Company::query()->where('name', 'Owned Company')->firstOrFail();
    expect($company->account_owner_id)->toBe($member->id);

    RelaticleServer::actingAs($this->user)
        ->tool(UpdateCompanyTool::class, [
            'id' => $company->id,
            'account_owner_id' => null,
        ])
        ->assertOk();

    expect($company->refresh()->account_owner_id)->toBeNull();
});

it('rejects a company account owner from another workspace', function (): void {
    $outsider = User::factory()->create();

    RelaticleServer::actingAs($this->user)
        ->tool(CreateCompanyTool::class, [
            'name' => 'Invalid Owner Company',
            'account_owner_id' => $outsider->id,
        ])
        ->assertHasErrors();

    expect(Company::query()->where('name', 'Invalid Owner Company')->exists())->toBeFalse();
});

describe('workspace scoping', function (): void {
    beforeEach(function (): void {
        // Apply workspace scope as SetApiWorkspaceContext middleware does in production
        resolve(CurrentWorkspace::class)->set($this->workspace);
    });

    it('scopes companies to current workspace', function (): void {
        $otherCompany = Company::withoutEvents(fn () => Company::factory()->create([
            'workspace_id' => Workspace::factory()->create()->id,
            'name' => 'Other Workspace Corp',
        ]));
        $ownCompany = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Own Workspace Corp']);

        RelaticleServer::actingAs($this->user)
            ->tool(ListCompaniesTool::class)
            ->assertOk()
            ->assertSee('Own Workspace Corp')
            ->assertDontSee('Other Workspace Corp');
    });

    it('cannot update a company from another workspace', function (): void {
        $otherCompany = Company::withoutEvents(fn () => Company::factory()->create([
            'workspace_id' => Workspace::factory()->create()->id,
        ]));

        RelaticleServer::actingAs($this->user)
            ->tool(UpdateCompanyTool::class, [
                'id' => $otherCompany->id,
                'name' => 'Hacked',
            ])
            ->assertHasErrors(['not found']);
    });

    it('cannot delete a company from another workspace', function (): void {
        $otherCompany = Company::withoutEvents(fn () => Company::factory()->create([
            'workspace_id' => Workspace::factory()->create()->id,
        ]));

        RelaticleServer::actingAs($this->user)
            ->tool(DeleteCompanyTool::class, [
                'id' => $otherCompany->id,
            ])
            ->assertHasErrors(['not found']);
    });

    it('cannot get a company from another workspace', function (): void {
        $otherCompany = Company::withoutEvents(fn () => Company::factory()->create([
            'workspace_id' => Workspace::factory()->create()->id,
        ]));

        RelaticleServer::actingAs($this->user)
            ->tool(GetCompanyTool::class, [
                'id' => $otherCompany->id,
            ])
            ->assertHasErrors(['not found']);
    });

    it('excludes soft-deleted companies from list', function (): void {
        $deleted = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Deleted Corp']);
        $deleted->delete();

        $active = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Active Corp']);

        RelaticleServer::actingAs($this->user)
            ->tool(ListCompaniesTool::class)
            ->assertOk()
            ->assertSee('Active Corp')
            ->assertDontSee('Deleted Corp');
    });
});

describe('pagination', function (): void {
    it('can paginate companies via MCP tool', function (): void {
        Company::factory(3)->recycle([$this->user, $this->workspace])->create();

        $page1 = RelaticleServer::actingAs($this->user)
            ->tool(ListCompaniesTool::class, [
                'per_page' => 2,
                'page' => 1,
            ]);

        $page1->assertOk();

        $page2 = RelaticleServer::actingAs($this->user)
            ->tool(ListCompaniesTool::class, [
                'per_page' => 2,
                'page' => 2,
            ]);

        $page2->assertOk();
    });

    it('includes bounded pagination metadata in list responses', function (): void {
        Company::factory(3)->recycle([$this->user, $this->workspace])->create();

        RelaticleServer::actingAs($this->user)
            ->tool(ListCompaniesTool::class, [
                'per_page' => 2,
                'page' => 1,
            ])
            ->assertOk()
            ->assertSee('"page":1')
            ->assertSee('"per_page":2')
            ->assertSee('"has_more":true')
            ->assertSee('"next_page":2');

        RelaticleServer::actingAs($this->user)
            ->tool(ListCompaniesTool::class, [
                'per_page' => 2,
                'page' => 2,
            ])
            ->assertOk()
            ->assertSee('"has_more":false')
            ->assertSee('"next_page":null');
    });

    it('rejects list page sizes above the MCP payload cap', function (): void {
        RelaticleServer::actingAs($this->user)
            ->tool(ListCompaniesTool::class, ['per_page' => 26])
            ->assertHasErrors();
    });
});

describe('custom attributes serialization', function (): void {
    it('returns empty custom_attributes as object not array', function (): void {
        $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

        RelaticleServer::actingAs($this->user)
            ->tool(GetCompanyTool::class, ['id' => $company->id])
            ->assertOk()
            ->assertSee('"custom_attributes":{}');
    });

    it('keeps the eager loaded link rows out of list items', function (): void {
        Company::factory()->recycle([$this->user, $this->workspace])->create();

        RelaticleServer::actingAs($this->user)
            ->tool(ListCompaniesTool::class)
            ->assertOk()
            ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
                ->has('items.0', fn (AssertableJson $item): AssertableJson => $item
                    ->missing('outgoingLinks')
                    ->missing('incomingLinks')
                    ->missing('customAttributeValues')
                    ->etc())
                ->etc());
    });
});

describe('validation', function (): void {
    it('rejects empty name on create', function (): void {
        RelaticleServer::actingAs($this->user)
            ->tool(CreateCompanyTool::class, [])
            ->assertHasErrors(['name']);
    });

    it('rejects name exceeding 255 characters', function (): void {
        RelaticleServer::actingAs($this->user)
            ->tool(CreateCompanyTool::class, [
                'name' => str_repeat('a', 256),
            ])
            ->assertHasErrors(['name']);
    });

    it('rejects a company whose domain is already taken in the workspace', function (): void {
        RelaticleServer::actingAs($this->user)
            ->tool(CreateCompanyTool::class, ['name' => 'Acme', 'custom_attributes' => ['domains' => ['acme.com']]])
            ->assertOk();

        RelaticleServer::actingAs($this->user)
            ->tool(CreateCompanyTool::class, ['name' => 'Acme Again', 'custom_attributes' => ['domains' => ['https://www.acme.com']]])
            ->assertHasErrors();

        expect(Company::query()->where('name', 'Acme Again')->exists())->toBeFalse();
    });

    it('reports a non-scalar update id as a validation error', function (): void {
        RelaticleServer::actingAs($this->user)
            ->tool(UpdateCompanyTool::class, [
                'id' => ['not-an-id'],
                'name' => 'Renamed Corp',
            ])
            ->assertHasErrors(['id'])
            ->assertDontSee('internal server error');
    });

    it('sets creation source to MCP', function (): void {
        RelaticleServer::actingAs($this->user)
            ->tool(CreateCompanyTool::class, [
                'name' => 'Source Test Corp',
            ])
            ->assertOk();

        $company = Company::query()->where('name', 'Source Test Corp')->first();
        expect($company->creation_source)->toBe(CreationSource::MCP);
    });
});

describe('creation source filtering', function (): void {
    it('filters companies by creation source', function (): void {
        Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Sample Corp', 'creation_source' => CreationSource::SAMPLE]);
        Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Real Corp', 'creation_source' => CreationSource::WEB]);

        RelaticleServer::actingAs($this->user)
            ->tool(ListCompaniesTool::class, ['filter' => ['creation_source' => ['$eq' => 'sample']]])
            ->assertOk()
            ->assertSee('Sample Corp')
            ->assertDontSee('Real Corp');
    });
});

describe('date filtering', function (): void {
    it('filters companies created on or after a date', function (): void {
        $old = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ancient Corp']);
        $old->forceFill(['created_at' => now()->subMonth()])->saveQuietly();

        Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Recent Corp']);

        RelaticleServer::actingAs($this->user)
            ->tool(ListCompaniesTool::class, ['filter' => ['created_at' => ['$gte' => now()->subWeek()->toDateString()]]])
            ->assertOk()
            ->assertSee('Recent Corp')
            ->assertDontSee('Ancient Corp');
    });

    it('filters companies created on or before a date', function (): void {
        $old = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ancient Corp']);
        $old->forceFill(['created_at' => now()->subMonth()])->saveQuietly();

        Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Recent Corp']);

        RelaticleServer::actingAs($this->user)
            ->tool(ListCompaniesTool::class, ['filter' => ['created_at' => ['$lte' => now()->subWeek()->toDateString()]]])
            ->assertOk()
            ->assertSee('Ancient Corp')
            ->assertDontSee('Recent Corp');
    });
});

it('cannot read a company from another workspace over the mcp route', function (): void {
    $otherCompany = Company::withoutEvents(fn (): Company => Company::factory()->create([
        'workspace_id' => Workspace::factory()->create()->id,
        'name' => 'Other Workspace Corp',
    ]));

    Sanctum::actingAs($this->user, ['*']);

    $response = $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => [
            'name' => 'get-company-tool',
            'arguments' => ['id' => $otherCompany->id],
        ],
    ])->assertOk();

    expect($response->json('result.isError'))->toBeTrue()
        ->and((string) $response->getContent())->not->toContain('Other Workspace Corp');
});
