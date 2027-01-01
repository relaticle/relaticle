<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Features\OnboardSeed;
use App\Models\Company;
use App\Models\Note;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Events\PendingActionResolved;
use Relaticle\Chat\Http\Controllers\ProposalDockController;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\ProposalDockDecisions;
use Relaticle\Chat\Services\ProposalDockLeftOut;
use Relaticle\Chat\Services\ProposalPlanService;
use Relaticle\Chat\Support\PlanReference;
use Relaticle\Chat\Tools\Company\CreateCompanyTool;
use Relaticle\Chat\Tools\Note\CreateNoteTool;
use Relaticle\Chat\Tools\People\CreatePersonTool;
use Relaticle\Chat\Tools\Task\CreateTaskTool;
use Tests\Helpers\ProposalCardFixture;

mutates(ProposalDockController::class, ProposalDockDecisions::class, ProposalDockLeftOut::class, ProposalPlanService::class);

beforeEach(function (): void {
    Feature::define(OnboardSeed::class, false);
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);

    $this->dock = fn (string $act, array $detail = [], ?TestResponse $after = null): TestResponse => $this->postJson(
        route('chat.proposals'),
        ['act' => $act, 'state' => $after?->json('state'), ...$detail],
    )->assertOk();
    $this->open = fn (PendingAction $proposal): TestResponse => ($this->dock)('show', ['id' => $proposal->getKey()]);
    $this->leaveOut = fn (TestResponse $shown, PendingAction ...$steps): TestResponse => array_reduce(
        $steps,
        fn (TestResponse $after, PendingAction $step): TestResponse => ($this->dock)('toggleLeftOut', ['step' => $step->getKey()], $after),
        $shown,
    );
});

/**
 * @return list<string>
 */
function planCardTexts(?array $line): array
{
    return array_map(static fn (array $pair): string => (string) ($pair['text'] ?? implode(', ', $pair['values'])), [...$line['pairs'] ?? [], ...$line['long'] ?? []]);
}

/**
 * @return list<array{event: string, pendingActionId: string|null, decision: string|null, index: int|null, cancelledBy: string|null}>
 */
function planCardResolutions(TestResponse $response): array
{
    return $response->collect('events')->where('name', 'proposal:resolved')->map(static fn (array $event): array => [
        'pendingActionId' => $event['detail']['pendingActionId'] ?? null,
        'decision' => $event['detail']['decision'] ?? null,
        'index' => $event['detail']['index'] ?? null,
        'cancelledBy' => $event['detail']['cancelledBy'] ?? null,
    ])->values()->all();
}

describe('plan card', function (): void {
    it('presents every step of the turn, in order', function (): void {
        Bus::fake();
        [$company] = ProposalCardFixture::planSteps($this->user);

        ($this->open)($company)
            ->assertJsonPath('card.isPlan', true)
            ->assertJsonPath('card.steps.*.entity_type', ['company', 'people', 'task'])
            ->assertJsonPath('card.steps.*.recordLabel', ['Northwind Traders', 'Priya Raman', 'Call Priya']);
    });

    it('links every record it creates to the record an earlier step created', function (): void {
        Bus::fake();
        [$company] = ProposalCardFixture::planSteps($this->user);

        ($this->dock)('approveAll', after: ($this->open)($company))->assertJsonPath('card', null)->assertJsonPath('errors', []);

        $created = Company::query()->where('name', 'Northwind Traders')->sole();
        $person = People::query()->where('name', 'Priya Raman')->sole();

        expect($person->company_id)->toBe((string) $created->getKey())
            ->and(Task::query()->where('title', 'Call Priya')->sole()->people()->pluck('people.id')->all())->toBe([$person->getKey()]);
    });

    it('refuses to decide one step of a plan on its own', function (string $act): void {
        Bus::fake();
        [$company, $person, $task] = ProposalCardFixture::planSteps($this->user);

        ($this->dock)($act, ['step' => $person->getKey()], ($this->open)($company))->assertJsonPath('errors', []);

        expect(People::query()->count())->toBe(0)
            ->and([$company->refresh()->status, $person->refresh()->status, $task->refresh()->status])
            ->each->toBe(PendingActionStatus::Pending);
    })->with(['approveStep', 'rejectStep', 'approveAlways']);

    it('discards the whole plan without writing anything', function (): void {
        Bus::fake();
        [$company, $person, $task] = ProposalCardFixture::planSteps($this->user);

        $discarded = ($this->dock)('discardAll', after: ($this->open)($company))->assertJsonPath('card', null);

        expect(planCardResolutions($discarded)[0])->toBe(['pendingActionId' => $company->getKey(), 'decision' => 'rejected', 'index' => null, 'cancelledBy' => null])
            ->and([$company->refresh()->status, $person->refresh()->status, $task->refresh()->status])->each->toBe(PendingActionStatus::Rejected)
            ->and(Company::query()->count())->toBe(0);
    });
});

