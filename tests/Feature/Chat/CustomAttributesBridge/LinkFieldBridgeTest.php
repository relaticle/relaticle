<?php

declare(strict_types=1);

use App\Features\OnboardSeed;
use App\Models\ActivityLog\Activity;
use App\Models\Company;
use App\Models\CustomAttributeLink;
use App\Models\People;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Tools\Request;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Services\ProposalPlanService;
use Relaticle\Chat\Services\Tools\CustomAttributesDisplayFormatter;
use Relaticle\Chat\Services\Tools\CustomAttributesRequestValidator;
use Relaticle\Chat\Services\Tools\CustomAttributesSchemaDescriber;
use Relaticle\Chat\Support\PlanReference;
use Relaticle\Chat\Tools\Company\CreateCompanyTool;
use Relaticle\Chat\Tools\People\UpdatePersonTool;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Tests\Helpers\RecordFieldFixture;

mutates(CustomAttributesSchemaDescriber::class, CustomAttributesRequestValidator::class, CustomAttributesDisplayFormatter::class);

beforeEach(function (): void {
    Feature::define(OnboardSeed::class, false);

    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;

    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());
});

it('describes a one-way link field with its target, multiplicity and relationship', function (): void {
    RecordFieldFixture::record($this->workspace, 'people', 'company', 'vendors', RelationshipCardinality::ManyToMany);

    $description = resolve(CustomAttributesSchemaDescriber::class)->describe($this->workspace, 'people');

    expect($description)->toContain('vendors (links to company records, an array of record ids')
        ->and($description)->toContain('relationship "people_vendors", many_to_many')
        ->and($description)->toContain('$ref:<pending_action_id>');
});

it('describes a paired relationship field with its far field and the replace contract', function (): void {
    RecordFieldFixture::paired($this->workspace, 'people', 'company', 'employer', 'staff', RelationshipCardinality::OneToOne);

    $description = resolve(CustomAttributesSchemaDescriber::class)->describe($this->workspace, 'people');

    expect($description)->toContain('employer (links to one company record, an array holding at most one record id')
        ->and($description)->toContain('the same link reads back on the company as "Staff"')
        ->and($description)->toContain('relationship "people_employer", one_to_one')
        ->and($description)->toContain('{"ids": ["<id>"], "replace": true}');
});

it('accepts a plain id list and the replace map for a link field', function (): void {
    RecordFieldFixture::record($this->workspace, 'people', 'company', 'vendors', RelationshipCardinality::ManyToMany);
    $company = Company::factory()->for($this->workspace)->create();

    $list = resolve(CustomAttributesRequestValidator::class)
        ->validate($this->user, 'people', ['vendors' => [(string) $company->getKey()]]);

    $map = resolve(CustomAttributesRequestValidator::class)
        ->validate($this->user, 'people', ['vendors' => ['ids' => [(string) $company->getKey()], 'replace' => true]]);

    expect($list->error)->toBeNull()
        ->and($list->cleanFields)->toBe(['vendors' => [(string) $company->getKey()]])
        ->and($map->error)->toBeNull()
        ->and($map->cleanFields)->toBe(['vendors' => ['ids' => [(string) $company->getKey()], 'replace' => true]]);
});

it('rejects a link target that belongs to another workspace', function (): void {
    RecordFieldFixture::record($this->workspace, 'people', 'company', 'vendors', RelationshipCardinality::ManyToMany);

    $foreign = Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create();

    $result = resolve(CustomAttributesRequestValidator::class)
        ->validate($this->user, 'people', ['vendors' => [(string) $foreign->getKey()]]);

    expect($result->error)->toContain('do not belong to this workspace')
        ->and($result->cleanFields)->toBe([]);
});

