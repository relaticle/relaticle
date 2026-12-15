<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\BaseListTool;
use App\Mcp\Tools\GetCrmSchemaTool;
use App\Mcp\Tools\Opportunity\ListOpportunitiesTool;
use App\Mcp\Tools\People\ListPeopleTool;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\CustomAttributeFilterSchema;
use App\Queries\EntityFilters;
use App\Queries\Filters\CustomAttributeFilter;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;
use Illuminate\Validation\ValidationException;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Spatie\QueryBuilder\QueryBuilder;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(
    BaseListTool::class,
    CustomAttributeFilter::class,
    CustomAttributeFilterSchema::class,
    GetCrmSchemaTool::class,
    ListOpportunitiesTool::class,
    ListPeopleTool::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->personalWorkspace();
    $this->actingAs($this->user);
    resolve(CurrentWorkspace::class)->set($this->workspace);
});

function filterTestField(Workspace $workspace, string $entityType, string $code, string $type, ?CustomAttributeSettingsData $settings = null): CustomAttribute
{
    return CustomAttribute::query()->create([
        'tenant_id' => $workspace->getKey(),
        'entity_type' => $entityType,
        'code' => $code,
        'name' => ucfirst(str_replace('_', ' ', $code)),
        'type' => $type,
        'sort_order' => 99,
        'active' => true,
        'settings' => $settings ?? new CustomAttributeSettingsData,
    ]);
}

function filterTestOptionId(CustomAttribute $field, string $label): string
{
    return (string) $field->options()->where('name', $label)->value('id');
}

it('filters by custom attribute equality',
    function (): void {
        $opportunity1 = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Deal A']);
        $opportunity2 = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Deal B']);

        $stageField = CustomAttribute::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $this->workspace->getKey())
            ->where('entity_type', 'opportunity')
            ->where('code', 'stage')
            ->first();

        expect($stageField)->not->toBeNull('Stage custom attribute must exist for this test');

        $opportunity1->saveCustomAttributeValue($stageField, filterTestOptionId($stageField, 'Proposal/Price Quote'));
        $opportunity2->saveCustomAttributeValue($stageField, filterTestOptionId($stageField, 'Prospecting'));

        $request = new Request([
            'filter' => [
                'custom_attributes' => [
                    'stage' => ['$eq' => 'Proposal/Price Quote'],
                ],
            ],
        ]);

        $results = QueryBuilder::for(Opportunity::query()->withCustomAttributeValues(), $request)
            ->allowedFilters(
                ...new EntityFilters($this->user)->for(CrmEntity::Opportunity),
            )
            ->get();

        expect($results)->toHaveCount(1)
            ->and($results->first()->name)->toBe('Deal A');
    });

it('filters by currency field with gte operator', function (): void {
    $opportunity1 = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Big Deal']);
    $opportunity2 = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Small Deal']);

    $amountField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'amount')
        ->first();

    expect($amountField)->not->toBeNull('Amount custom attribute must exist for this test');

    $opportunity1->saveCustomAttributeValue($amountField, 100000);
    $opportunity2->saveCustomAttributeValue($amountField, 5000);

    $request = new Request([
        'filter' => [
            'custom_attributes' => [
                'amount' => ['$gte' => 50000],
            ],
        ],
    ]);

    $results = QueryBuilder::for(Opportunity::query()->withCustomAttributeValues(), $request)
        ->allowedFilters(
            ...new EntityFilters($this->user)->for(CrmEntity::Opportunity),
        )
        ->get();

    expect($results)->toHaveCount(1)
        ->and($results->first()->name)->toBe('Big Deal');
});

it('rejects unknown field codes', function (): void {
    $request = new Request([
        'filter' => [
            'custom_attributes' => [
                'nonexistent_field' => ['$eq' => 'test'],
            ],
        ],
    ]);

    expect(fn (): Collection => QueryBuilder::for(Opportunity::query()->withCustomAttributeValues(), $request)
        ->allowedFilters(
            ...new EntityFilters($this->user)->for(CrmEntity::Opportunity),
        )
        ->get())
        ->toThrow(function (ValidationException $exception): void {
            expect(array_keys($exception->errors()))->toBe(['filter.custom_attributes.nonexistent_field'])
                ->and($exception->getMessage())->toContain('"nonexistent_field" is not a filterable custom attribute on opportunity.');
        });
});

it('names one unknown field code at a time', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, [
            'filter' => [
                'custom_attributes' => [
                    'first_typo' => ['$eq' => 'x'],
                    'second_typo' => ['$eq' => 'y'],
                ],
            ],
        ])
        ->assertHasErrors(['"first_typo" is not a filterable custom attribute on opportunity.']);
});

it('rejects unknown operators', function (): void {
    $amountField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'amount')
        ->firstOrFail();

    $request = new Request([
        'filter' => [
            'custom_attributes' => [
                $amountField->code => ['approximately' => 50000],
            ],
        ],
    ]);

    expect(fn (): Collection => QueryBuilder::for(Opportunity::query()->withCustomAttributeValues(), $request)
        ->allowedFilters(
            ...new EntityFilters($this->user)->for(CrmEntity::Opportunity),
        )
        ->get())
        ->toThrow(function (ValidationException $exception): void {
            expect(array_keys($exception->errors()))->toBe(['filter.custom_attributes.amount.approximately'])
                ->and($exception->getMessage())->toContain('amount does not support approximately.');
        });
});

it('rejects more than 20 filter conditions', function (): void {
    $filters = [];

    for ($i = 0; $i < 21; $i++) {
        $filters["field_{$i}"] = ['$eq' => 'test'];
    }

    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, ['filter' => ['custom_attributes' => $filters]])
        ->assertHasErrors(['A filter holds at most 20 conditions. This one has 21.']);
});

