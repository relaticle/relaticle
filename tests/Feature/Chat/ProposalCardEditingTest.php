<?php

declare(strict_types=1);

use App\Enums\CustomAttributeType;
use App\Enums\WorkspaceRole;
use App\Features\OnboardSeed;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Tools\Request;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Http\Controllers\ProposalDockController;
use Relaticle\Chat\Http\Presenters\ProposalFieldForm;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\ProposalEditor;
use Relaticle\Chat\Tools\Company\CreateCompanyTool;
use Relaticle\Chat\Tools\Task\CreateTaskTool;
use Relaticle\Chat\Tools\Workspace\InviteWorkspaceMemberTool;
use Relaticle\CustomAttributes\Data\FieldSlotData;
use Relaticle\CustomAttributes\Data\RelationshipDefinitionData;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Services\Relationships\CreateRelationshipDefinition;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Tests\Helpers\ProposalCardFixture;

mutates(ProposalDockController::class, ProposalFieldForm::class, ProposalEditor::class);

beforeEach(function (): void {
    Feature::define(OnboardSeed::class, false);
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);

    $this->dock = fn (string $act, array $detail = [], ?TestResponse $after = null): TestResponse => $this->postJson(
        route('chat.proposals'),
        ['act' => $act, 'state' => $after?->json('state'), ...$detail],
    );
    $this->open = fn (PendingAction $proposal): TestResponse => ($this->dock)('show', ['id' => $proposal->getKey()])->assertOk();
    $this->edit = fn (PendingAction $proposal, string $code, ?int $index = null): TestResponse => ($this->dock)(
        'editField',
        ['step' => $proposal->getKey(), 'code' => $code, 'index' => $index],
        ($this->open)($proposal),
    )->assertOk();
});

it('opens the control of the record form for the edited custom attribute, filled from the proposal', function (): void {
    [$field, $optionIds] = ProposalCardFixture::seededTaskChoice($this->workspace);
    $action = ProposalCardFixture::task($this->user, ['title' => 'Edit me', 'custom_attributes' => [$field->code => $optionIds[0]]]);

    ($this->edit)($action, $field->code)
        ->assertJsonPath('state.editingFieldCode', $field->code)
        ->assertJsonPath('state.editingStepId', (string) $action->getKey())
        ->assertJsonPath('openField.field.name', "custom_attributes.{$field->code}")
        ->assertJsonPath('openField.field.options.*.id', array_map(strval(...), $optionIds))
        ->assertJsonPath('openField.value', $optionIds[0])
        ->assertJsonPath('errors', []);
});

it('edits a date with the control for a date and time', function (): void {
    $action = ProposalCardFixture::task($this->user, ['title' => 'T', 'custom_attributes' => ['due_date' => '2026-10-02 15:00:00']]);

    ($this->edit)($action, 'due_date')
        ->assertJsonPath('openField.field.name', 'custom_attributes.due_date')
        ->assertJsonPath('openField.field.type', 'date-time');
});

it('saves an edited choice without carrying out the proposal', function (string $choose): void {
    Bus::fake();
    [$field, $optionIds] = ProposalCardFixture::seededTaskChoice($this->workspace);
    $chosen = $optionIds[1];

    if ($choose === 'an option whose label another option shares') {
        $chosen = (string) $field->options->firstWhere('name', 'Done')->id;
        CustomAttributeOption::query()->create([
            'tenant_id' => $this->workspace->getKey(),
            'custom_attribute_id' => $field->getKey(),
            'name' => 'DONE',
            'sort_order' => 99,
        ]);
    }

    $action = ProposalCardFixture::task($this->user, ['title' => 'T', 'custom_attributes' => [$field->code => $optionIds[0]]]);

    ($this->dock)('saveField', ['value' => $chosen], ($this->edit)($action, $field->code))
        ->assertOk()
        ->assertJsonPath('state.editingFieldCode', null)
        ->assertJsonPath('errors', []);

    expect($action->refresh()->status)->toBe(PendingActionStatus::Pending)
        ->and($action->action_data['custom_attributes'][$field->code])->toBe($chosen)
        ->and(Task::query()->where('workspace_id', $this->workspace->getKey())->count())->toBe(0);
})->with(['another option', 'an option whose label another option shares']);

it('keeps the other custom attributes when only one is edited', function (): void {
    Bus::fake();
    [$status, $statusOptionIds] = ProposalCardFixture::seededTaskChoice($this->workspace);
    $priority = CustomAttribute::query()->where('tenant_id', $this->workspace->getKey())->where('entity_type', 'task')->where('code', 'priority')->with('options')->sole();
    $priorityOptionId = (string) $priority->options->first()->id;
    $action = ProposalCardFixture::task($this->user, [
        'title' => 'T',
        'custom_attributes' => [$status->code => $statusOptionIds[0], $priority->code => $priorityOptionId],
    ]);

    ($this->dock)('saveField', ['value' => $statusOptionIds[1]], ($this->edit)($action, $status->code))->assertOk()->assertJsonPath('errors', []);

    expect($action->refresh()->action_data['custom_attributes'][$status->code])->toBe($statusOptionIds[1])
        ->and($action->action_data['custom_attributes'][$priority->code])->toBe($priorityOptionId);
});