describe('leaving steps and rows out', function (): void {
    beforeEach(function (): void {
        Bus::fake();

        $this->chainedPlan = function (): array {
            [$conversationId, $turnId] = ProposalCardFixture::startPlan($this->user);

            $person = ProposalCardFixture::planProposal(CreatePersonTool::class, $conversationId, $turnId, [['name' => 'Priya Raman']]);
            $task = ProposalCardFixture::planProposal(CreateTaskTool::class, $conversationId, $turnId, [
                ['title' => 'Call Priya', 'people_ids' => [PlanReference::to((string) $person->getKey())]],
            ]);
            $note = ProposalCardFixture::planProposal(CreateNoteTool::class, $conversationId, $turnId, [['title' => 'Intro notes']]);

            return [$person, $task, $note];
        };
    });

    it('rejects a left-out step and its dependents, approves the rest and tells the chat about each', function (): void {
        [$person, $task, $note] = ($this->chainedPlan)();

        $approved = ($this->dock)('approveAll', after: ($this->leaveOut)(($this->open)($person), $person))->assertJsonPath('errors', []);

        expect(planCardResolutions($approved))->toBe([
            ['pendingActionId' => $person->getKey(), 'decision' => 'rejected', 'index' => null, 'cancelledBy' => null],
            ['pendingActionId' => $task->getKey(), 'decision' => 'rejected', 'index' => null, 'cancelledBy' => $person->getKey()],
            ['pendingActionId' => $note->getKey(), 'decision' => 'approved', 'index' => null, 'cancelledBy' => null],
        ])
            ->and($person->refresh()->status)->toBe(PendingActionStatus::Rejected)
            ->and($task->refresh()->status)->toBe(PendingActionStatus::Rejected)
            ->and($task->result_data['cancelled_by'])->toBe((string) $person->getKey())
            ->and($note->refresh()->status)->toBe(PendingActionStatus::Approved)
            ->and(People::query()->count())->toBe(0)
            ->and(Task::query()->count())->toBe(0)
            ->and(Note::query()->where('title', 'Intro notes')->count())->toBe(1);
    });

    it('carries the recomputed outcome of every step of the plan with the announcement', function (): void {
        [$person, $task, $note] = ($this->chainedPlan)();

        $approved = ($this->dock)('approveAll', after: ($this->leaveOut)(($this->open)($person), $person));
        $receipts = $approved->collect('events')->where('name', 'proposal:resolved')->firstWhere('detail.pendingActionId', $note->getKey())['detail']['receipts'];

        expect(array_map(static fn (array $receipt): ?string => $receipt['outcome'], $receipts))->toBe([
            (string) $person->getKey() => 'left_out',
            (string) $task->getKey() => 'left_out',
            (string) $note->getKey() => 'applied',
        ]);
    });

    it('writes nothing while a step is left out and keeps it again on a second click', function (): void {
        [$person, $task, $note] = ($this->chainedPlan)();

        $without = ($this->leaveOut)(($this->open)($person), $person)
            ->assertJsonPath('card.steps.1.taken.steps', [$person->getKey()]);

        expect([$person->refresh()->status, $task->refresh()->status, $note->refresh()->status])->each->toBe(PendingActionStatus::Pending);

        $kept = ($this->leaveOut)($without, $person)
            ->assertJsonPath('state.leftOutSteps', [])
            ->assertJsonPath('card.steps.*.taken', [null, null, null]);

        ($this->dock)('approveAll', after: $kept);

        expect([$person->refresh()->status, $task->refresh()->status, $note->refresh()->status])->each->toBe(PendingActionStatus::Approved);
    });

    it('ignores a step that is not in the plan, wherever the browser names it', function (): void {
        [$person, $task, $note] = ($this->chainedPlan)();
        $stranger = ProposalCardFixture::proposal($this->user, ['name' => 'Unrelated'], ['title' => 't', 'summary' => 's', 'fields' => []]);
        $strangerId = (string) $stranger->getKey();

        $shown = ($this->open)($person);
        ($this->dock)('toggleLeftOut', ['step' => $strangerId], $shown)->assertJsonPath('state.leftOutSteps', []);
        ($this->dock)('keepLeftOut', ['steps' => [$strangerId]], $shown)->assertJsonPath('state.leftOutSteps', []);
        $this->postJson(route('chat.proposals'), ['act' => 'keepLeftOut', 'state' => $shown->json('state'), 'steps' => [$strangerId, ['nested']]])->assertUnprocessable();

        $this->postJson(route('chat.proposals'), [
            'act' => 'approveAll',
            'state' => [...$shown->json('state'), 'leftOutSteps' => [$strangerId], 'leftOutRows' => [$strangerId => [0]]],
        ])->assertOk();

        expect($stranger->refresh()->status)->toBe(PendingActionStatus::Pending)
            ->and([$person->refresh()->status, $task->refresh()->status, $note->refresh()->status])->each->toBe(PendingActionStatus::Approved);
    });

    it('counts records, not steps', function (): void {
        [$conversationId, $turnId] = ProposalCardFixture::startPlan($this->user);
        $batch = ProposalCardFixture::planProposal(CreateCompanyTool::class, $conversationId, $turnId, array_map(
            static fn (int $number): array => ['name' => "Company {$number}"],
            range(1, 6),
        ));
        ProposalCardFixture::planProposal(CreateTaskTool::class, $conversationId, $turnId, [['title' => 'Review the list']]);

        $shown = ($this->open)($batch)
            ->assertJsonPath('card.header.text', '7 changes')
            ->assertJsonPath('card.primary.label', 'Approve 7 changes');

        ($this->dock)('toggleLeftOutRow', ['step' => $batch->getKey(), 'index' => 2], $shown)
            ->assertJsonPath('card.header.text', '6 of 7 changes')
            ->assertJsonPath('card.primary.label', 'Approve 6 changes');
    });

    it('never leaves a left-out step pending after a failed approval', function (): void {
        [$conversationId, $turnId] = ProposalCardFixture::startPlan($this->user);
        $first = ProposalCardFixture::planProposal(CreateCompanyTool::class, $conversationId, $turnId, [['name' => 'Left Out Inc']]);
        $second = ProposalCardFixture::planProposal(CreateNoteTool::class, $conversationId, $turnId, [['title' => 'Kept note']]);
        $third = ProposalCardFixture::planProposal(CreateTaskTool::class, $conversationId, $turnId, [['title' => 'Fails']]);
        $third->update(['action_class' => 'stdClass']);

        $failed = ($this->dock)('approveAll', after: ($this->leaveOut)(($this->open)($first), $first))
            ->assertJsonPath('errors.resolve', fn (string $message): bool => $message !== '')
            ->assertJsonPath('state.leftOutSteps', [])
            ->assertJsonPath('card.steps.*.id', [$third->getKey()]);

        expect($failed->collect('events')->pluck('name')->all())->toContain('proposal:resolve-failed')
            ->and($first->refresh()->status)->toBe(PendingActionStatus::Rejected)
            ->and($second->refresh()->status)->toBe(PendingActionStatus::Approved)
            ->and($third->refresh()->status)->toBe(PendingActionStatus::Pending)
            ->and(Company::query()->count())->toBe(0);
    });

    it('has no leave-out for a row a later step links to', function (): void {
        [$conversationId, $turnId] = ProposalCardFixture::startPlan($this->user);
        $batch = ProposalCardFixture::planProposal(CreatePersonTool::class, $conversationId, $turnId, [['name' => 'Priya Raman'], ['name' => 'Dev Patel']]);
        $task = ProposalCardFixture::planProposal(CreateTaskTool::class, $conversationId, $turnId, [
            ['title' => 'Call Dev', 'people_ids' => [PlanReference::to((string) $batch->getKey(), 1)]],
        ]);
        $stepId = (string) $batch->getKey();

        $refused = ($this->dock)('toggleLeftOutRow', ['step' => $stepId, 'index' => 1], ($this->open)($batch))
            ->assertJsonPath('state.leftOutRows', [])
            ->assertJsonPath('card.steps.0.groups.0.items.1.linkedFrom', 'Create task "Call Dev"');

        $without = ($this->dock)('toggleLeftOutRow', ['step' => $stepId, 'index' => 0], $refused)->assertJsonPath('state.leftOutRows', [$stepId => [0]]);
        ($this->dock)('approveAll', after: $without);

        expect(People::query()->pluck('name')->all())->toBe(['Dev Patel'])
            ->and($task->refresh()->status)->toBe(PendingActionStatus::Approved);
    });

    it('never writes a linked row the browser claims was left out', function (): void {
        [$conversationId, $turnId] = ProposalCardFixture::startPlan($this->user);
        $batch = ProposalCardFixture::planProposal(CreatePersonTool::class, $conversationId, $turnId, [['name' => 'Priya Raman'], ['name' => 'Dev Patel']]);
        $task = ProposalCardFixture::planProposal(CreateTaskTool::class, $conversationId, $turnId, [
            ['title' => 'Call Dev', 'people_ids' => [PlanReference::to((string) $batch->getKey(), 1)]],
        ]);

        $shown = ($this->open)($batch);
        $this->postJson(route('chat.proposals'), ['act' => 'approveAll', 'state' => [...$shown->json('state'), 'leftOutRows' => [(string) $batch->getKey() => [1]]]])->assertOk();

        $dev = People::query()->where('name', 'Dev Patel')->sole();

        expect(People::query()->orderBy('name')->pluck('name')->all())->toBe(['Dev Patel', 'Priya Raman'])
            ->and($task->refresh()->status)->toBe(PendingActionStatus::Approved)
            ->and(Task::query()->where('title', 'Call Dev')->sole()->people()->pluck('people.id')->all())->toBe([$dev->getKey()]);
    });

    it('rejects the left-out rows of a batch step and approves the others', function (int $leftOut, array $names): void {
        [$conversationId, $turnId] = ProposalCardFixture::startPlan($this->user);
        $batch = ProposalCardFixture::planProposal(CreateCompanyTool::class, $conversationId, $turnId, [['name' => 'Alpha'], ['name' => 'Beta'], ['name' => 'Gamma']]);
        ProposalCardFixture::planProposal(CreateTaskTool::class, $conversationId, $turnId, [['title' => 'Review']]);

        $without = ($this->dock)('toggleLeftOutRow', ['step' => $batch->getKey(), 'index' => $leftOut], ($this->open)($batch));
        $approved = ($this->dock)('approveAll', after: $without)->assertJsonPath('errors', []);

        expect(planCardResolutions($approved)[0])->toBe(['pendingActionId' => $batch->getKey(), 'decision' => 'rejected', 'index' => $leftOut, 'cancelledBy' => null])
            ->and(Company::query()->orderBy('name')->pluck('name')->all())->toBe($names)
            ->and($batch->refresh()->status)->toBe(PendingActionStatus::Approved)
            ->and($batch->result_data['items'][$leftOut]['status'])->toBe('rejected')
            ->and(Task::query()->where('title', 'Review')->exists())->toBeTrue();
    })->with([
        'a middle row' => [1, ['Alpha', 'Gamma']],
        'the last row' => [2, ['Alpha', 'Beta']],
    ]);
});