it('counts each domain condition toward the 20 condition limit', function (): void {
    $filters = [];

    for ($i = 0; $i < 21; $i++) {
        $filters["field_{$i}"] = ['domain' => ['$in' => ['acme.com']]];
    }

    RelaticleServer::actingAs($this->user)
        ->tool(ListPeopleTool::class, ['filter' => ['custom_attributes' => $filters]])
        ->assertHasErrors(['A filter holds at most 20 conditions. This one has 21.']);
});

it('returns an actionable MCP error for an operator incompatible with the field type', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, [
            'filter' => [
                'custom_attributes' => [
                    'amount' => ['$contains' => '500'],
                ],
            ],
        ])
        ->assertHasErrors(['amount does not support $contains.']);
});

it('names an operator the field takes when a custom attribute is given a bare value', function (string $code, string $operator): void {
    RelaticleServer::actingAs($this->user)
        ->tool(ListPeopleTool::class, ['filter' => ['custom_attributes' => [$code => 'ana@acme.com']]])
        ->assertHasErrors(["{$code} takes an operator object, for example {\"{$operator}\": ...}."]);
})->with([
    'email' => ['emails', '$has_any'],
    'phone' => ['phone_number', '$has_any'],
    'text' => ['job_title', '$eq'],
]);

it('rejects an encrypted custom attribute as an unknown filter code', function (): void {
    filterTestField($this->workspace, 'opportunity', 'secret_code', 'text', new CustomAttributeSettingsData(encrypted: true));

    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, [
            'filter' => ['custom_attributes' => ['secret_code' => ['$eq' => 'x']]],
        ])
        ->assertHasErrors(['"secret_code" is not a filterable custom attribute on opportunity']);
});

it('sees a custom attribute created or deactivated after an earlier filter in the same process', function (): void {
    filterTestField($this->workspace, 'people', 'first_note', 'text');
    $ana = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana']);
    peopleNamesMatching($this->user, ['custom_attributes' => ['first_note' => ['$is_empty' => true]]]);

    $second = filterTestField($this->workspace, 'people', 'second_note', 'text');
    $ana->saveCustomAttributeValue($second, 'hello');

    expect(peopleNamesMatching($this->user, ['custom_attributes' => ['second_note' => ['$contains' => 'hell']]]))->toBe(['Ana']);

    $second->update(['active' => false]);

    RelaticleServer::actingAs($this->user)
        ->tool(ListPeopleTool::class, ['filter' => ['custom_attributes' => ['second_note' => ['$contains' => 'hell']]]])
        ->assertHasErrors(['"second_note" is not a filterable custom attribute on people']);
});

it('returns an actionable MCP error for an invalid operand shape', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, [
            'filter' => [
                'custom_attributes' => [
                    'stage' => ['$in' => ['nested' => 'Qualification']],
                ],
            ],
        ])
        ->assertHasErrors(['must be an array']);
});

it('returns an actionable MCP error for an operand that is not the declared type', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, [
            'filter' => [
                'custom_attributes' => [
                    'amount' => ['$gt' => 'lots'],
                ],
            ],
        ])
        ->assertHasErrors(['must be a number']);
});

it('accepts a single value for an array operand', function (): void {
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Qualified Deal']);
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Proposed Deal']);

    $stageField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'stage')
        ->firstOrFail();

    $opportunity->saveCustomAttributeValue($stageField, filterTestOptionId($stageField, 'Qualification'));

    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, [
            'filter' => [
                'custom_attributes' => [
                    'stage' => ['$in' => 'Qualification'],
                ],
            ],
        ])
        ->assertOk()
        ->assertSee('Qualified Deal')
        ->assertDontSee('Proposed Deal');
});

it('matches a choice option by its label or a differently cased label', function (string $operand): void {
    $stage = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'opportunity', 'stage');
    $won = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Won Deal']);
    $lost = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Lost Deal']);
    $won->saveCustomAttributeValue($stage, filterTestOptionId($stage, 'Closed Won'));
    $lost->saveCustomAttributeValue($stage, filterTestOptionId($stage, 'Closed Lost'));

    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, ['filter' => ['custom_attributes' => ['stage' => ['$eq' => $operand]]]])
        ->assertOk()
        ->assertSee('Won Deal')
        ->assertDontSee('Lost Deal');
})->with([
    'label' => 'Closed Won',
    'cased and padded label' => '  closed won ',
]);

it('matches a choice option by its id', function (): void {
    $stage = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'opportunity', 'stage');
    $won = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Won Deal']);
    $lost = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Lost Deal']);
    $won->saveCustomAttributeValue($stage, filterTestOptionId($stage, 'Closed Won'));
    $lost->saveCustomAttributeValue($stage, filterTestOptionId($stage, 'Closed Lost'));

    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, ['filter' => ['custom_attributes' => ['stage' => ['$eq' => filterTestOptionId($stage, 'Closed Won')]]]])
        ->assertOk()
        ->assertSee('Won Deal')
        ->assertDontSee('Lost Deal');
});

it('resolves a list mixing a label and an option id', function (): void {
    $stage = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'opportunity', 'stage');
    $won = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Won Deal']);
    $qualified = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Qualified Deal']);
    $lost = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Lost Deal']);
    $won->saveCustomAttributeValue($stage, filterTestOptionId($stage, 'Closed Won'));
    $qualified->saveCustomAttributeValue($stage, filterTestOptionId($stage, 'Qualification'));
    $lost->saveCustomAttributeValue($stage, filterTestOptionId($stage, 'Closed Lost'));

    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, ['filter' => ['custom_attributes' => ['stage' => ['$in' => ['Closed Won', filterTestOptionId($stage, 'Qualification')]]]]])
        ->assertOk()
        ->assertSee('Won Deal')
        ->assertSee('Qualified Deal')
        ->assertDontSee('Lost Deal');
});

it('rejects an unknown option label and lists the valid labels', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, ['filter' => ['custom_attributes' => ['stage' => ['$eq' => 'Nope']]]])
        ->assertHasErrors(['option "Nope" is not one of: Prospecting, Qualification']);
});