it('names the record already holding a single-side target when cardinality rejects the write', function (): void {
    RecordFieldFixture::paired($this->workspace, 'people', 'company', 'employer', 'staff', RelationshipCardinality::OneToOne);

    $company = Company::factory()->for($this->workspace)->create(['name' => 'Acme Robotics']);
    $held = People::factory()->for($this->workspace)->create(['name' => 'Alice Doe']);
    $held->update(['custom_attributes' => ['employer' => [$company->getKey()]]]);

    $result = resolve(CustomAttributesRequestValidator::class)
        ->validate($this->user, 'people', ['employer' => [(string) $company->getKey()]]);

    expect($result->error)->toContain('custom_attributes validation failed')
        ->and($result->error)->toContain('Alice Doe');
});

it('rejects a step reference that points at the wrong entity', function (): void {
    RecordFieldFixture::record($this->workspace, 'people', 'company', 'vendors', RelationshipCardinality::ManyToMany);

    DB::table('agent_conversations')->insert([
        'id' => '019df800-4444-7000-8000-000000000101',
        'participant_type' => 'user',
        'participant_id' => (string) $this->user->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'title' => '',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $step = PendingAction::query()->create([
        'workspace_id' => $this->workspace->getKey(),
        'user_id' => $this->user->getKey(),
        'conversation_id' => '019df800-4444-7000-8000-000000000101',
        'turn_id' => 'turn-1',
        'action_class' => 'App\\Actions\\People\\CreatePeople',
        'operation' => 'create',
        'entity_type' => 'people',
        'action_data' => ['name' => 'Jane'],
        'display_data' => ['title' => 'Create Person'],
        'status' => PendingActionStatus::Pending,
        'expires_at' => now()->addMinutes(15),
    ]);

    $result = resolve(CustomAttributesRequestValidator::class)->validate(
        $this->user,
        'people',
        ['vendors' => [PlanReference::to((string) $step->getKey())]],
        conversationId: '019df800-4444-7000-8000-000000000101',
        turnId: 'turn-1',
    );

    expect($result->error)->toContain('points at a people proposal');
});

it('renders linked records as named chips with an old and new set', function (): void {
    $field = RecordFieldFixture::record($this->workspace, 'people', 'company', 'vendors', RelationshipCardinality::ManyToMany);

    $person = People::factory()->for($this->workspace)->create();
    $old = Company::factory()->for($this->workspace)->create(['name' => 'Old Supplier']);
    $new = Company::factory()->for($this->workspace)->create(['name' => 'Acme Robotics']);

    $person->update(['custom_attributes' => [$field->code => [$old->getKey()]]]);

    $rows = resolve(CustomAttributesDisplayFormatter::class)->format(
        $this->user,
        'people',
        ['vendors' => [(string) $new->getKey()]],
        $person->fresh(),
    );

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['type'])->toBe('badges')
        ->and($rows[0]['values'])->toBe(['Acme Robotics'])
        ->and($rows[0]['old'])->toBe('Old Supplier')
        ->and($rows[0]['new'])->toBe('Acme Robotics');
});

it('links a record through the update tool and its approval', function (): void {
    RecordFieldFixture::record($this->workspace, 'people', 'company', 'vendors', RelationshipCardinality::ManyToMany);

    $person = People::factory()->for($this->workspace)->create(['name' => 'Alice Doe']);
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Acme Robotics']);

    $tool = new UpdatePersonTool;
    $tool->handle(new Request([
        'records' => [[
            'id' => (string) $person->getKey(),
            'custom_attributes' => ['vendors' => [(string) $company->getKey()]],
        ]],
    ]));

    $pending = PendingAction::query()->latest('id')->firstOrFail();

    $row = $pending->display_data['fields'][0];

    expect($row['label'])->toBe('Vendors')
        ->and($row['code'])->toBe('vendors')
        ->and($row['type'])->toBe('badges')
        ->and($row['values'])->toBe(['Acme Robotics'])
        ->and($row['old'])->toBeNull();

    resolve(PendingActionService::class)->approve($pending, $this->user);

    $link = CustomAttributeLink::query()->sole();
    $sources = Activity::query()->where('event', 'custom_attribute_changes')->get()
        ->map(fn (Activity $row): ?string => $row->properties[Activity::SOURCE_PROPERTY] ?? null);

    expect($link->from_entity_id)->toBe($person->getKey())
        ->and($link->to_entity_id)->toBe($company->getKey())
        ->and($sources->all())->toBe(['chat', 'chat']);
});

it('links a person to a company proposed in the same turn, and approves both', function (): void {
    $field = RecordFieldFixture::record($this->workspace, 'people', 'company', 'vendors', RelationshipCardinality::ManyToMany);
    $person = People::factory()->for($this->workspace)->create(['name' => 'Alice Doe']);

    $conversationId = '019dfa11-6666-7000-8000-000000000001';
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $this->user->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'title' => '',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $turnId = '01TURNBBBBBBBBBBBBBBBBBBBB';

    $create = new CreateCompanyTool;
    $create->setConversationId($conversationId);
    $create->setTurnId($turnId);
    $create->handle(new Request(['records' => [['name' => 'Acme Robotics']]]));

    $companyStep = PendingAction::query()->where('entity_type', 'company')->latest('id')->firstOrFail();

    $update = new UpdatePersonTool;
    $update->setConversationId($conversationId);
    $update->setTurnId($turnId);
    $update->handle(new Request([
        'records' => [[
            'id' => (string) $person->getKey(),
            'custom_attributes' => [$field->code => [PlanReference::to((string) $companyStep->getKey())]],
        ]],
    ]));

    $personStep = PendingAction::query()->where('entity_type', 'people')->latest('id')->firstOrFail();

    expect($personStep->display_data['fields'][0]['values'])->toBe(['Acme Robotics (step 1)']);

    $result = resolve(ProposalPlanService::class)->approveAll($companyStep, $this->user);

    $company = Company::query()->where('name', 'Acme Robotics')->sole();
    $link = CustomAttributeLink::query()->sole();

    expect($result['failed'])->toBeNull()
        ->and($result['approved'])->toHaveCount(2)
        ->and($link->from_entity_id)->toBe($person->getKey())
        ->and($link->to_entity_id)->toBe($company->getKey());
});

it('keeps the replace confirmation when a link value also references a step of the same turn', function (): void {
    $field = RecordFieldFixture::record($this->workspace, 'people', 'company', 'vendors', RelationshipCardinality::OneToMany);

    $holder = People::factory()->for($this->workspace)->create(['name' => 'Bob Holder']);
    $person = People::factory()->for($this->workspace)->create(['name' => 'Alice Doe']);
    $held = Company::factory()->for($this->workspace)->create(['name' => 'Held Supplier']);
    $holder->update(['custom_attributes' => [$field->code => [$held->getKey()]]]);

    $conversationId = '019dfa11-6666-7000-8000-000000000002';
    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $this->user->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'title' => '',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $turnId = '01TURNCCCCCCCCCCCCCCCCCCCC';

    $create = new CreateCompanyTool;
    $create->setConversationId($conversationId);
    $create->setTurnId($turnId);
    $create->handle(new Request(['records' => [['name' => 'Acme Robotics']]]));

    $companyStep = PendingAction::query()->where('entity_type', 'company')->latest('id')->firstOrFail();

    $update = new UpdatePersonTool;
    $update->setConversationId($conversationId);
    $update->setTurnId($turnId);
    $result = json_decode($update->handle(new Request([
        'records' => [[
            'id' => (string) $person->getKey(),
            'custom_attributes' => [$field->code => [
                'ids' => [(string) $held->getKey(), PlanReference::to((string) $companyStep->getKey())],
                'replace' => true,
            ]],
        ]],
    ])), true);

    expect($result['error'] ?? null)->toBeNull();

    $approval = resolve(ProposalPlanService::class)->approveAll($companyStep, $this->user);

    $acme = Company::query()->where('name', 'Acme Robotics')->sole();

    expect($approval['failed'])->toBeNull()
        ->and(CustomAttributeLink::query()->whereNull('active_until')->where('from_entity_id', $person->getKey())->pluck('to_entity_id')->all())
        ->toEqualCanonicalizing([$held->getKey(), $acme->getKey()])
        ->and(CustomAttributeLink::query()->whereNull('active_until')->where('from_entity_id', $holder->getKey())->exists())->toBeFalse();
});
