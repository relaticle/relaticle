<?php

declare(strict_types=1);

namespace Relaticle\Chat\Livewire\Chat;

use App\Livewire\BaseLivewireComponent;
use Closure;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Relaticle\Chat\Data\ProposalDockState;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\ProposalDock;
use Relaticle\Chat\Services\ProposalDockDecisions;
use Relaticle\Chat\Services\ProposalDockView;
use Relaticle\Chat\Support\WorkspaceMembersContext;
use Relaticle\CustomAttributes\Facades\CustomAttributes;
use RuntimeException;

/**
 * The docked proposal card: the one place a chat-proposed write is decided.
 *
 * It presents a PLAN, every proposal the assistant's turn produced, in order,
 * even when that plan has a single step, which is the common case and behaves
 * exactly as it always has. A multi-step plan adds the parts a chained request
 * needs: each step's fields stay visible, a step whose dependency is still
 * pending cannot be approved alone, and one Approve resolves them in order.
 *
 * $pendingActionId anchors the plan (the id the transcript docked), while
 * $activeStepId is the step the per-record controls act on. For a one-step plan
 * they are the same id.
 */
final class ProposalCard extends BaseLivewireComponent
{
    private const array STATE = ['pendingActionId', 'activeStepId', 'model', 'cursor', 'excludedFields', 'leftOutSteps', 'leftOutRows', 'editingFieldCode', 'editingStepId', 'shownOverwrites'];

    public string $context = 'conversation';

    public ?string $pendingActionId = null;

    public ?string $activeStepId = null;

    /**
     * The composer's current model pick, mirrored from the client so a turn
     * resumed by an approval runs on the same model the user was talking to.
     * Client-writable, and deliberately so: AiModelResolver re-checks the plan
     * and availability, so the worst a forged value can do is fall back to auto.
     */
    public ?string $model = null;

    public int $cursor = 0;

    /**
     * Field codes the user unchecked on the active record: excluded from the
     * write at approval time, never persisted into the frozen action_data.
     * Client-writable by nature (checkbox state); the real guard lives in
     * PendingActionService::sanitizedExclusions(), which drops payload markers
     * and the entity's title key whatever the client sends. Reset on every
     * navigation (setActive, focusItem, prev/next, each decided item) so one
     * record's exclusions can never leak onto the next.
     *
     * @var list<string>
     */
    public array $excludedFields = [];

    /** @var list<string> */
    #[Locked]
    public array $leftOutSteps = [];

    /** @var array<string, list<int>> */
    #[Locked]
    public array $leftOutRows = [];

    /**
     * Which field is open for inline editing, and on which step. Both are set
     * together by editField() and cleared together; neither is ever written from
     * the client, so they are locked. Unlocked, a payload could name a field
     * while nulling the step and open the same Filament schema on every step
     * that owns that field code, giving one statePath several bound inputs.
     */
    #[Locked]
    public ?string $editingFieldCode = null;

    #[Locked]
    public ?string $editingStepId = null;

    /**
     * Activity ids of the overwrite warnings the last render showed. Approve refuses an
     * overwrite the user was never shown.
     *
     * @var list<string>
     */
    #[Locked]
    public array $shownOverwrites = [];

    /** @var array<string, mixed> */
    public array $data = [];

    /**
     * $initialPendingActionId lets the dock render its card in the same request
     * that renders the page, instead of empty-until-set-active: the client's
     * init dispatch of proposal:set-active still runs and re-anchors moments
     * later, so a stale or wrong id self-corrects.
     */
    public function mount(string $context = 'conversation', ?string $initialPendingActionId = null): void
    {
        $this->context = $context;

        if ($initialPendingActionId !== null) {
            $this->act(static fn (ProposalDock $dock) => $dock->show($initialPendingActionId));
        }
    }

    public function form(Schema $schema): Schema
    {
        if ($this->editingFieldCode === null) {
            return $schema->components([])->statePath('data');
        }

        return $schema
            ->components($this->componentsForField($this->editingFieldCode))
            ->statePath('data')
            ->model($this->modelClass());
    }

    public function editField(string $code, ?string $stepId = null, ?int $index = null): void
    {
        $dock = $this->dock();
        $isOpen = $dock->openField($code, $stepId, $index);
        $this->remember($dock);

        if ($isOpen) {
            $this->form->fill($this->formStateFor($dock, $code));
        }
    }

    public function saveField(): void
    {
        if ($this->editingFieldCode === null || ! $this->dock()->editedStep() instanceof PendingAction) {
            return;
        }

        $input = $this->flattenFormState($this->form->getState());

        $this->act(static fn (ProposalDock $dock) => $dock->saveField($input));
    }

    public function cancelField(): void
    {
        $this->act(static fn (ProposalDock $dock) => $dock->closeField());
    }

