<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Features\OnboardSeed;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Tools\Request;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Http\Controllers\ProposalDockController;
use Relaticle\Chat\Http\Presenters\ProposalFieldForm;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Tools\Note\CreateNoteTool;
use Relaticle\Chat\Tools\People\CreatePersonTool;
use Relaticle\Chat\Tools\Workspace\InviteWorkspaceMemberTool;
use Tests\Helpers\ProposalCardFixture;

mutates(ProposalDockController::class, ProposalFieldForm::class);

beforeEach(function (): void {
    Bus::fake();
    Feature::define(OnboardSeed::class, false);

    $this->user = User::factory()->withPersonalWorkspace()->create(['timezone' => 'America/New_York']);
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);

    $this->dock = fn (string $act, array $detail = [], ?TestResponse $after = null): TestResponse => $this->postJson(
        route('chat.proposals'),
        ['act' => $act, 'state' => $after?->json('state'), ...$detail],
    );
    $this->open = fn (PendingAction $proposal): TestResponse => ($this->dock)('show', ['id' => $proposal->getKey()])->assertOk();
});

it('shows a plan and creates every record of it from one approval', function (): void {
    [$company, $person, $task] = ProposalCardFixture::planSteps($this->user);

    $shown = ($this->open)($company)
        ->assertJsonPath('card.isPlan', true)
        ->assertJsonPath('card.steps.*.name', ['Northwind Traders', 'Priya Raman', 'Call Priya'])
        ->assertJsonPath('card.primary.action', 'approveAll')
        ->assertJsonPath('openField', null);

    $approved = ($this->dock)('approveAll', after: $shown)->assertOk()->assertJsonPath('card', null)->assertJsonPath('errors', []);

    expect(array_column($approved->collect('events')->where('name', 'proposal:resolved')->pluck('detail')->all(), 'pendingActionId'))->toBe([$company->getKey(), $person->getKey(), $task->getKey()])
        ->and(People::query()->where('name', 'Priya Raman')->value('company_id'))->toBe(Company::query()->where('name', 'Northwind Traders')->value('id'));
});

it('leaves out a step with the steps that link to it, and takes them back', function (): void {
    [$company, $person] = ProposalCardFixture::planSteps($this->user);

    $without = ($this->dock)('toggleLeftOut', ['step' => $person->getKey()], ($this->open)($company))
        ->assertJsonPath('card.steps.*.isOut', [false, true, true])
        ->assertJsonPath('card.steps.2.taken.steps', [$person->getKey()]);

    ($this->dock)('keepLeftOut', ['steps' => [$person->getKey()]], $without)->assertJsonPath('card.steps.*.isOut', [false, false, false]);
    ($this->dock)('approveAll', after: $without)->assertJsonPath('card', null);

    expect(Company::query()->where('name', 'Northwind Traders')->exists())->toBeTrue()
        ->and(People::query()->count())->toBe(0)
        ->and(Task::query()->count())->toBe(0)
        ->and($person->refresh()->status)->toBe(PendingActionStatus::Rejected);
});

it('opens a field with the control of the record form and saves what the control sends', function (string $code, mixed $stored, mixed $opened, mixed $sent, mixed $saved): void {
    [$conversationId, $turnId] = ProposalCardFixture::startPlan($this->user);
    $person = ProposalCardFixture::planProposal(CreatePersonTool::class, $conversationId, $turnId, [['name' => 'Priya Raman', 'custom_attributes' => $stored]]);

    $editing = ($this->dock)('editField', ['step' => $person->getKey(), 'code' => $code], ($this->open)($person))
        ->assertOk()
        ->assertJsonPath('openField.value', $opened)
        ->assertJsonPath('card.primary.isBlocked', true);

    ($this->dock)('saveField', ['value' => $sent], $editing)->assertOk()->assertJsonPath('openField', null)->assertJsonPath('errors', []);

    $record = $person->refresh()->action_data;

    expect($person->status)->toBe(PendingActionStatus::Pending)
        ->and($record[$code] ?? $record['custom_attributes'][$code])->toBe($saved)
        ->and(People::query()->count())->toBe(0);
})->with([
    'name' => ['name', [], 'Priya Raman', ' Priya Nair ', 'Priya Nair'],
    'email list' => ['emails', ['emails' => ['priya@northwind.com']], ['priya@northwind.com'], ['priya@northwind.com', '', 'p.raman@northwind.com'], ['priya@northwind.com', 'p.raman@northwind.com']],
    'phone numbers' => ['phone_number', ['phone_number' => ['+14155550134']], [['country' => 'US', 'number' => '4155550134']], [['country' => 'GB', 'number' => '020 7946 0958']], ['+442079460958']],
]);

