<?php

declare(strict_types=1);

namespace App\Web\Attributes\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Only the shape of the form. What an attribute may hold is the business of its actions.
 */
final class AttributeRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $isNew = $this->isMethod('POST');

        return [
            'name' => [...$isNew ? [] : ['sometimes'], 'required', 'string'],
            'type' => [$isNew ? 'required' : 'sometimes', 'string'],
            'settings' => ['array'],
            'settings.additional' => ['array'],
            'relationship' => ['array'],
            'relationship.target_entity_type' => ['nullable', 'string'],
            'relationship.cardinality' => ['nullable', 'string'],
            'relationship.paired_field_name' => ['nullable', 'string'],
            'options' => ['array', 'list'],
            'options.*' => ['array'],
            'options.*.id' => ['nullable', 'string'],
            'options.*.was' => ['nullable', 'string'],
            'options.*.name' => ['nullable', 'string'],
            'options.*.settings' => ['array'],
            'options.*.settings.color' => ['nullable', 'string'],
            'options.*.settings.category' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toData(): array
    {
        $this->validated();

        return $this->only(['name', 'type', 'settings', 'relationship', 'options']);
    }
}
