<?php

declare(strict_types=1);

namespace Relaticle\Chat\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Relaticle\Chat\Data\ProposalDockState;
use Relaticle\Chat\Enums\ProposalDockAct;

final class ProposalDockRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'act' => ['required', Rule::enum(ProposalDockAct::class)],
            'state' => ['nullable', 'array'],
            'id' => ['nullable', 'string', 'max:36'],
            'model' => ['nullable', 'string', 'max:255'],
            'step' => ['nullable', 'string', 'max:36'],
            'steps' => ['array'],
            'steps.*' => ['string', 'max:36'],
            'index' => ['nullable', 'integer', 'min:0'],
            'code' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function act(): ProposalDockAct
    {
        return ProposalDockAct::from($this->string('act')->toString());
    }

    public function state(): ProposalDockState
    {
        return $this->filled('state') ? ProposalDockState::validateAndCreate($this->array('state')) : new ProposalDockState;
    }

    /**
     * @return list<string>
     */
    public function steps(): array
    {
        return array_values(array_filter($this->array('steps'), is_string(...)));
    }

    public function index(): ?int
    {
        return $this->filled('index') ? $this->integer('index') : null;
    }

    public function text(string $key): ?string
    {
        return $this->filled($key) ? $this->string($key)->toString() : null;
    }
}