describe('the change list', function (): void {
    beforeEach(function (): void {
        Bus::fake();

        $this->renderedPlan = function (): array {
            [$conversationId, $turnId] = ProposalCardFixture::startPlan($this->user);

            $person = ProposalCardFixture::planProposal(CreatePersonTool::class, $conversationId, $turnId, [[
                'name' => 'Priya Nair',
                'custom_attributes' => ['job_title' => 'VP Engineering', 'emails' => ['priya@northwind.test']],
            ]]);
            $task = ProposalCardFixture::planProposal(CreateTaskTool::class, $conversationId, $turnId, [[
                'title' => 'Call Priya',
                'assignee_ids' => [(string) $this->user->getKey()],
                'people_ids' => [PlanReference::to((string) $person->getKey())],
                'custom_attributes' => ['due_date' => '2026-11-20'],
            ]]);
            $note = ProposalCardFixture::planProposal(CreateNoteTool::class, $conversationId, $turnId, [[
                'title' => 'Intro notes',
                'custom_attributes' => ['body' => 'Met at the Northwind offsite and agreed to a follow-up call.'],
            ]]);

            return [$person, $task, $note];
        };
    });

    it('lists every value of every change under one decision', function (): void {
        [$person] = ($this->renderedPlan)();

        $shown = ($this->open)($person)
            ->assertJsonPath('card.header.text', '3 changes')
            ->assertJsonPath('card.primary.label', 'Approve 3 changes')
            ->assertJsonPath('card.primary.hasShortcut', true)
            ->assertJsonPath('card.discard.label', 'Discard all')
            ->assertJsonPath('card.steps.*.name', ['Priya Nair', 'Call Priya', 'Intro notes']);

        $texts = array_map(static fn (array $step): array => planCardTexts($step['line']), $shown->json('card.steps'));
        $taskParts = collect($shown->json('card.steps.1.line.pairs'))->flatMap(static fn (array $pair): array => $pair['parts']);
        $personLink = $taskParts->firstWhere('isNew', true);

        expect($texts[0])->toContain('VP Engineering')->toContain('priya@northwind.test')
            ->and($texts[1])->toContain($this->user->name)->toContain('Nov 20, 2026')
            ->and($texts[2])->toContain('Met at the Northwind offsite and agreed to a follow-up call.')
            ->and($shown->json('card.steps.2.line.long.0.isLong'))->toBeTrue()
            ->and($personLink['text'] ?? null)->toBe('Priya Nair')
            ->and($taskParts->pluck('text')->implode(' '))->not->toContain('(step 1)');
    });

    it('shows what a left-out step takes with it and recounts the primary', function (): void {
        [$person, $task] = ($this->renderedPlan)();

        $without = ($this->leaveOut)(($this->open)($person), $person)
            ->assertJsonPath('card.header.text', '1 of 3 changes')
            ->assertJsonPath('card.steps.1.taken.note', 'Priya Nair is left out, so this task is left out too. It links to Priya Nair.')
            ->assertJsonPath('card.steps.1.taken.keep', 'Keep Priya Nair')
            ->assertJsonPath('card.primary.label', 'Approve 1 change');

        ($this->leaveOut)($without, $person)
            ->assertJsonPath('card.primary.label', 'Approve 3 changes')
            ->assertJsonPath('card.steps.1.taken', null);

        expect($task->refresh()->status)->toBe(PendingActionStatus::Pending);
    });

    it('offers no approval when every approvable step is left out, not even from the shortcut', function (): void {
        [$person, $task, $note] = ($this->renderedPlan)();

        $without = ($this->leaveOut)(($this->open)($person), $person, $note)
            ->assertJsonPath('card.primary', null)
            ->assertJsonPath('card.discard.label', 'Discard all');

        ($this->dock)('approveFromKeyboard', after: $without);

        expect([$person->refresh()->status, $task->refresh()->status, $note->refresh()->status])->each->toBe(PendingActionStatus::Pending);
    });

    it('names the direct link of each taken step, and its plural for a batch', function (): void {
        [$company] = ProposalCardFixture::planSteps($this->user);

        ($this->leaveOut)(($this->open)($company), $company)
            ->assertJsonPath('card.steps.1.taken.note', 'Northwind Traders is left out, so this person is left out too. It links to Northwind Traders.')
            ->assertJsonPath('card.steps.2.taken.note', 'Priya Raman is left out with Northwind Traders, so this task is left out too. It links to Priya Raman.');

        [$conversationId, $turnId] = ProposalCardFixture::startPlan($this->user);
        $batch = ProposalCardFixture::planProposal(CreatePersonTool::class, $conversationId, $turnId, [['name' => 'Ada'], ['name' => 'Grace'], ['name' => 'Linus']]);
        ProposalCardFixture::planProposal(CreateTaskTool::class, $conversationId, $turnId, [
            ['title' => 'Intro calls', 'people_ids' => [PlanReference::to((string) $batch->getKey(), 1)]],
        ]);

        ($this->leaveOut)(($this->open)($batch), $batch)
            ->assertJsonPath('card.steps.1.taken.note', 'These 3 people are left out, so this task is left out too. It links to them.')
            ->assertJsonPath('card.steps.1.taken.keep', 'Keep these 3 people');
    });

    it('names the nearest left-out step on the chain and keeps that step from the note', function (array $leftOut, string $note, string $keep, int $keeps): void {
        $steps = ProposalCardFixture::planSteps($this->user);

        ($this->leaveOut)(($this->open)($steps[0]), ...array_map(static fn (int $position): PendingAction => $steps[$position], $leftOut))
            ->assertJsonPath('card.steps.2.taken.note', "{$note}, so this task is left out too. It links to Priya Raman.")
            ->assertJsonPath('card.steps.2.taken.keep', "Keep {$keep}")
            ->assertJsonPath('card.steps.2.taken.steps', [$steps[$keeps]->getKey()]);
    })->with([
        'only the first step left out' => [[0], 'Priya Raman is left out with Northwind Traders', 'Northwind Traders', 0],
        'the first and the middle step left out' => [[0, 1], 'Priya Raman is left out', 'Priya Raman', 1],
    ]);

    it('lets one Keep bring back every left-out step a taken step links through', function (): void {
        [$conversationId, $turnId] = ProposalCardFixture::startPlan($this->user);
        $company = ProposalCardFixture::planProposal(CreateCompanyTool::class, $conversationId, $turnId, [['name' => 'Northwind Traders']]);
        $person = ProposalCardFixture::planProposal(CreatePersonTool::class, $conversationId, $turnId, [['name' => 'Priya Raman']]);
        $task = ProposalCardFixture::planProposal(CreateTaskTool::class, $conversationId, $turnId, [[
            'title' => 'Call Priya',
            'company_ids' => [PlanReference::to((string) $company->getKey())],
            'people_ids' => [PlanReference::to((string) $person->getKey())],
        ]]);

        $one = ($this->leaveOut)(($this->open)($company), $company)->assertJsonPath('card.steps.2.taken.keep', 'Keep Northwind Traders');
        $both = ($this->leaveOut)($one, $person)
            ->assertJsonPath('card.steps.2.taken.keep', 'Keep Northwind Traders and Priya Raman')
            ->assertJsonPath('card.steps.2.taken.steps', [$company->getKey(), $person->getKey()]);

        ($this->dock)('keepLeftOut', ['steps' => [$company->getKey(), $person->getKey()]], $both)
            ->assertJsonPath('state.leftOutSteps', [])
            ->assertJsonPath('card.primary.label', 'Approve 3 changes')
            ->assertJsonPath('card.steps.*.isOut', [false, false, false]);

        expect($task->refresh()->status)->toBe(PendingActionStatus::Pending);
    });

    it('lets a linked row be left out once the step that links to it is left out, and writes it again once that step is kept', function (): void {
        [$conversationId, $turnId] = ProposalCardFixture::startPlan($this->user);
        $batch = ProposalCardFixture::planProposal(CreatePersonTool::class, $conversationId, $turnId, [['name' => 'Ada Fp'], ['name' => 'Grace Fp']]);
        $task = ProposalCardFixture::planProposal(CreateTaskTool::class, $conversationId, $turnId, [
            ['title' => 'Call Grace', 'people_ids' => [PlanReference::to((string) $batch->getKey(), 1)]],
        ]);
        $stepId = (string) $batch->getKey();

        $shown = ($this->open)($batch)->assertJsonPath('card.steps.0.groups.0.items.1.linkedFrom', 'Create task "Call Grace"');
        $taskOut = ($this->leaveOut)($shown, $task)->assertJsonPath('card.steps.0.groups.0.items.1.linkedFrom', null);
        $rowOut = ($this->dock)('toggleLeftOutRow', ['step' => $stepId, 'index' => 1], $taskOut)->assertJsonPath('state.leftOutRows', [$stepId => [1]]);

        $kept = ($this->leaveOut)($rowOut, $task)->assertJsonPath('card.primary.label', 'Approve 3 changes');
        ($this->dock)('approveAll', after: $kept);

        expect(People::query()->whereIn('name', ['Ada Fp', 'Grace Fp'])->count())->toBe(2)
            ->and(Task::query()->where('title', 'Call Grace')->exists())->toBeTrue();
    });

    it('draws a chip only for a record the plan links to, never for free text', function (): void {
        [$conversationId, $turnId] = ProposalCardFixture::startPlan($this->user);
        $company = ProposalCardFixture::planProposal(CreateCompanyTool::class, $conversationId, $turnId, [['name' => 'Acme, Inc.']]);
        ProposalCardFixture::planProposal(CreatePersonTool::class, $conversationId, $turnId, [[
            'name' => 'Priya Nair',
            'company_id' => PlanReference::to((string) $company->getKey()),
            'custom_attributes' => ['job_title' => 'Lead (step 2)'],
        ]]);

        $parts = collect(($this->open)($company)->json('card.steps.1.line.pairs'))->flatMap(static fn (array $pair): array => $pair['parts']);

        expect($parts->where('isNew', true)->pluck('text')->all())->toBe(['Acme, Inc.'])
            ->and($parts->pluck('text')->all())->toContain('Lead (step 2)');
    });

    it('writes a create line in sentence case and leaves out what it does not set', function (): void {
        [$conversationId, $turnId] = ProposalCardFixture::startPlan($this->user);
        $person = ProposalCardFixture::planProposal(CreatePersonTool::class, $conversationId, $turnId, [['name' => 'Priya Nair']]);
        ProposalCardFixture::planProposal(CreateTaskTool::class, $conversationId, $turnId, [['title' => 'Call Priya']]);

        ($this->open)($person)
            ->assertJsonPath('card.steps.*.verb', ['Create person', 'Create task'])
            ->assertDontSee('(none)');
    });
});