it('rejects an option id that no longer exists', function (): void {
    $staleId = (string) Str::ulid();

    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, ['filter' => ['custom_attributes' => ['stage' => ['$eq' => $staleId]]]])
        ->assertHasErrors(["option \"{$staleId}\" is not one of"]);
});

it('rejects an option id that belongs to another workspace', function (): void {
    $stranger = User::factory()->withPersonalWorkspace()->create();
    $foreignStage = WorkspaceCustomAttribute::byCode($stranger->personalWorkspace()->getKey(), 'opportunity', 'stage');
    $foreignWonId = filterTestOptionId($foreignStage, 'Closed Won');

    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, ['filter' => ['custom_attributes' => ['stage' => ['$eq' => $foreignWonId]]]])
        ->assertHasErrors(["option \"{$foreignWonId}\" is not one of"]);
});

it('matches a record holding any one of the requested multi-select options', function (): void {
    $temperature = resolve(CreateCustomAttribute::class)->execute($this->user, [
        'entity_type' => 'opportunity',
        'name' => 'Temperature',
        'code' => 'temperature',
        'type' => 'multi-select',
        'options' => ['Hot', 'Warm', 'Cold'],
    ]);
    $hot = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Hot Deal']);
    $warm = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Warm Deal']);
    $cold = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Cold Deal']);
    $hot->saveCustomAttributeValue($temperature, [filterTestOptionId($temperature, 'Hot')]);
    $warm->saveCustomAttributeValue($temperature, [filterTestOptionId($temperature, 'Warm')]);
    $cold->saveCustomAttributeValue($temperature, [filterTestOptionId($temperature, 'Cold')]);

    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, ['filter' => ['custom_attributes' => ['temperature' => ['$has_any' => ['Hot', 'Warm']]]]])
        ->assertOk()
        ->assertSee('Hot Deal')
        ->assertSee('Warm Deal')
        ->assertDontSee('Cold Deal');
});

it('matches free-text tags by their raw value without an option lookup', function (): void {
    $labels = resolve(CreateCustomAttribute::class)->execute($this->user, [
        'entity_type' => 'opportunity',
        'name' => 'Labels',
        'code' => 'labels',
        'type' => 'tags-input',
    ]);
    $urgent = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Urgent Deal']);
    $calm = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Calm Deal']);
    $urgent->saveCustomAttributeValue($labels, ['urgent']);
    $calm->saveCustomAttributeValue($labels, ['someday']);

    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, ['filter' => ['custom_attributes' => ['labels' => ['$has_any' => ['urgent']]]]])
        ->assertOk()
        ->assertSee('Urgent Deal')
        ->assertDontSee('Calm Deal');
});

it('keeps a free-text tag containing a comma whole', function (): void {
    $labels = resolve(CreateCustomAttribute::class)->execute($this->user, [
        'entity_type' => 'opportunity',
        'name' => 'Labels',
        'code' => 'labels',
        'type' => 'tags-input',
    ]);
    $urgent = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Urgent Deal']);
    $calm = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Calm Deal']);
    $urgent->saveCustomAttributeValue($labels, ['Hot, urgent']);
    $calm->saveCustomAttributeValue($labels, ['urgent']);

    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, ['filter' => ['custom_attributes' => ['labels' => ['$has_any' => 'Hot, urgent']]]])
        ->assertOk()
        ->assertSee('Urgent Deal')
        ->assertDontSee('Calm Deal');
});

it('keeps a link containing a comma whole', function (): void {
    $linkedin = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'people', 'linkedin');
    $matching = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Matching Person']);
    $other = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Other Person']);
    $matching->saveCustomAttributeValue($linkedin, ['https://example.com/?a=1,2']);
    $other->saveCustomAttributeValue($linkedin, ['https://example.com/?a=1']);

    RelaticleServer::actingAs($this->user)
        ->tool(ListPeopleTool::class, ['filter' => ['custom_attributes' => ['linkedin' => ['$has_any' => 'example.com/?a=1,2']]]])
        ->assertOk()
        ->assertSee('Matching Person')
        ->assertDontSee('Other Person');
});

it('rejects a label shared by two options and asks for the id', function (): void {
    $stage = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'opportunity', 'stage');

    CustomAttributeOption::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'custom_attribute_id' => $stage->getKey(),
        'name' => 'CLOSED WON',
        'sort_order' => 99,
    ]);

    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, ['filter' => ['custom_attributes' => ['stage' => ['$eq' => 'Closed Won']]]])
        ->assertHasErrors(['is ambiguous']);
});

it('rejects a list operand longer than one hundred values', function (): void {
    $values = array_map(fn (int $i): string => "Value {$i}", range(1, 101));

    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, ['filter' => ['custom_attributes' => ['stage' => ['$in' => $values]]]])
        ->assertHasErrors(['stage $in takes at most 100 values.']);
});