it('closes an edit without saving and leaves the proposal untouched', function (): void {
    [$field, $optionIds] = ProposalCardFixture::seededTaskChoice($this->workspace);
    $action = ProposalCardFixture::task($this->user, ['title' => 'Keep me', 'custom_attributes' => [$field->code => $optionIds[0]]]);

    ($this->dock)('cancelField', after: ($this->edit)($action, $field->code))
        ->assertOk()
        ->assertJsonPath('state.editingFieldCode', null)
        ->assertJsonPath('openField', null);

    expect($action->refresh()->action_data['custom_attributes'][$field->code])->toBe($optionIds[0]);
});

it('edits the title in place without carrying out the proposal', function (): void {
    Bus::fake();
    $action = ProposalCardFixture::task($this->user, ['title' => 'Old Title']);

    $editing = ($this->edit)($action, 'title')
        ->assertJsonPath('state.editingFieldCode', 'title')
        ->assertJsonPath('openField.value', 'Old Title');

    ($this->dock)('saveField', ['value' => 'New Title'], $editing)->assertOk()->assertJsonPath('state.editingFieldCode', null);

    expect($action->refresh()->status)->toBe(PendingActionStatus::Pending)
        ->and($action->action_data['title'])->toBe('New Title')
        ->and(Task::query()->where('workspace_id', $this->workspace->getKey())->count())->toBe(0);
});

it('refuses a value the field cannot hold and keeps the field open and the proposal as it was', function (string $case): void {
    Bus::fake();
    [$field, $optionIds] = ProposalCardFixture::seededTaskChoice($this->workspace);

    if ($case === 'a choice of no option') {
        $action = ProposalCardFixture::task($this->user, ['title' => 'T', 'custom_attributes' => [$field->code => $optionIds[0]]]);
        [$code, $value, $error] = [$field->code, 'not-an-option-id', "custom_attributes.{$field->code}"];
    } else {
        $action = ProposalCardFixture::proposal($this->user, ['name' => 'Acme Corp', 'account_owner_id' => (string) $this->user->getKey()], ['title' => 'Create Company', 'summary' => 'Acme Corp', 'fields' => [['label' => 'Name', 'value' => 'Acme Corp']]]);
        [$code, $value, $error] = ['name', '   ', 'name'];
    }

    $before = $action->refresh()->action_data;

    ($this->dock)('saveField', ['value' => $value], ($this->edit)($action, $code))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$error]);

    expect($action->refresh()->action_data)->toBe($before)
        ->and($action->status)->toBe(PendingActionStatus::Pending);
})->with(['a choice of no option', 'an empty name']);

it('opens the title and every custom attribute a record form offers', function (): void {
    [$field] = ProposalCardFixture::seededTaskChoice($this->workspace);
    $action = ProposalCardFixture::task($this->user, ['title' => 'T', 'custom_attributes' => [$field->code => null]]);

    foreach (['title', $field->code] as $code) {
        ($this->edit)($action, $code)->assertJsonPath('state.editingFieldCode', $code);
    }
});

it('opens no file upload or record lookup custom attribute', function (): void {
    $fileField = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'task',
        'code' => 'attachment',
        'name' => 'Attachment',
        'type' => CustomAttributeType::FILE_UPLOAD->value,
        'sort_order' => 90,
        'active' => true,
        'system_defined' => false,
    ]);
    $recordField = CustomAttribute::query()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'task',
        'code' => 'related_company',
        'name' => 'Related Company',
        'type' => CustomAttributeType::RECORD->value,
        'sort_order' => 91,
        'active' => true,
        'system_defined' => false,
    ]);

    TenantContextService::setTenantId($this->workspace->getKey());

    resolve(CreateRelationshipDefinition::class)->execute(new RelationshipDefinitionData(
        code: 'task_related_company',
        fromEntityType: 'task',
        toEntityType: 'company',
        cardinality: RelationshipCardinality::ManyToOne,
        fromField: new FieldSlotData(name: 'Related Company', fieldId: $recordField->getKey()),
    ));

    $action = ProposalCardFixture::task($this->user, ['title' => 'T', 'custom_attributes' => []]);

    ($this->edit)($action, 'title')->assertJsonPath('state.editingFieldCode', 'title');

    foreach ([$fileField->code, $recordField->code] as $code) {
        ($this->edit)($action, $code)->assertJsonPath('state.editingFieldCode', null)->assertJsonPath('openField', null);
    }
});