it('still announces a left-out step it rejected when a later rejection fails', function (): void {
    Bus::fake();
    [$conversationId, $turnId] = ProposalCardFixture::startPlan($this->user);
    $kept = ProposalCardFixture::planProposal(CreateCompanyTool::class, $conversationId, $turnId, [['name' => 'Kept Co']]);
    $leftOut = ProposalCardFixture::planProposal(CreateCompanyTool::class, $conversationId, $turnId, [['name' => 'Left Out Co']]);
    $lapsing = ProposalCardFixture::planProposal(CreateCompanyTool::class, $conversationId, $turnId, [['name' => 'Lapsing Co']]);

    $without = ($this->leaveOut)(($this->open)($kept), $leftOut, $lapsing);
    $lapsing->update(['expires_at' => now()->subMinute()]);

    $failed = ($this->dock)('approveAll', after: $without)->assertJsonPath('errors.resolve', fn (string $message): bool => $message !== '');

    expect(planCardResolutions($failed))->toContain(['pendingActionId' => $leftOut->getKey(), 'decision' => 'rejected', 'index' => null, 'cancelledBy' => null])
        ->and($leftOut->refresh()->status)->toBe(PendingActionStatus::Rejected)
        ->and(Company::query()->where('name', 'Kept Co')->exists())->toBeFalse();
});