it('publishes list and emptiness operators for email, phone, and link types', function (): void {
    $operators = ['$has_any', '$has_none', '$contains', '$starts_with', '$ends_with', '$is_empty'];
    $domain = [
        'operators' => ['$in', '$not_in'],
        'matches' => 'the host of each value',
        'example' => ['domain' => ['$in' => ['acme.com']]],
    ];

    RelaticleServer::actingAs($this->user)
        ->tool(GetCrmSchemaTool::class, ['entity_type' => 'people'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('filterable_fields.types.email.operators', $operators)
            ->where('filterable_fields.types.email.sub_fields.domain', $domain)
            ->where('filterable_fields.types.email.matching', CustomAttributeType::EMAIL->filterMatching())
            ->where('filterable_fields.types.email.partial_matching', CustomAttributeType::EMAIL->partialMatching())
            ->where('filterable_fields.types.phone.operators', $operators)
            ->where('filterable_fields.types.phone.matching', CustomAttributeType::PHONE->filterMatching())
            ->where('filterable_fields.types.phone.partial_matching', CustomAttributeType::PHONE->partialMatching())
            ->missing('filterable_fields.types.phone.sub_fields')
            ->where('filterable_fields.types.link.operators', $operators)
            ->where('filterable_fields.types.link.sub_fields.domain', $domain)
            ->where('filterable_fields.types.link.matching', CustomAttributeType::LINK->filterMatching())
            ->where('filterable_fields.types.link.partial_matching', CustomAttributeType::LINK->partialMatching())
            ->where('filterable_fields.custom_attributes.emails', ['name' => 'Emails', 'type' => 'email'])
            ->where('filterable_fields.custom_attributes.phone_number.type', 'phone')
            ->where('filterable_fields.custom_attributes.linkedin.type', 'link')
            ->etc());
});

it('includes records with no value when excluding single-choice options', function (): void {
    $stage = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'opportunity', 'stage');
    $qualified = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Qualified Deal']);
    $prospect = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Prospect Deal']);
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Unstaged Deal']);
    $qualified->saveCustomAttributeValue($stage, filterTestOptionId($stage, 'Qualification'));
    $prospect->saveCustomAttributeValue($stage, filterTestOptionId($stage, 'Prospecting'));

    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, ['filter' => ['custom_attributes' => ['stage' => ['$not_in' => ['Prospecting']]]]])
        ->assertOk()
        ->assertSee('Qualified Deal')
        ->assertSee('Unstaged Deal')
        ->assertDontSee('Prospect Deal');
});

it('includes records with no value when excluding multi-choice options', function (): void {
    $temperature = resolve(CreateCustomAttribute::class)->execute($this->user, [
        'entity_type' => 'opportunity',
        'name' => 'Temperature',
        'code' => 'temperature',
        'type' => 'multi-select',
        'options' => ['Hot', 'Warm'],
    ]);
    $hot = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Hot Deal']);
    $warm = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Warm Deal']);
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Untagged Deal']);
    $hot->saveCustomAttributeValue($temperature, [filterTestOptionId($temperature, 'Hot')]);
    $warm->saveCustomAttributeValue($temperature, [filterTestOptionId($temperature, 'Warm')]);

    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, ['filter' => ['custom_attributes' => ['temperature' => ['$has_none' => ['Hot']]]]])
        ->assertOk()
        ->assertSee('Warm Deal')
        ->assertSee('Untagged Deal')
        ->assertDontSee('Hot Deal');
});

it('keeps a free-text tag containing a comma whole when excluding it', function (): void {
    $labels = resolve(CreateCustomAttribute::class)->execute($this->user, [
        'entity_type' => 'opportunity',
        'name' => 'Labels',
        'code' => 'labels',
        'type' => 'tags-input',
    ]);
    $excluded = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Excluded Deal']);
    $kept = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Kept Deal']);
    $excluded->saveCustomAttributeValue($labels, ['Hot, urgent']);
    $kept->saveCustomAttributeValue($labels, ['urgent']);

    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, ['filter' => ['custom_attributes' => ['labels' => ['$has_none' => 'Hot, urgent']]]])
        ->assertOk()
        ->assertSee('Kept Deal')
        ->assertDontSee('Excluded Deal');
});

it('treats a missing row, a null, a blank string and an empty array as empty', function (string $type, array $options, mixed $emptyValue, mixed $filledValue): void {
    $field = resolve(CreateCustomAttribute::class)->execute($this->user, array_filter([
        'entity_type' => 'opportunity',
        'name' => 'Probe',
        'code' => 'probe',
        'type' => $type,
        'options' => $options,
    ]));
    $stored = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Stored Empty']);
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Never Set']);
    $filled = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Has Value']);
    $stored->saveCustomAttributeValue($field, $emptyValue);
    $filled->saveCustomAttributeValue($field, $options === [] ? $filledValue : array_map(fn (string $label): string => filterTestOptionId($field, $label), $filledValue));

    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, ['filter' => ['custom_attributes' => ['probe' => ['$is_empty' => true]]]])
        ->assertOk()
        ->assertSee('Stored Empty')
        ->assertSee('Never Set')
        ->assertDontSee('Has Value');

    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, ['filter' => ['custom_attributes' => ['probe' => ['$is_empty' => false]]]])
        ->assertOk()
        ->assertSee('Has Value')
        ->assertDontSee('Stored Empty')
        ->assertDontSee('Never Set');
})->with([
    'text blank string' => ['text', [], '', 'Acme'],
    'number null' => ['number', [], null, 5],
    'multi-select empty array' => ['multi-select', ['Hot'], [], ['Hot']],
]);

it('does not resolve option labels for the emptiness operand', function (): void {
    $stage = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'opportunity', 'stage');
    $staged = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Staged Deal']);
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Unstaged Deal']);
    $staged->saveCustomAttributeValue($stage, filterTestOptionId($stage, 'Qualification'));

    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, ['filter' => ['custom_attributes' => ['stage' => ['$is_empty' => true]]]])
        ->assertOk()
        ->assertSee('Unstaged Deal')
        ->assertDontSee('Staged Deal');
});

it('rejects an empty exclusion list instead of matching everything', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(ListOpportunitiesTool::class, ['filter' => ['custom_attributes' => ['stage' => ['$not_in' => []]]]])
        ->assertHasErrors(['must be an array of strings']);
});