it('reads and saves a time in the time zone of the member', function (): void {
    $task = ProposalCardFixture::task($this->user, ['title' => 'Call Priya', 'custom_attributes' => ['due_date' => '2026-10-02 15:00:00']]);

    $editing = ($this->dock)('editField', ['step' => $task->getKey(), 'code' => 'due_date'], ($this->open)($task))
        ->assertJsonPath('openField.value', '2026-10-02T11:00');

    $saved = ($this->dock)('saveField', ['value' => '2026-10-05T09:30'], $editing)->assertJsonPath('errors', [])->assertJsonPath('openField', null);

    ($this->dock)('editField', ['step' => $task->getKey(), 'code' => 'due_date'], $saved)->assertJsonPath('openField.value', '2026-10-05T09:30');
    ($this->dock)('createCurrent', after: $saved)->assertJsonPath('card', null);

    $dueDate = CustomAttribute::query()->where('entity_type', 'task')->where('code', 'due_date')->sole();

    expect(Task::query()->with('customAttributeValues.customAttribute')->sole()->getCustomAttributeValue($dueDate)->toDateTimeString())->toBe('2026-10-05 13:30:00');
});

it('refuses a value the field cannot hold and keeps the proposal as it was', function (string $code, mixed $value): void {
    [$status, $optionIds] = ProposalCardFixture::seededTaskChoice($this->workspace);
    $task = ProposalCardFixture::task($this->user, ['title' => 'Call Priya', 'custom_attributes' => [$status->code => $optionIds[0]]]);
    $before = $task->refresh()->action_data;

    $editing = ($this->dock)('editField', ['step' => $task->getKey(), 'code' => $code], ($this->open)($task));

    ($this->dock)('saveField', ['value' => $value], $editing)->assertUnprocessable();

    expect($task->refresh()->action_data)->toBe($before);
})->with([
    'no title' => ['title', '  '],
    'a list as the title' => ['title', ['Call', 'Priya']],
    'an option of no list' => ['status', 'not-an-option'],
    'a date that is none' => ['due_date', 'next week'],
]);

it('keeps an invitation out of the approval of the plan and asks for it alone', function (): void {
    Mail::fake();
    [$conversationId, $turnId] = ProposalCardFixture::startPlan($this->user);
    $note = ProposalCardFixture::planProposal(CreateNoteTool::class, $conversationId, $turnId, [['title' => 'Intro notes']]);
    $invite = resolve(InviteWorkspaceMemberTool::class);
    $invite->setConversationId($conversationId);
    $invite->setTurnId($turnId);
    $invite->handle(new Request(['records' => [['email' => 'dana@northwind.com', 'role' => WorkspaceRole::Member->value]]]));
    $invitation = PendingAction::query()->where('turn_id', $turnId)->whereKeyNot($note->getKey())->sole();

    $shown = ($this->open)($note)->assertJsonPath('card.header.ownApprovals', 1);
    $alone = ($this->dock)('approveAll', after: $shown)
        ->assertJsonPath('card.isPlan', false)
        ->assertJsonPath('card.waitsToArm', true)
        ->assertJsonPath('card.steps.0.id', $invitation->getKey());

    expect(Note::query()->where('title', 'Intro notes')->exists())->toBeTrue()
        ->and($invitation->refresh()->status)->toBe(PendingActionStatus::Pending);

    ($this->dock)($alone->json('card.primary.action'), after: $alone)->assertJsonPath('card', null);

    expect($invitation->refresh()->status)->toBe(PendingActionStatus::Approved);
});

it('neither shows nor changes a proposal of somebody else, wherever its id stands', function (): void {
    $stranger = User::factory()->withPersonalWorkspace()->create();
    $foreign = ProposalCardFixture::proposal($stranger, ['name' => 'Contoso Holdings'], [
        'title' => 'Create Company',
        'summary' => 'Contoso Holdings',
        'fields' => [['label' => 'Name', 'code' => 'name', 'value' => 'Contoso Holdings']],
    ]);
    $own = ProposalCardFixture::task($this->user, ['title' => 'Call Priya']);
    $id = $foreign->getKey();
    $forged = [
        'pendingActionId' => $id,
        'activeStepId' => $id,
        'editingStepId' => $id,
        'editingFieldCode' => 'name',
        'leftOutSteps' => [$id],
        'leftOutRows' => [$id => [0]],
    ];
    $states = [null, $forged, [...$forged, 'pendingActionId' => $own->getKey()]];

    foreach ($states as $state) {
        foreach (['show', 'editField', 'saveField', 'toggleLeftOut', 'toggleLeftOutRow', 'approveAll', 'approveStep', 'approveAlways', 'approveFromKeyboard', 'createCurrent', 'rejectStep', 'discardCurrent'] as $act) {
            $this->postJson(route('chat.proposals'), ['act' => $act, 'state' => $state, 'id' => $id, 'step' => $id, 'index' => 0, 'code' => 'name', 'value' => 'Taken'])
                ->assertOk()
                ->assertDontSee('Contoso');
        }
    }

    expect($foreign->refresh()->status)->toBe(PendingActionStatus::Pending)
        ->and($foreign->action_data)->toBe(['name' => 'Contoso Holdings'])
        ->and(Company::query()->withoutGlobalScopes()->where('name', 'Contoso Holdings')->exists())->toBeFalse();
});

it('refuses a state that is not one of the card', function (): void {
    $this->postJson(route('chat.proposals'), ['act' => 'show', 'state' => ['leftOutRows' => ['x' => ['first']]]])->assertUnprocessable();
    $this->postJson(route('chat.proposals'), ['act' => 'dropEverything'])->assertUnprocessable();
});
