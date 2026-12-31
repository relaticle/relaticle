<?php

declare(strict_types=1);

namespace Relaticle\Chat\Http\Presenters;

use App\Enums\CrmEntity;
use App\Models\Workspace;
use App\Rules\ValidCustomAttributes;
use App\Web\Records\Presenters\RecordForm;
use App\Web\Records\Support\RecordFormInput;
use Illuminate\Support\Facades\Validator;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\ProposalDock;

/**
 * The control the React card opens on one value of a proposal: the one a record form has for the same field.
 */
final readonly class ProposalFieldForm
{
    public function __construct(private RecordForm $form, private RecordFormInput $input) {}

    /**
     * @return array<string, mixed>|null
     */
    public function open(ProposalDock $dock): ?array
    {
        [$step, $entity, $code] = $this->opened($dock);

        if (! $step instanceof PendingAction || ! $entity instanceof CrmEntity || $code === null) {
            return null;
        }

        return $this->form->control(
            $entity,
            $this->workspace($dock),
            $dock->user,
            $step->entity_type->isCore($code) ? $code : "custom_attributes.{$code}",
            $dock->valueOf($step, $code),
        );
    }

    /**
     * The value in the shape a proposal stores, or a validation error for the control.
     *
     * @return array<string, mixed>
     */
    public function read(ProposalDock $dock, mixed $value): array
    {
        [$step, $entity, $code] = $this->opened($dock);

        if (! $step instanceof PendingAction || ! $entity instanceof CrmEntity || $code === null) {
            return [];
        }

        if ($step->entity_type->isCore($code)) {
            return Validator::make([$code => $value], [
                $code => $code === $step->entity_type->titleKey() ? ['required', 'string', 'max:255'] : ['nullable', 'string'],
            ])->validate();
        }

        $workspace = $this->workspace($dock);
        $definitions = $this->form->shown($workspace, $entity)->where('code', $code)->keyBy('code');
        $values = $this->input->read($entity, $workspace, $dock->user, $definitions, [$code => $value]);

        Validator::make(
            ['custom_attributes' => $values],
            new ValidCustomAttributes((string) $workspace->getKey(), $entity->value, definitions: $definitions)->toRules($values),
            attributes: $this->input->names($definitions),
        )->validate();

        return $values;
    }

    /**
     * @return array{PendingAction|null, CrmEntity|null, string|null}
     */
    private function opened(ProposalDock $dock): array
    {
        $step = $dock->editedStep();

        return [$step, $step instanceof PendingAction ? CrmEntity::tryFrom($step->entity_type->value) : null, $dock->state->editingFieldCode];
    }

    private function workspace(ProposalDock $dock): Workspace
    {
        $dock->ensureTenantContext();

        return $dock->user->currentWorkspace;
    }
}