it('filters json array custom attributes through the people list tool', function (string $fieldCode, mixed $matchingValue, mixed $otherValue, string $operand): void {
    $matchingPerson = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Matching Person']);
    $otherPerson = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Other Person']);
    $field = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'people')
        ->where('code', $fieldCode)
        ->firstOrFail();

    $matchingPerson->saveCustomAttributeValue($field, $matchingValue);
    $otherPerson->saveCustomAttributeValue($field, $otherValue);

    RelaticleServer::actingAs($this->user)
        ->tool(ListPeopleTool::class, [
            'filter' => [
                'custom_attributes' => [
                    $fieldCode => ['$has_any' => $operand],
                ],
            ],
        ])
        ->assertOk()
        ->assertSee('Matching Person')
        ->assertDontSee('Other Person');
})->with([
    'email' => ['emails', ['match@example.com'], ['other@example.com'], 'match@example.com'],
    'phone' => ['phone_number', '+15550000001', '+15550000002', '+15550000001'],
    'link' => ['linkedin', 'https://example.com/match', 'https://example.com/other', 'example.com/match'],
]);

it('handles empty filter object as no-op', function (): void {
    $countBefore = Opportunity::query()->count();

    Opportunity::factory()->recycle([$this->user, $this->workspace])->count(3)->create();

    $request = new Request([
        'filter' => [
            'custom_attributes' => [],
        ],
    ]);

    $results = QueryBuilder::for(Opportunity::query()->withCustomAttributeValues(), $request)
        ->allowedFilters(
            ...new EntityFilters($this->user)->for(CrmEntity::Opportunity),
        )
        ->get();

    expect($results)->toHaveCount($countBefore + 3);
});

/**
 * @param  array<string, mixed>  $filter
 * @return list<string>
 */
function peopleNamesMatching(User $user, array $filter): array
{
    $names = [];

    RelaticleServer::actingAs($user)
        ->tool(ListPeopleTool::class, ['filter' => $filter])
        ->assertOk()
        ->assertStructuredContent(function (AssertableJson $json) use (&$names): void {
            $names = collect($json->toArray()['items'])->pluck('attributes.name')->sort()->values()->all();
            $json->etc();
        });

    return $names;
}

it('matches an email in any case and by domain', function (): void {
    $emails = filterTestField($this->workspace, 'people', 'work_emails', 'email', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    $ana = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana']);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Bob'])->saveCustomAttributeValue($emails, ['bob@globex.com']);
    $ana->saveCustomAttributeValue($emails, ['Ana.Smith@Acme.com']);

    expect(peopleNamesMatching($this->user, ['custom_attributes' => ['work_emails' => ['$has_any' => ['ana.smith@acme.com']]]]))->toBe(['Ana'])
        ->and(peopleNamesMatching($this->user, ['custom_attributes' => ['work_emails' => ['$has_none' => ['ANA.smith@acme.com']]]]))->toBe(['Bob'])
        ->and(peopleNamesMatching($this->user, ['custom_attributes' => ['work_emails' => ['domain' => ['$in' => ['ACME.com']]]]]))->toBe(['Ana'])
        ->and(peopleNamesMatching($this->user, ['custom_attributes' => ['work_emails' => ['domain' => ['$in' => 'acme.com,globex.com']]]]))->toBe(['Ana', 'Bob'])
        ->and(peopleNamesMatching($this->user, ['custom_attributes' => ['work_emails' => ['domain' => ['$not_in' => ['acme.com']]]]]))->toBe(['Bob']);
});