it('broadcasts a full plan of batches small enough for Reverb, naming only the rows left out', function (): void {
    Bus::fake();
    Event::fake([PendingActionResolved::class]);
    [$conversationId, $turnId] = ProposalCardFixture::startPlan($this->user);
    $steps = array_map(
        fn (int $step): PendingAction => ProposalCardFixture::planProposal(CreateTaskTool::class, $conversationId, $turnId, array_map(
            fn (int $row): array => ['title' => "Step {$step} task {$row}"],
            range(1, 25),
        )),
        range(1, (int) config('chat.max_plan_steps')),
    );

    $without = ($this->dock)('toggleLeftOutRow', ['step' => $steps[0]->getKey(), 'index' => 3], ($this->open)($steps[0]));
    ($this->dock)('approveAll', after: $without);

    $final = Event::dispatched(PendingActionResolved::class)->map(fn (array $args): PendingActionResolved => $args[0])->last();
    $receipts = $final->broadcastWith()['receipts'];

    expect(strlen((string) json_encode($final->broadcastWith())))->toBeLessThan(4000)
        ->and($receipts)->toHaveCount(count($steps))
        ->and($receipts[(string) $steps[0]->getKey()]['itemResults'])->toBe(['3' => ['status' => 'skipped', 'outcome' => 'left_out', 'excluded' => []]])
        ->and($receipts[(string) $steps[1]->getKey()]['itemResults'])->toBe([])
        ->and(Task::query()->where('title', 'like', 'Step %')->count())->toBe(count($steps) * 25 - 1);
});