it('shows the values a proposal stored, with codes on the rows that can be edited', function (string $kind): void {
    if ($kind === 'task') {
        [$field, $optionIds] = ProposalCardFixture::seededTaskChoice($this->workspace);
        $tool = resolve(CreateTaskTool::class);
        $records = [['title' => 'My Task', 'custom_attributes' => [$field->code => (string) $field->options->firstWhere('id', $optionIds[0])->name]]];
        [$titleLabel, $titleCode, $customCode] = ['Title', 'title', $field->code];
    } else {
        $tool = resolve(CreateCompanyTool::class);
        $records = [['name' => 'Acme Corp', 'account_owner_id' => (string) $this->user->getKey(), 'custom_attributes' => ['linkedin' => ['https://linkedin.com/company/acme']]]];
        [$titleLabel, $titleCode, $customCode] = ['Name', 'name', 'linkedin'];
    }

    $tool->setConversationId(null);
    $tool->handle(new Request(['records' => $records]));
    $action = PendingAction::query()->latest()->firstOrFail();

    $rows = collect(($this->open)($action)->json('card.steps.0.rows'));
    $stored = collect($action->display_data['fields'] ?? $action->display_data['items'][0]['fields'])
        ->reject(fn (array $row): bool => in_array($row['value'] ?? $row['new'] ?? null, [null, '', '(none)'], true));

    expect($rows->firstWhere('label', $titleLabel))->toMatchArray(['code' => $titleCode, 'canEdit' => true])
        ->and($rows->firstWhere('code', $customCode))->toMatchArray(['canEdit' => true])
        ->and($rows->pluck('label')->all())->toBe($stored->pluck('label')->all())
        ->and($rows->pluck('value')->all())->toBe($stored->pluck('value')->all())
        ->and($rows->pluck('new')->all())->toBe($stored->pluck('new')->all());

    if ($kind === 'company') {
        expect($rows->firstWhere('label', 'Account Owner'))->toMatchArray(['code' => 'account_owner_id', 'value' => $this->user->name]);
    }
})->with(['task', 'company']);

it('edits one record of a batch without touching the others', function (): void {
    Bus::fake();
    [$field, $optionIds] = ProposalCardFixture::seededTaskChoice($this->workspace);
    $action = ProposalCardFixture::batchTask($this->user, [
        ['title' => 'Task A', 'custom_attributes' => [$field->code => $optionIds[0]]],
        ['title' => 'Task B', 'custom_attributes' => [$field->code => $optionIds[0]]],
    ]);

    $editing = ($this->edit)($action, $field->code, 1)
        ->assertJsonPath('state.cursor', 1)
        ->assertJsonPath('state.editingStepId', (string) $action->getKey())
        ->assertJsonPath('openField.value', $optionIds[0]);

    ($this->dock)('saveField', ['value' => $optionIds[1]], $editing)->assertOk()->assertJsonPath('state.editingFieldCode', null);

    $records = array_values($action->refresh()->action_data['records']);

    expect($records[1]['custom_attributes'][$field->code])->toBe($optionIds[1])
        ->and($records[0]['custom_attributes'][$field->code])->toBe($optionIds[0])
        ->and($action->status)->toBe(PendingActionStatus::Pending)
        ->and(Task::query()->where('workspace_id', $this->workspace->getKey())->count())->toBe(0);
});

it('marks the row whose field is open', function (): void {
    [$field, $optionIds] = ProposalCardFixture::seededTaskChoice($this->workspace);
    $action = ProposalCardFixture::task($this->user, ['title' => 'T', 'custom_attributes' => [$field->code => $optionIds[0]]]);

    expect(collect(($this->open)($action)->json('card.steps.0.rows'))->firstWhere('code', 'title'))->toMatchArray(['canEdit' => true, 'isOpen' => false])
        ->and(collect(($this->edit)($action, 'title')->json('card.steps.0.rows'))->firstWhere('code', 'title'))->toMatchArray(['isOpen' => true]);
});

it('opens no field on an invitation', function (): void {
    (new InviteWorkspaceMemberTool)->handle(new Request([
        'records' => [['email' => 'alex@example.com', 'role' => WorkspaceRole::Admin->value]],
    ]));
    $action = PendingAction::query()->where('entity_type', 'workspace_invitations')->sole();

    expect(collect(($this->open)($action)->json('card.steps.0.rows'))->where('canEdit', true)->all())->toBe([]);

    foreach (['email', 'role'] as $code) {
        $refused = ($this->edit)($action, $code)->assertJsonPath('state.editingFieldCode', null)->assertJsonPath('state.editingStepId', null);
        ($this->dock)('saveField', ['value' => 'mallory@example.com'], $refused)->assertOk();
        $this->postJson(route('chat.proposals'), ['act' => 'saveField', 'value' => 'mallory@example.com', 'state' => [...$refused->json('state'), 'editingFieldCode' => $code, 'editingStepId' => (string) $action->getKey()]])->assertOk();
    }

    expect($action->refresh()->action_data['email'])->toBe('alex@example.com');
});

it('refuses to open a field the card does not offer for editing', function (): void {
    $action = ProposalCardFixture::task($this->user, ['title' => 'Edit me']);

    ($this->edit)($action, 'not_a_field')
        ->assertJsonPath('state.editingFieldCode', null)
        ->assertJsonPath('state.editingStepId', null)
        ->assertJsonPath('openField', null);
});