it('matches a phone written in another format', function (): void {
    $phone = filterTestField($this->workspace, 'people', 'mobile', 'phone', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana'])->saveCustomAttributeValue($phone, ['+1 (415) 555-0100']);

    expect(peopleNamesMatching($this->user, ['custom_attributes' => ['mobile' => ['$has_any' => ['+1 415 555 0100']]]]))->toBe(['Ana']);
});

it('still finds a phone stored before normalization by its stored spelling', function (): void {
    $phone = filterTestField($this->workspace, 'people', 'mobile', 'phone', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    $ana = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana']);
    DB::table('custom_attribute_values')->insert([
        'id' => (string) Str::ulid(),
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'people',
        'entity_id' => $ana->getKey(),
        'custom_attribute_id' => $phone->getKey(),
        'json_value' => json_encode(['+1 (415) 555-0100']),
    ]);

    expect(peopleNamesMatching($this->user, ['custom_attributes' => ['mobile' => ['$has_any' => ['+1 (415) 555-0100']]]]))->toBe(['Ana']);
});

it('skips a stored value that is not a list', function (string $json): void {
    $emails = filterTestField($this->workspace, 'people', 'work_emails', 'email', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    $ana = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana']);
    DB::table('custom_attribute_values')->insert([
        'id' => (string) Str::ulid(),
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'people',
        'entity_id' => $ana->getKey(),
        'custom_attribute_id' => $emails->getKey(),
        'json_value' => $json,
    ]);

    expect(peopleNamesMatching($this->user, ['custom_attributes' => ['work_emails' => ['$has_any' => ['ana@acme.com']]]]))->toBe([])
        ->and(peopleNamesMatching($this->user, ['custom_attributes' => ['work_emails' => ['domain' => ['$in' => ['acme.com']]]]]))->toBe([]);
})->with(['json null' => ['null'], 'json string' => ['"ana@acme.com"']]);

it('matches a url-variant link by its host', function (): void {
    $site = filterTestField($this->workspace, 'people', 'site', 'link', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana'])->saveCustomAttributeValue($site, ['https://www.Acme.com/team']);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Bob'])->saveCustomAttributeValue($site, ['https://globex.com?ref=a@acme.com']);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Cy'])->saveCustomAttributeValue($site, ['https://user:pw@acme.com:8080/x#top']);

    expect(peopleNamesMatching($this->user, ['custom_attributes' => ['site' => ['domain' => ['$in' => ['acme.com']]]]]))->toBe(['Ana', 'Cy'])
        ->and(peopleNamesMatching($this->user, ['custom_attributes' => ['site' => ['domain' => ['$not_in' => ['acme.com']]]]]))->toBe(['Bob']);
});

it('finds a stored link by a raw url operand', function (): void {
    $site = filterTestField($this->workspace, 'people', 'homepage', 'link', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana'])->saveCustomAttributeValue($site, ['https://acme.com/team, hiring']);

    expect(peopleNamesMatching($this->user, ['custom_attributes' => ['homepage' => ['$has_any' => ['HTTPS://acme.com/team, hiring']]]]))->toBe(['Ana']);
});

it('matches a url link typed with or without its scheme', function (string $operand, array $names): void {
    $site = filterTestField($this->workspace, 'people', 'homepage', 'link', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana'])->saveCustomAttributeValue($site, ['https://acme.com/team']);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Bob'])->saveCustomAttributeValue($site, ['acme.com/jobs']);

    expect(peopleNamesMatching($this->user, ['custom_attributes' => ['homepage' => ['$has_any' => [$operand]]]]))->toBe($names);
})->with([
    'no scheme against a stored scheme' => ['acme.com/team', ['Ana']],
    'other scheme, uppercase host and trailing slash' => ['HTTP://ACME.com/team/', ['Ana']],
    'scheme against a value stored without one' => ['https://acme.com/jobs', ['Bob']],
    'another path' => ['acme.com/pricing', []],
]);

it('reads a domain operand that stacks schemes as its host', function (): void {
    $site = filterTestField($this->workspace, 'people', 'site', 'domain', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    $ana = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana']);
    DB::table('custom_attribute_values')->insert([
        'id' => (string) Str::ulid(),
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'people',
        'entity_id' => $ana->getKey(),
        'custom_attribute_id' => $site->getKey(),
        'json_value' => json_encode(['acme.com']),
    ]);

    expect(peopleNamesMatching($this->user, ['custom_attributes' => ['site' => ['$has_any' => ['http://http://acme.com']]]]))->toBe(['Ana'])
        ->and(peopleNamesMatching($this->user, ['custom_attributes' => ['site' => ['$has_any' => ["http:// http://\tacme.com"]]]]))->toBe(['Ana'])
        ->and(peopleNamesMatching($this->user, ['custom_attributes' => ['site' => ['$has_any' => ['http://acme.com']]]]))->toBe(['Ana']);
});

it('finds a domain stored in a legacy spelling by its url operand', function (): void {
    $site = filterTestField($this->workspace, 'people', 'site', 'domain', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    $ana = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana']);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Bob']);
    DB::table('custom_attribute_values')->insert([
        'id' => (string) Str::ulid(),
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'people',
        'entity_id' => $ana->getKey(),
        'custom_attribute_id' => $site->getKey(),
        'json_value' => json_encode(['www.acme.com']),
    ]);

    expect(peopleNamesMatching($this->user, ['custom_attributes' => ['site' => ['$has_any' => ['https://www.acme.com']]]]))->toBe(['Ana'])
        ->and(peopleNamesMatching($this->user, ['custom_attributes' => ['site' => ['$has_none' => ['https://www.acme.com']]]]))->toBe(['Bob']);
});

it('matches a domain stored in mixed case by an operand in any case', function (): void {
    $site = filterTestField($this->workspace, 'people', 'site', 'domain', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    $ana = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana']);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Bob']);
    DB::table('custom_attribute_values')->insert([
        'id' => (string) Str::ulid(),
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'people',
        'entity_id' => $ana->getKey(),
        'custom_attribute_id' => $site->getKey(),
        'json_value' => json_encode(['www.Acme.com']),
    ]);

    expect(peopleNamesMatching($this->user, ['custom_attributes' => ['site' => ['$has_any' => ['WWW.ACME.COM']]]]))->toBe(['Ana'])
        ->and(peopleNamesMatching($this->user, ['custom_attributes' => ['site' => ['$has_none' => ['WWW.ACME.COM']]]]))->toBe(['Bob']);
});

it('finds a domain field value that is not a host by the way it was typed', function (): void {
    $site = filterTestField($this->workspace, 'people', 'site', 'domain', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    $ana = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana']);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Bob']);
    DB::table('custom_attribute_values')->insert([
        'id' => (string) Str::ulid(),
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'people',
        'entity_id' => $ana->getKey(),
        'custom_attribute_id' => $site->getKey(),
        'json_value' => json_encode(['N / A']),
    ]);

    expect(peopleNamesMatching($this->user, ['custom_attributes' => ['site' => ['$has_any' => ['N / A']]]]))->toBe(['Ana'])
        ->and(peopleNamesMatching($this->user, ['custom_attributes' => ['site' => ['$has_none' => ['N / A']]]]))->toBe(['Bob']);
});

it('publishes only $ operators and the domain sub-field', function (): void {
    $keys = collect(CustomAttributeType::cases())
        ->flatMap(fn (CustomAttributeType $type): array => array_keys(CustomAttributeFilterSchema::operatorsForType($type->value)))
        ->unique()
        ->reject(fn (string $key): bool => str_starts_with($key, '$'))
        ->values()
        ->all();

    expect($keys)->toBe(['domain']);
});

it('asks for a country code on a national phone operand', function (): void {
    filterTestField($this->workspace, 'people', 'mobile', 'phone', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));

    RelaticleServer::actingAs($this->user)
        ->tool(ListPeopleTool::class, ['filter' => ['custom_attributes' => ['mobile' => ['$has_any' => ['415 555 0100']]]]])
        ->assertHasErrors(['mobile needs a country code']);
});

it('rejects an operand that holds a NUL or is not valid utf-8', function (string $type, array $conditions, string $message): void {
    filterTestField($this->workspace, 'people', 'contact', $type, new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));

    RelaticleServer::actingAs($this->user)
        ->tool(ListPeopleTool::class, ['filter' => ['custom_attributes' => ['contact' => $conditions]]])
        ->assertHasErrors([$message]);
})->with([
    'email with a NUL' => ['email', ['$has_any' => ["a\0@x.com"]], 'must be an array of strings'],
    'email with an invalid byte' => ['email', ['$has_none' => ["a\xFF@x.com"]], 'must be an array of strings'],
    'email domain with a NUL' => ['email', ['domain' => ['$in' => ["a\0b.com"]]], 'must be an array of strings'],
    'phone with a NUL' => ['phone', ['$has_any' => ["+1415\x005550100"]], 'must be an array of strings'],
    'link with a NUL' => ['link', ['$has_any' => ["acme\0.com"]], 'must be an array of strings'],
    'tag with a NUL' => ['tags-input', ['$has_any' => ["a\0b"]], 'must be an array of strings'],
    'text pattern with a NUL' => ['text', ['$contains' => "a\0b"], 'must be a non-empty string'],
    'text pattern with an invalid byte' => ['text', ['$contains' => "a\xFFb"], 'must be a non-empty string'],
]);

it('rejects an email, link or phone operand longer than 2048 characters', function (string $type, array $conditions): void {
    filterTestField($this->workspace, 'people', 'contact', $type, new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));

    RelaticleServer::actingAs($this->user)
        ->tool(ListPeopleTool::class, ['filter' => ['custom_attributes' => ['contact' => $conditions]]])
        ->assertHasErrors(['pass values of at most 2048 characters']);
})->with([
    'link $has_any' => ['link', ['$has_any' => [str_repeat('a', 2049)]]],
    'link domain $in' => ['link', ['domain' => ['$in' => [str_repeat('a', 2049)]]]],
    'link $has_any beside a short value' => ['link', ['$has_any' => ['acme.com', str_repeat('a', 2049)]]],
    'email $has_none' => ['email', ['$has_none' => [str_repeat('a', 2049)]]],
    'email domain $not_in' => ['email', ['domain' => ['$not_in' => [str_repeat('a', 2049)]]]],
    'phone $has_any' => ['phone', ['$has_any' => ['+'.str_repeat('1', 2048)]]],
]);

it('accepts an email, link or phone operand of exactly 2048 characters', function (string $type, array $conditions): void {
    filterTestField($this->workspace, 'people', 'contact', $type, new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana']);

    expect(peopleNamesMatching($this->user, ['custom_attributes' => ['contact' => $conditions]]))->toBe([]);
})->with([
    'link $has_any' => ['link', ['$has_any' => [str_repeat('a', 2048)]]],
    'link domain $in' => ['link', ['domain' => ['$in' => [str_repeat('a', 2048)]]]],
    'email $has_any' => ['email', ['$has_any' => [str_repeat('a', 2048)]]],
]);

it('treats array literal characters in a domain operand as plain text', function (): void {
    $emails = filterTestField($this->workspace, 'people', 'work_emails', 'email', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana'])->saveCustomAttributeValue($emails, ['ana@acme.com']);

    expect(peopleNamesMatching($this->user, ['custom_attributes' => ['work_emails' => ['domain' => ['$in' => ['a"},{"b', 'x\\y']]]]]))->toBe([]);
});

it('matches a link domain operand written with www or a trailing dot', function (string $operand): void {
    $site = filterTestField($this->workspace, 'people', 'site', 'link', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana'])->saveCustomAttributeValue($site, ['https://www.linkedin.com/in/ana']);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Bob'])->saveCustomAttributeValue($site, ['https://globex.com']);

    expect(peopleNamesMatching($this->user, ['custom_attributes' => ['site' => ['domain' => ['$in' => [$operand]]]]]))->toBe(['Ana'])
        ->and(peopleNamesMatching($this->user, ['custom_attributes' => ['site' => ['domain' => ['$not_in' => [$operand]]]]]))->toBe(['Bob']);
})->with(['www prefix' => ['www.linkedin.com'], 'repeated www' => ['WWW.www.linkedin.com'], 'trailing dot' => ['linkedin.com.']]);

it('keeps www as typed on an email domain operand', function (): void {
    $emails = filterTestField($this->workspace, 'people', 'work_emails', 'email', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana'])->saveCustomAttributeValue($emails, ['ana@www.acme.com']);

    expect(peopleNamesMatching($this->user, ['custom_attributes' => ['work_emails' => ['domain' => ['$in' => ['www.acme.com']]]]]))->toBe(['Ana'])
        ->and(peopleNamesMatching($this->user, ['custom_attributes' => ['work_emails' => ['domain' => ['$in' => ['acme.com']]]]]))->toBe([]);
});

it('matches a mixed-case non-ascii email against its own spelling', function (): void {
    $emails = filterTestField($this->workspace, 'people', 'work_emails', 'email', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana'])->saveCustomAttributeValue($emails, ['ΟΔΟΣ@x.gr']);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Bob'])->saveCustomAttributeValue($emails, ['bob@x.gr']);

    expect(peopleNamesMatching($this->user, ['custom_attributes' => ['work_emails' => ['$has_any' => ['ΟΔΟΣ@x.gr']]]]))->toBe(['Ana'])
        ->and(peopleNamesMatching($this->user, ['custom_attributes' => ['work_emails' => ['$has_none' => ['ΟΔΟΣ@x.gr']]]]))->toBe(['Bob']);
});

it('matches a domain operand that is a plausible host', function (string $host): void {
    $emails = filterTestField($this->workspace, 'people', 'work_emails', 'email', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana'])->saveCustomAttributeValue($emails, ["ana@{$host}"]);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Bob'])->saveCustomAttributeValue($emails, ['bob@globex.com']);

    expect(peopleNamesMatching($this->user, ['custom_attributes' => ['work_emails' => ['domain' => ['$in' => [$host]]]]]))->toBe(['Ana']);
})->with(['non-ascii' => ['münchen.de'], 'underscore label' => ['_dmarc.acme.com']]);

it('rejects a domain operand that carries a path, user or port', function (string $operand): void {
    filterTestField($this->workspace, 'people', 'work_emails', 'email', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));

    RelaticleServer::actingAs($this->user)
        ->tool(ListPeopleTool::class, ['filter' => ['custom_attributes' => ['work_emails' => ['domain' => ['$in' => [$operand]]]]]])
        ->assertHasErrors(['a list of domains']);
})->with(['path' => ['acme.com/team'], 'user' => ['ana@acme.com'], 'port' => ['acme.com:8080'], 'query' => ['acme.com?x=1'], 'fragment' => ['acme.com#top'], 'space' => ['acme .com'], 'control character' => ["a\x01b.com"]]);

it('does not match a link or phone that a second record holds instead', function (): void {
    $site = filterTestField($this->workspace, 'people', 'site', 'link', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    $phone = filterTestField($this->workspace, 'people', 'mobile', 'phone', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    $ana = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana']);
    $bob = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Bob']);
    $ana->saveCustomAttributeValue($site, ['https://acme.com/team']);
    $ana->saveCustomAttributeValue($phone, ['+1 415 555 0100']);
    $bob->saveCustomAttributeValue($site, ['https://globex.com/team']);
    $bob->saveCustomAttributeValue($phone, ['+1 415 555 0199']);

    expect(peopleNamesMatching($this->user, ['custom_attributes' => ['site' => ['$has_any' => ['ACME.com/team']]]]))->toBe(['Ana'])
        ->and(peopleNamesMatching($this->user, ['custom_attributes' => ['site' => ['$has_none' => ['acme.com/team']]]]))->toBe(['Bob'])
        ->and(peopleNamesMatching($this->user, ['custom_attributes' => ['mobile' => ['$has_any' => ['+14155550100']]]]))->toBe(['Ana'])
        ->and(peopleNamesMatching($this->user, ['custom_attributes' => ['mobile' => ['$has_none' => ['+1 415 555 0100']]]]))->toBe(['Bob']);
});

it('matches a phone extension only on the number that holds it', function (): void {
    $phone = filterTestField($this->workspace, 'people', 'mobile', 'phone', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana'])->saveCustomAttributeValue($phone, ['+1 415 555 0100 ext. 12']);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Bob'])->saveCustomAttributeValue($phone, ['+1 415 555 0100']);

    expect(peopleNamesMatching($this->user, ['custom_attributes' => ['mobile' => ['$has_any' => ['+14155550100;ext=12']]]]))->toBe(['Ana'])
        ->and(peopleNamesMatching($this->user, ['custom_attributes' => ['mobile' => ['$has_any' => ['+1 415 555 0100 ext 12']]]]))->toBe(['Ana'])
        ->and(peopleNamesMatching($this->user, ['custom_attributes' => ['mobile' => ['$has_any' => ['+1 415 555 0100']]]]))->toBe(['Bob']);
});

it('complements a domain condition under $not', function (): void {
    $emails = filterTestField($this->workspace, 'people', 'work_emails', 'email', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana'])->saveCustomAttributeValue($emails, ['ana@acme.com']);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Bob'])->saveCustomAttributeValue($emails, ['bob@globex.com']);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Cy']);

    expect(peopleNamesMatching($this->user, ['$not' => ['custom_attributes' => ['work_emails' => ['domain' => ['$in' => ['acme.com']]]]]]))->toBe(['Bob', 'Cy']);
});

it('filters a person by the domain of a field on their company', function (): void {
    $site = filterTestField($this->workspace, 'company', 'site', 'link', new CustomAttributeSettingsData(allow_multiple: true, max_values: 5));
    $acme = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme']);
    $globex = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Globex']);
    $acme->saveCustomAttributeValue($site, ['https://www.acme.com']);
    $globex->saveCustomAttributeValue($site, ['https://globex.com']);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana', 'company_id' => $acme->getKey()]);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Bob', 'company_id' => $globex->getKey()]);

    expect(peopleNamesMatching($this->user, ['company' => ['custom_attributes' => ['site' => ['domain' => ['$in' => ['acme.com']]]]]]))->toBe(['Ana']);
});