it('opens no field on any step when the browser names a field without its step', function (): void {
    Bus::fake();
    [$company, $person] = ProposalCardFixture::planSteps($this->user);
    $shown = ($this->open)($company);

    $forged = $this->postJson(route('chat.proposals'), [
        'act' => 'show',
        'id' => $company->getKey(),
        'state' => [...$shown->json('state'), 'editingFieldCode' => 'name', 'editingStepId' => null],
    ])->assertOk();

    expect(collect($forged->json('card.steps'))->flatMap(static fn (array $step): array => [$step['line']['editing'] ?? null])->filter()->all())->toBe([]);

    $this->postJson(route('chat.proposals'), [
        'act' => 'saveField',
        'value' => 'Taken',
        'state' => [...$shown->json('state'), 'editingFieldCode' => 'name', 'editingStepId' => null, 'activeStepId' => $person->getKey()],
    ])->assertOk();

    expect($company->refresh()->action_data['name'])->toBe('Northwind Traders')
        ->and($person->refresh()->action_data['name'])->toBe('Taken');
});

it('ignores a left-out row and a focus on a proposal of another workspace', function (): void {
    Bus::fake();
    $stranger = User::factory()->withPersonalWorkspace()->create();
    $foreign = ProposalCardFixture::proposal($stranger, ['_batch' => true, 'records' => [['name' => 'Contoso A'], ['name' => 'Contoso B']]], [
        'title' => 'Create Companies',
        'summary' => 'Create 2 companies',
        'items' => [['summary' => 'Contoso A', 'fields' => []], ['summary' => 'Contoso B', 'fields' => []]],
    ]);
    $own = ProposalCardFixture::batchCompany($this->user, ['Alpha', 'Beta']);

    $shown = ($this->open)($own);
    $toggled = ($this->dock)('toggleLeftOutRow', ['step' => $foreign->getKey(), 'index' => 0], $shown)->assertJsonPath('state.leftOutRows', []);
    ($this->dock)('editField', ['step' => $foreign->getKey(), 'index' => 1, 'code' => 'name'], $toggled)
        ->assertJsonPath('state.activeStepId', (string) $own->getKey())
        ->assertJsonPath('state.editingStepId', null)
        ->assertDontSee('Contoso');

    expect($toggled->collect('events')->all())->toBe([])
        ->and($foreign->refresh()->result_data)->toBeNull()
        ->and($foreign->status)->toBe(PendingActionStatus::Pending);
});

