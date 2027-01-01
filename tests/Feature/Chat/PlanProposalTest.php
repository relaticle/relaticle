<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\Locales;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Services\PlanReferenceResolver;
use Relaticle\Chat\Services\ProposalDockView;
use Relaticle\Chat\Services\ProposalPlanService;
use Relaticle\Chat\Services\Tools\PlanReferenceValidator;
use Relaticle\Chat\Support\PlanReference;
use Relaticle\Chat\Tools\Company\CreateCompanyTool;
use Relaticle\Chat\Tools\CustomAttribute\CreateCustomAttributeTool;
use Relaticle\Chat\Tools\CustomAttribute\DeleteCustomAttributeTool;
use Relaticle\Chat\Tools\CustomAttribute\SetCustomAttributeOptionsTool;
use Relaticle\Chat\Tools\CustomAttribute\UpdateCustomAttributeTool;
use Relaticle\Chat\Tools\People\CreatePersonTool;
use Relaticle\Chat\Tools\Task\CreateTaskTool;
use Relaticle\EmailIntegration\Actions\SendAssistantEmail;

mutates(
    ProposalPlanService::class,
    PlanReferenceValidator::class,
    PlanReferenceResolver::class,
    PlanReference::class,
    ProposalDockView::class,
);

beforeEach(function (): void {
    Bus::fake();

    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($this->user);
    Auth::guard('web')->setUser($this->user);

    $this->convId = '019dfa00-5555-7000-8000-000000000001';
    DB::table('agent_conversations')->insert([
        'id' => $this->convId,
        'participant_type' => 'user',
        'participant_id' => (string) $this->user->getKey(),
        'workspace_id' => $this->user->currentWorkspace->getKey(),
        'title' => '',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->turnId = '01TURNAAAAAAAAAAAAAAAAAAAA';

    $this->tool = function (string $class, ?string $turnId = null) {
        $tool = resolve($class);
        $tool->setConversationId($this->convId);
        $tool->setTurnId($turnId ?? $this->turnId);

        return $tool;
    };

    $this->proposalFor = fn (string $entityType): PendingAction => PendingAction::query()
        ->where('conversation_id', $this->convId)
        ->where('entity_type', $entityType)
        ->latest('id')
        ->firstOrFail();
});

it('groups the writes of one turn into a single plan and links them by reference', function (): void {
    ($this->tool)(CreateCompanyTool::class)->handle(new Request([
        'records' => [['name' => 'Acme Robotics', 'domains' => ['acmerobotics.io']]],
    ]));

    $company = ($this->proposalFor)('company');

    ($this->tool)(CreatePersonTool::class)->handle(new Request([
        'records' => [['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $company->getKey())]],
    ]));

    $person = ($this->proposalFor)('people');
    $plan = resolve(ProposalPlanService::class);

    expect($plan->steps($company))->toHaveCount(2)
        ->and($plan->isPlan($person))->toBeTrue()
        ->and($plan->dependencyIds($person))->toBe([(string) $company->getKey()])
        ->and($plan->unmetDependencies($person, $plan->steps($person)))->toHaveCount(1);
});

it('shows the referenced record on the card instead of dropping the row', function (): void {
    ($this->tool)(CreateCompanyTool::class)->handle(new Request([
        'records' => [['name' => 'Acme Robotics']],
    ]));

    $company = ($this->proposalFor)('company');

    ($this->tool)(CreatePersonTool::class)->handle(new Request([
        'records' => [['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $company->getKey())]],
    ]));

    $fields = collect(($this->proposalFor)('people')->display_data['fields'] ?? []);

    expect($fields->firstWhere('label', 'Company')['value'] ?? null)->toBe('Acme Robotics (step 1)');
});

it('approves the whole plan in order and resolves references to real ids', function (): void {
    ($this->tool)(CreateCompanyTool::class)->handle(new Request([
        'records' => [['name' => 'Acme Robotics']],
    ]));

    $company = ($this->proposalFor)('company');

    ($this->tool)(CreatePersonTool::class)->handle(new Request([
        'records' => [['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $company->getKey())]],
    ]));

    $person = ($this->proposalFor)('people');

    ($this->tool)(CreateTaskTool::class)->handle(new Request([
        'records' => [['title' => 'Call Jane', 'people_ids' => [PlanReference::to((string) $person->getKey())]]],
    ]));

    $result = resolve(ProposalPlanService::class)->approveAll($company, $this->user);

    expect($result['approved'])->toHaveCount(3)
        ->and($result['failed'])->toBeNull();

    $createdCompany = Company::query()->where('name', 'Acme Robotics')->firstOrFail();
    $createdPerson = People::query()->where('name', 'Jane Doe')->firstOrFail();

    expect((string) $createdPerson->company_id)->toBe((string) $createdCompany->getKey())
        ->and($createdPerson->tasks()->pluck('tasks.title')->all())->toContain('Call Jane');
});

it('cancels the steps that depended on a rejected one', function (): void {
    ($this->tool)(CreateCompanyTool::class)->handle(new Request([
        'records' => [['name' => 'Acme Robotics']],
    ]));

    $company = ($this->proposalFor)('company');

    ($this->tool)(CreatePersonTool::class)->handle(new Request([
        'records' => [['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $company->getKey())]],
    ]));

    $person = ($this->proposalFor)('people');

    ($this->tool)(CreateTaskTool::class)->handle(new Request([
        'records' => [['title' => 'Call Jane', 'people_ids' => [PlanReference::to((string) $person->getKey())]]],
    ]));

    $cancelled = resolve(ProposalPlanService::class)->reject($company, $this->user);

    expect($cancelled)->toHaveCount(2)
        ->and($company->refresh()->status)->toBe(PendingActionStatus::Rejected)
        ->and($person->refresh()->status)->toBe(PendingActionStatus::Rejected)
        ->and($person->result_data['cancelled_by'] ?? null)->toBe((string) $company->getKey())
        ->and(Company::query()->count())->toBe(0)
        ->and(People::query()->count())->toBe(0);
});

it('refuses to approve a step whose reference was never approved', function (): void {
    ($this->tool)(CreateCompanyTool::class)->handle(new Request([
        'records' => [['name' => 'Acme Robotics']],
    ]));

    $company = ($this->proposalFor)('company');

    ($this->tool)(CreatePersonTool::class)->handle(new Request([
        'records' => [['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $company->getKey())]],
    ]));

    $person = ($this->proposalFor)('people');

    resolve(PendingActionService::class)->reject($company, $this->user);

    expect(fn () => resolve(PendingActionService::class)->approve($person->refresh(), $this->user))
        ->toThrow(RuntimeException::class);

    expect(People::query()->count())->toBe(0);
});

it('reports the failing step and keeps the steps already committed', function (): void {
    ($this->tool)(CreateCompanyTool::class)->handle(new Request([
        'records' => [['name' => 'Acme Robotics']],
    ]));

    $company = ($this->proposalFor)('company');

    ($this->tool)(CreatePersonTool::class)->handle(new Request([
        'records' => [['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $company->getKey())]],
    ]));

    // The second step's dependency vanishes between proposal and approval.
    $person = ($this->proposalFor)('people');
    $person->update(['action_data' => [...$person->action_data, 'company_id' => PlanReference::to('01MISSINGMISSINGMISSINGMI')]]);

    $result = resolve(ProposalPlanService::class)->approveAll($company, $this->user);

    expect($result['approved'])->toHaveCount(1)
        ->and($result['failed']['step']->getKey() ?? null)->toBe($person->getKey())
        ->and(Company::query()->where('name', 'Acme Robotics')->exists())->toBeTrue()
        ->and(People::query()->count())->toBe(0);
});

it('names the failing step and leaves a send pending', function (): void {
    ($this->tool)(CreateCompanyTool::class)->handle(new Request([
        'records' => [['name' => 'Acme Robotics']],
    ]));

    $company = ($this->proposalFor)('company');

    $send = PendingAction::query()->create([
        'workspace_id' => $this->user->currentWorkspace->getKey(),
        'user_id' => $this->user->getKey(),
        'conversation_id' => $this->convId,
        'turn_id' => $this->turnId,
        'action_class' => SendAssistantEmail::class,
        'operation' => PendingActionOperation::Create,
        'entity_type' => 'emails',
        'action_data' => ['subject' => 'Q4 lanes'],
        'display_data' => ['title' => 'Send Email', 'summary' => 'Send email: Q4 lanes', 'fields' => []],
        'status' => PendingActionStatus::Pending,
        'expires_at' => now()->addMinutes(15),
    ]);

    ($this->tool)(CreatePersonTool::class)->handle(new Request([
        'records' => [['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $company->getKey())]],
    ]));

    $person = ($this->proposalFor)('people');
    $person->update(['action_data' => [...$person->action_data, 'company_id' => PlanReference::to('01MISSINGMISSINGMISSINGMI')]]);

    $result = resolve(ProposalPlanService::class)->approveAll($company, $this->user);

    expect(array_map(fn (PendingAction $step): string => (string) $step->getKey(), $result['approved']))->toBe([(string) $company->getKey()])
        ->and($result['failed']['step']->getKey() ?? null)->toBe($person->getKey())
        ->and($send->fresh()->status)->toBe(PendingActionStatus::Pending);
});

it('treats a lone proposal as a plan of one', function (): void {
    ($this->tool)(CreateCompanyTool::class)->handle(new Request([
        'records' => [['name' => 'Solo Corp']],
    ]));

    $company = ($this->proposalFor)('company');
    $plan = resolve(ProposalPlanService::class);

    expect($plan->isPlan($company))->toBeFalse()
        ->and($plan->steps($company))->toHaveCount(1)
        ->and($plan->unmetDependencies($company, $plan->steps($company)))->toBe([]);

    $result = $plan->approveAll($company, $this->user);

    expect($result['approved'])->toHaveCount(1)
        ->and(Company::query()->where('name', 'Solo Corp')->exists())->toBeTrue();
});

it('saves the assignees of a batch task proposal approved from the card', function (): void {
    $member = User::factory()->create();
    $this->user->currentWorkspace->users()->attach($member, ['role' => 'member']);

    ($this->tool)(CreateTaskTool::class)->handle(new Request([
        'records' => [
            ['title' => 'Draft the brief'],
            ['title' => 'Send the contract', 'assignee_ids' => [(string) $member->getKey()]],
        ],
    ]));

    $proposal = ($this->proposalFor)('task');

    $state = $this->postJson(route('chat.proposals'), ['act' => 'show', 'id' => $proposal->getKey()])->assertOk()->json('state');
    $this->postJson(route('chat.proposals'), ['act' => 'approveAll', 'state' => $state])->assertOk()->assertJsonPath('errors', []);

    $first = Task::query()->where('title', 'Draft the brief')->firstOrFail();
    $second = Task::query()->where('title', 'Send the contract')->firstOrFail();

    expect($first->assignees)->toHaveCount(0)
        ->and($second->assignees->modelKeys())->toBe([$member->getKey()]);
});

it('approves a German plan with an owner and a linked person from the card', function (): void {
    $this->user->forceFill(['locale' => 'de'])->save();
    Locales::apply('de');

    ($this->tool)(CreateCompanyTool::class)->handle(new Request([
        'records' => [['name' => 'Nordwind GmbH', 'account_owner_id' => (string) $this->user->getKey()]],
    ]));
    $company = ($this->proposalFor)('company');
    ($this->tool)(CreatePersonTool::class)->handle(new Request([
        'records' => [['name' => 'Anna Weber', 'company_id' => PlanReference::to((string) $company->getKey())]],
    ]));

    $shown = $this->postJson(route('chat.proposals'), ['act' => 'show', 'id' => $company->getKey()])->assertOk();

    expect(array_column($shown->json('card.steps.0.line.pairs'), 'label'))->toContain('Verantwortlicher');

    $this->postJson(route('chat.proposals'), ['act' => 'approveAll', 'state' => $shown->json('state')])->assertOk()->assertJsonPath('errors', []);

    $created = Company::query()->where('name', 'Nordwind GmbH')->firstOrFail();

    expect($created->account_owner_id)->toBe($this->user->getKey())
        ->and(People::query()->where('name', 'Anna Weber')->firstOrFail()->company_id)->toBe($created->getKey());
});

describe('reference validation', function (): void {
    it('rejects a reference to a proposal from another turn', function (): void {
        ($this->tool)(CreateCompanyTool::class, '01OTHERTURNAAAAAAAAAAAAAAA')->handle(new Request([
            'records' => [['name' => 'Acme Robotics']],
        ]));

        $company = ($this->proposalFor)('company');

        $result = ($this->tool)(CreatePersonTool::class)->handle(new Request([
            'records' => [['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $company->getKey())]],
        ]));

        expect($result)->toContain('Unknown step reference')
            ->and(PendingAction::query()->where('entity_type', 'people')->count())->toBe(0);
    });

    it('rejects a reference to the wrong entity type', function (): void {
        ($this->tool)(CreatePersonTool::class)->handle(new Request([
            'records' => [['name' => 'Jane Doe']],
        ]));

        $person = ($this->proposalFor)('people');

        $result = ($this->tool)(CreatePersonTool::class)->handle(new Request([
            'records' => [['name' => 'John Roe', 'company_id' => PlanReference::to((string) $person->getKey())]],
        ]));

        expect($result)->toContain('but a Company is required here');
    });

    it('rejects a bare reference to a multi-record proposal', function (): void {
        ($this->tool)(CreateCompanyTool::class)->handle(new Request([
            'records' => [['name' => 'Acme Robotics'], ['name' => 'Globex']],
        ]));

        $companies = ($this->proposalFor)('company');

        $result = ($this->tool)(CreatePersonTool::class)->handle(new Request([
            'records' => [['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $companies->getKey())]],
        ]));

        expect($result)->toContain('ambiguous');
    });

    it('resolves a reference to one record inside a batched proposal', function (): void {
        ($this->tool)(CreateCompanyTool::class)->handle(new Request([
            'records' => [['name' => 'Acme Robotics'], ['name' => 'Globex']],
        ]));

        $companies = ($this->proposalFor)('company');

        $result = ($this->tool)(CreatePersonTool::class)->handle(new Request([
            'records' => [['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $companies->getKey(), 1)]],
        ]));

        expect($result)->not->toContain('ambiguous')
            ->and($result)->not->toContain('error');
    });

    it('rejects an indexed reference outside the batch bounds', function (): void {
        ($this->tool)(CreateCompanyTool::class)->handle(new Request([
            'records' => [['name' => 'Acme Robotics'], ['name' => 'Globex']],
        ]));

        $companies = ($this->proposalFor)('company');

        $result = ($this->tool)(CreatePersonTool::class)->handle(new Request([
            'records' => [['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $companies->getKey(), 7)]],
        ]));

        expect($result)->toContain('only has 2 records');
    });

    it('resolves an indexed reference to the real id once every batch item is decided', function (): void {
        ($this->tool)(CreateCompanyTool::class)->handle(new Request([
            'records' => [['name' => 'Acme Robotics'], ['name' => 'Globex']],
        ]));

        $companies = ($this->proposalFor)('company');

        // Proposed before either batch item is decided: an indexed reference only
        // needs the record it points at, not the whole plan resolved in order.
        ($this->tool)(CreatePersonTool::class)->handle(new Request([
            'records' => [['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $companies->getKey(), 1)]],
        ]));

        $person = ($this->proposalFor)('people');

        // The batch action only finalizes to Approved once every item is decided,
        // so index 0 is rejected here rather than left pending. Rejecting it also
        // proves the resolver reads items[1]['id'] specifically, not ids[1]: with
        // index 0 rejected, ids holds only Globex's id at position 0.
        resolve(PendingActionService::class)->rejectItem($companies->refresh(), $this->user, 0);
        resolve(PendingActionService::class)->approveItem($companies->refresh(), $this->user, 1);

        resolve(PendingActionService::class)->approve($person->refresh(), $this->user);

        $globex = Company::query()->where('name', 'Globex')->firstOrFail();
        $createdPerson = People::query()->where('name', 'Jane Doe')->firstOrFail();

        expect((string) $createdPerson->company_id)->toBe((string) $globex->getKey())
            ->and((string) $createdPerson->company_id)->toBe((string) $companies->refresh()->result_data['items'][1]['id']);
    });

    it('shows the referenced batch record on the card instead of dropping the row', function (): void {
        ($this->tool)(CreateCompanyTool::class)->handle(new Request([
            'records' => [['name' => 'Acme Robotics'], ['name' => 'Globex']],
        ]));

        $companies = ($this->proposalFor)('company');

        ($this->tool)(CreatePersonTool::class)->handle(new Request([
            'records' => [['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $companies->getKey(), 1)]],
        ]));

        $fields = collect(($this->proposalFor)('people')->display_data['fields'] ?? []);

        expect($fields->firstWhere('label', 'Company')['value'] ?? null)->toBe('Globex (step 1)');
    });

    it('counts an indexed reference as an unmet dependency until its batch is approved', function (): void {
        ($this->tool)(CreateCompanyTool::class)->handle(new Request([
            'records' => [['name' => 'Acme Robotics'], ['name' => 'Globex']],
        ]));

        $companies = ($this->proposalFor)('company');

        ($this->tool)(CreatePersonTool::class)->handle(new Request([
            'records' => [['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $companies->getKey(), 1)]],
        ]));

        $person = ($this->proposalFor)('people');
        $plan = resolve(ProposalPlanService::class);

        expect($plan->dependencyIds($person))->toBe([(string) $companies->getKey()])
            ->and($plan->unmetDependencies($person, $plan->steps($person)))->toHaveCount(1);
    });

    it('counts two references into the same batch as one dependency', function (): void {
        ($this->tool)(CreateCompanyTool::class)->handle(new Request([
            'records' => [['name' => 'Acme Robotics'], ['name' => 'Globex']],
        ]));

        $companies = ($this->proposalFor)('company');

        ($this->tool)(CreatePersonTool::class)->handle(new Request([
            'records' => [
                ['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $companies->getKey(), 0)],
                ['name' => 'John Roe', 'company_id' => PlanReference::to((string) $companies->getKey(), 1)],
            ],
        ]));

        $person = ($this->proposalFor)('people');
        $plan = resolve(ProposalPlanService::class);

        expect($plan->dependencyIds($person))->toBe([(string) $companies->getKey()])
            ->and($plan->unmetDependencies($person, $plan->steps($person)))->toHaveCount(1);
    });

    it('cancels the step that referenced a rejected batch', function (): void {
        ($this->tool)(CreateCompanyTool::class)->handle(new Request([
            'records' => [['name' => 'Acme Robotics'], ['name' => 'Globex']],
        ]));

        $companies = ($this->proposalFor)('company');

        ($this->tool)(CreatePersonTool::class)->handle(new Request([
            'records' => [['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $companies->getKey(), 1)]],
        ]));

        $person = ($this->proposalFor)('people');

        $cancelled = resolve(ProposalPlanService::class)->reject($companies, $this->user);

        expect($cancelled)->toHaveCount(1)
            ->and($person->refresh()->status)->toBe(PendingActionStatus::Rejected)
            ->and($person->result_data['cancelled_by'] ?? null)->toBe((string) $companies->getKey());
    });

    it('links a step to one the user approved while the turn was still running', function (): void {
        ($this->tool)(CreateCompanyTool::class)->handle(new Request([
            'records' => [['name' => 'Acme Robotics']],
        ]));

        $company = ($this->proposalFor)('company');
        resolve(PendingActionService::class)->approve($company, $this->user);

        $result = json_decode(($this->tool)(CreatePersonTool::class)->handle(new Request([
            'records' => [['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $company->getKey())]],
        ])), true);

        $person = ($this->proposalFor)('people');

        $state = $this->postJson(route('chat.proposals'), ['act' => 'show', 'id' => $person->getKey()])->assertOk()->json('state');
        $this->postJson(route('chat.proposals'), ['act' => 'approveAll', 'state' => $state])->assertOk()->assertJsonPath('errors', []);

        expect($result['type'] ?? null)->toBe('pending_action')
            ->and(collect($person->display_data['fields'])->firstWhere('label', 'Company')['value'])->toBe('Acme Robotics (step 1)')
            ->and(People::query()->where('name', 'Jane Doe')->sole()->company->name)->toBe('Acme Robotics');
    });

    it('links a step to one record of a batch the user already approved', function (): void {
        ($this->tool)(CreateCompanyTool::class)->handle(new Request([
            'records' => [['name' => 'Acme Robotics'], ['name' => 'Globex']],
        ]));

        $companies = ($this->proposalFor)('company');
        resolve(ProposalPlanService::class)->approveAll($companies, $this->user);

        ($this->tool)(CreatePersonTool::class)->handle(new Request([
            'records' => [['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $companies->getKey(), 1)]],
        ]));

        $state = $this->postJson(route('chat.proposals'), ['act' => 'show', 'id' => ($this->proposalFor)('people')->getKey()])->assertOk()->json('state');
        $this->postJson(route('chat.proposals'), ['act' => 'approveAll', 'state' => $state])->assertOk()->assertJsonPath('errors', []);

        expect(People::query()->where('name', 'Jane Doe')->sole()->company->name)->toBe('Globex');
    });

    it('refuses a reference to a rejected step', function (): void {
        ($this->tool)(CreateCompanyTool::class)->handle(new Request([
            'records' => [['name' => 'Acme Robotics']],
        ]));

        $company = ($this->proposalFor)('company');
        resolve(PendingActionService::class)->reject($company, $this->user);

        $result = ($this->tool)(CreatePersonTool::class)->handle(new Request([
            'records' => [['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $company->getKey())]],
        ]));

        expect($result)->toContain('already rejected')
            ->and(PendingAction::query()->where('entity_type', 'people')->exists())->toBeFalse();
    });

    it('refuses a reference to a row the user left out of an approved batch', function (): void {
        ($this->tool)(CreateCompanyTool::class)->handle(new Request([
            'records' => [['name' => 'Acme Robotics'], ['name' => 'Globex']],
        ]));

        $companies = ($this->proposalFor)('company');
        resolve(PendingActionService::class)->approveItem($companies, $this->user, 0);
        resolve(PendingActionService::class)->rejectItem($companies->refresh(), $this->user, 1);

        $result = ($this->tool)(CreatePersonTool::class)->handle(new Request([
            'records' => [['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $companies->getKey(), 1)]],
        ]));

        expect($companies->refresh()->status)->toBe(PendingActionStatus::Approved)
            ->and($result)->toContain('did not create that record')
            ->and(PendingAction::query()->where('entity_type', 'people')->exists())->toBeFalse();
    });

    it('rejects an invented reference', function (): void {
        $result = ($this->tool)(CreatePersonTool::class)->handle(new Request([
            'records' => [['name' => 'Jane Doe', 'company_id' => '$ref:01NOPENOPENOPENOPENOPENOPE']],
        ]));

        expect($result)->toContain('Unknown step reference');
    });

    it('stops chaining past the step limit', function (): void {
        config()->set('chat.max_plan_steps', 2);

        ($this->tool)(CreateCompanyTool::class)->handle(new Request(['records' => [['name' => 'One']]]));
        ($this->tool)(CreateCompanyTool::class)->handle(new Request(['records' => [['name' => 'Two']]]));

        $result = ($this->tool)(CreateCompanyTool::class)->handle(new Request(['records' => [['name' => 'Three']]]));

        expect($result)->toContain('maximum for one approval')
            ->and(PendingAction::query()->where('entity_type', 'company')->count())->toBe(2);
    });

    it('stops a custom attribute tool chaining past the step limit', function (string $toolClass): void {
        config()->set('chat.max_plan_steps', 1);

        ($this->tool)(CreateCompanyTool::class)->handle(new Request(['records' => [['name' => 'One']]]));

        $result = ($this->tool)($toolClass)->handle(new Request([
            'records' => [['entity_type' => 'company', 'name' => 'Tier', 'type' => 'text']],
        ]));

        expect($result)->toContain('maximum for one approval')
            ->and(PendingAction::query()->count())->toBe(1);
    })->with([
        CreateCustomAttributeTool::class,
        UpdateCustomAttributeTool::class,
        DeleteCustomAttributeTool::class,
        SetCustomAttributeOptionsTool::class,
    ]);
});

it('does not surface driver detail when a plan step hits a database error', function (): void {
    ($this->tool)(CreateCompanyTool::class)->handle(new Request([
        'records' => [['name' => 'Acme Robotics']],
    ]));

    $step = ($this->proposalFor)('company');

    // A real driver error, not a stubbed one: companies.name is varchar(255), so
    // this insert fails inside the approval transaction with SQLSTATE 22001 and a
    // message carrying the SQL, the bound value and the connection name.
    $secret = str_repeat('SecretCorp', 40);
    $step->update(['action_data' => [...$step->action_data, 'name' => $secret]]);

    $result = resolve(ProposalPlanService::class)->approveAll($step->fresh(), $this->user);

    expect($result['failed'])->not->toBeNull()
        ->and($result['failed']['message'])->not->toContain('insert into')
        ->and($result['failed']['message'])->not->toContain($secret)
        ->and($result['failed']['message'])->not->toContain('SQLSTATE')
        ->and($result['failed']['message'])->not->toContain('pgsql');
});

it('shows a plan without re-reading the plan or the custom attributes once per step', function (): void {
    ($this->tool)(CreateCompanyTool::class)->handle(new Request([
        'records' => [['name' => 'Acme Robotics']],
    ]));
    $company = ($this->proposalFor)('company');
    $addPerson = fn (string $name): mixed => ($this->tool)(CreatePersonTool::class)->handle(new Request([
        'records' => [['name' => $name, 'company_id' => PlanReference::to((string) $company->getKey())]],
    ]));
    $readsOfOneCard = function (int $steps) use ($company): array {
        $state = $this->postJson(route('chat.proposals'), ['act' => 'show', 'id' => $company->getKey()])->assertOk()->json('state');

        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->postJson(route('chat.proposals'), ['act' => 'toggleField', 'code' => 'unknown', 'state' => $state])->assertOk()->assertJsonCount($steps, 'card.steps');

        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        return [
            'plan' => $queries->filter(fn (string $q): bool => str_contains($q, 'from "pending_actions"'))->count(),
            'custom attributes' => $queries->filter(fn (string $q): bool => str_contains($q, 'from "custom_attributes"'))->count(),
        ];
    };

    $addPerson('Jane Doe');
    $twoSteps = $readsOfOneCard(2);

    foreach (['John Roe', 'Ada Lovelace', 'Grace Hopper'] as $name) {
        $addPerson($name);
    }

    expect($readsOfOneCard(5))->toBe($twoSteps)
        ->and($twoSteps['custom attributes'])->toBeLessThanOrEqual(4);
});

it('lists every record of a batch step the dock is not focused on before approving the plan', function (): void {
    ($this->tool)(CreateCompanyTool::class)->handle(new Request([
        'records' => [['name' => 'Acme Robotics']],
    ]));
    $company = ($this->proposalFor)('company');

    ($this->tool)(CreatePersonTool::class)->handle(new Request([
        'records' => [
            ['name' => 'Jane Doe', 'company_id' => PlanReference::to((string) $company->getKey())],
            ['name' => 'Ada Lovelace', 'company_id' => PlanReference::to((string) $company->getKey())],
            ['name' => 'Grace Hopper', 'company_id' => PlanReference::to((string) $company->getKey())],
        ],
    ]));
    $people = ($this->proposalFor)('people');

    $shown = $this->postJson(route('chat.proposals'), ['act' => 'show', 'id' => $company->getKey()])
        ->assertOk()
        ->assertJsonPath('state.activeStepId', (string) $company->getKey())
        ->assertJsonPath('card.steps.1.groups.0.items.*.label', ['Jane Doe', 'Ada Lovelace', 'Grace Hopper']);

    $this->postJson(route('chat.proposals'), ['act' => 'toggleLeftOutRow', 'step' => $people->getKey(), 'index' => 1, 'state' => $shown->json('state')])
        ->assertOk()
        ->assertJsonPath('state.leftOutRows', [(string) $people->getKey() => [1]]);

    $this->postJson(route('chat.proposals'), ['act' => 'editField', 'step' => $people->getKey(), 'index' => 1, 'code' => 'name', 'state' => $shown->json('state')])
        ->assertOk()
        ->assertJsonPath('state.activeStepId', (string) $people->getKey())
        ->assertJsonPath('state.cursor', 1)
        ->assertJsonPath('openField.value', 'Ada Lovelace');
});