it('offers the domain sub-field only on email and link fields', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(ListPeopleTool::class, ['filter' => ['custom_attributes' => ['job_title' => ['domain' => ['$in' => ['x']]]]]])
        ->assertHasErrors(['job_title does not support domain.']);
});

it('publishes fields that share a sort order by id', function (): void {
    foreach (['7zzzzzzzzzzzzzzzzzzzzzzzzz' => 'tied_late', '00000000000000000000000001' => 'tied_early'] as $id => $code) {
        filterTestField($this->workspace, 'note', $code, 'text')->forceFill(['id' => $id])->save();
    }

    RelaticleServer::actingAs($this->user)
        ->tool(GetCrmSchemaTool::class, ['entity_type' => 'note'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('filterable_fields.custom_attributes', fn (Illuminate\Support\Collection $fields): bool => $fields->keys()->all() === ['tied_early', 'tied_late'])
            ->etc());
});

it('offers a domain field the list operators and no domain sub-field', function (): void {
    expect(array_keys(CustomAttributeFilterSchema::operatorsForType('domain')))->toBe(['$has_any', '$has_none', '$contains', '$starts_with', '$ends_with', '$is_empty']);
});

it('finds a company by any spelling of its domain', function (string $operand): void {
    $domains = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'company', 'domains');
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme']);
    $company->saveCustomAttributeValue($domains, ['acme.com']);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana', 'company_id' => $company->getKey()]);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Bob']);

    expect(peopleNamesMatching($this->user, ['company' => ['custom_attributes' => ['domains' => ['$has_any' => [$operand]]]]]))->toBe(['Ana']);
})->with([
    'bare host' => 'acme.com',
    'uppercase' => 'ACME.COM',
    'url with a path' => 'https://www.acme.com/about?x=1',
    'trailing slash' => 'acme.com/',
]);

it('rejects the domain sub-field on a domain field', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(ListPeopleTool::class, ['filter' => ['company' => ['custom_attributes' => ['domains' => ['domain' => ['$in' => ['acme.com']]]]]]])
        ->assertHasErrors(['domains does not support domain.']);
});