it('tells an approver demoted since the plan was proposed that their role no longer allows it', function (): void {
    Bus::fake();
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $member->switchWorkspace($this->workspace);
    $this->actingAs($member->fresh());
    [$company] = ProposalCardFixture::planSteps($member->fresh());
    $shown = ($this->open)($company);

    $this->workspace->users()->updateExistingPivot($member->getKey(), ['role' => WorkspaceRole::Viewer->value]);
    $this->actingAs($member->fresh());

    ($this->dock)('approveAll', after: $shown)->assertJsonPath('errors.resolve', __(':step could not be completed: :message', [
        'step' => 'Create company "Northwind Traders"',
        'message' => __('You no longer have permission to make this change.'),
    ]));

    expect(Company::query()->where('name', 'Northwind Traders')->exists())->toBeFalse()
        ->and($company->refresh()->status)->toBe(PendingActionStatus::Pending);
});

it('approves nothing for a member who left the workspace since the plan was proposed', function (): void {
    Bus::fake();
    $member = User::factory()->withPersonalWorkspace()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $member->switchWorkspace($this->workspace);
    $this->actingAs($member->fresh());
    [$company, $person, $task] = ProposalCardFixture::planSteps($member->fresh());
    $shown = ($this->open)($company);

    $this->workspace->users()->detach($member);
    $member->switchWorkspace($member->personalWorkspace());
    $this->actingAs($member->fresh());

    $this->postJson(route('chat.proposals'), ['act' => 'approveAll', 'state' => $shown->json('state')])->assertOk()->assertJsonPath('card', null);

    expect(Company::query()->withoutGlobalScopes()->where('name', 'Northwind Traders')->exists())->toBeFalse()
        ->and([$company->refresh()->status, $person->refresh()->status, $task->refresh()->status])->each->toBe(PendingActionStatus::Pending);
});