    /**
     * Flatten the scoped edit form state to `{code => value}` for ProposalEditor.
     * A custom attribute is nested under `custom_attributes.<code>`; lift those to the
     * top level keyed by code. Core fields are already top-level, so keep them.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function flattenFormState(array $state): array
    {
        $flattened = [];

        foreach ($state as $key => $value) {
            if ($key === 'custom_attributes' && is_array($value)) {
                foreach ($value as $code => $customValue) {
                    $flattened[$code] = $customValue;
                }

                continue;
            }

            $flattened[$key] = $value;
        }

        return $flattened;
    }

    /**
     * @return array<int, Component>
     */
    private function componentsForField(string $code): array
    {
        $pendingAction = $this->dock()->editedStep();

        if (! $pendingAction instanceof PendingAction) {
            return [];
        }

        $entity = $pendingAction->entity_type;
        $titleKey = $entity->titleKey();

        if ($code === $titleKey) {
            return [
                TextInput::make($titleKey)
                    ->label($titleKey === 'title' ? __('Title') : __('Name'))
                    ->hiddenLabel()
                    ->required(),
            ];
        }

        if ($entity === ProposalEntity::Company && $code === 'account_owner_id') {
            return [
                Select::make('account_owner_id')
                    ->label(__('Account Owner'))
                    ->hiddenLabel()
                    ->options(collect(WorkspaceMembersContext::for($this->authUser()))
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable(),
            ];
        }

        return CustomAttributes::form()
            ->forModel($this->modelClass())
            ->only([$code])
            ->values()
            ->map(fn (Field $field): Field => $field->hiddenLabel())
            // Filament's date panel cannot leave the card's scroller; the browser's picker can.
            ->map(fn (Component $field): Component => $field instanceof DateTimePicker ? $field->native() : $field)
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function formStateFor(ProposalDock $dock, string $code): array
    {
        $step = $dock->editedStep();

        if (! $step instanceof PendingAction) {
            return [];
        }

        $state = [$code => $dock->valueOf($step, $code)];

        return $step->entity_type->isCore($code) ? $state : ['custom_attributes' => $state];
    }

    /**
     * @return class-string<Model>
     */
    private function modelClass(): string
    {
        $pendingAction = $this->dock()->editedStep();

        $entityType = $pendingAction instanceof PendingAction ? $pendingAction->entity_type->value : '';

        $modelClass = Relation::getMorphedModel($entityType);

        throw_unless(
            is_string($modelClass),
            RuntimeException::class,
            "Unresolvable entity type for proposal editing: {$entityType}",
        );

        return $modelClass;
    }

    #[On('proposal:set-active')]
    public function setActive(?string $id = null, string $context = 'conversation', ?string $model = null): void
    {
        if ($context === $this->context) {
            $this->act(static fn (ProposalDock $dock) => $dock->show($id, $model));
        }
    }

    public function focusItem(string $stepId, int $index): void
    {
        $this->act(static fn (ProposalDock $dock) => $dock->focusItem($stepId, $index));
    }

    public function toggleField(string $code): void
    {
        $this->act(static fn (ProposalDock $dock) => $dock->toggleField($code));
    }

    public function toggleLeftOut(string $stepId): void
    {
        $this->act(static fn (ProposalDock $dock) => $dock->toggleLeftOut($stepId));
    }

    /**
     * @param  list<string>  $stepIds
     */
    public function keepLeftOut(array $stepIds): void
    {
        $this->act(static fn (ProposalDock $dock) => $dock->keepLeftOut($stepIds));
    }

    public function toggleLeftOutRow(string $stepId, int $index): void
    {
        $this->act(static fn (ProposalDock $dock) => $dock->toggleLeftOutRow($stepId, $index));
    }

    #[On('proposal:create-current')]
    public function createCurrentFromShortcut(string $context = 'conversation'): void
    {
        if ($context === $this->context) {
            $this->decide(static fn (ProposalDockDecisions $decisions) => $decisions->approveFromKeyboard());
        }
    }

    public function approveAll(): void
    {
        $this->decide(static fn (ProposalDockDecisions $decisions) => $decisions->approveAll());
    }

    public function approveStep(string $stepId): void
    {
        $this->decide(static fn (ProposalDockDecisions $decisions) => $decisions->approveStep($stepId));
    }

    public function approveAlways(string $stepId): void
    {
        $this->decide(static fn (ProposalDockDecisions $decisions) => $decisions->approveAlways($stepId));
    }

    public function rejectStep(string $stepId): void
    {
        $this->decide(static fn (ProposalDockDecisions $decisions) => $decisions->rejectStep($stepId));
    }

    public function discardAll(): void
    {
        $this->decide(static fn (ProposalDockDecisions $decisions) => $decisions->discardAll());
    }

    public function createCurrent(): void
    {
        $this->decide(static fn (ProposalDockDecisions $decisions) => $decisions->createCurrent());
    }

    public function discardCurrent(): void
    {
        $this->decide(static fn (ProposalDockDecisions $decisions) => $decisions->discardCurrent());
    }

    private function dock(): ProposalDock
    {
        return new ProposalDock($this->authUser(), ProposalDockState::from($this->only(self::STATE)));
    }

    private function remember(ProposalDock $dock): void
    {
        $this->fill($dock->state->toArray());

        foreach ($dock->memory->errors as $field => $message) {
            $this->addError($field, $message);
        }

        foreach ($dock->memory->events as $event) {
            $this->dispatch($event['name'], ...$event['detail'], context: $this->context);
        }
    }

    /**
     * @param  Closure(ProposalDock): mixed  $act
     */
    private function act(Closure $act): void
    {
        $dock = $this->dock();

        $act($dock);
        $this->remember($dock);
    }

    /**
     * @param  Closure(ProposalDockDecisions): mixed  $decide
     */
    private function decide(Closure $decide): void
    {
        $this->act(static fn (ProposalDock $dock) => $decide(resolve(ProposalDockDecisions::class, ['dock' => $dock])));
    }

    public function render(): View
    {
        $dock = $this->dock();
        $card = new ProposalDockView($dock)->data();

        $this->shownOverwrites = $dock->state->shownOverwrites;

        return view('chat::livewire.chat.proposal-card', $card);
    }
}
