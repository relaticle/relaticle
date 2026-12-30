<?php

declare(strict_types=1);

namespace App\Web\Records\Requests;

use App\Data\TableStateData;
use App\Services\FilterBar\FilterRules;
use Illuminate\Foundation\Http\FormRequest;

final class RecordTableRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'view' => ['nullable', 'string'],
            'page' => ['integer', 'min:1'],
            'state' => ['required', 'array'],
            'state.columns' => ['present', 'array', 'max:500'],
            'state.columns.*' => ['array:name,isToggled'],
            'state.sort' => ['nullable', 'string', 'max:5000'],
            'state.rules' => ['present', 'array', 'max:'.FilterRules::MAX_EXAMINED_RULES],
            'state.rules.*' => ['array'],
            'state.deleted' => ['nullable', 'string'],
            'state.grouping' => ['nullable', 'string', 'max:255'],
            'state.perPage' => ['nullable', 'integer'],
            'state.widths' => ['array', 'max:500'],
            'state.labels' => ['array', 'max:500'],
            'state.pinned' => ['array', 'max:500'],
            'state.pinned.*' => ['string'],
        ];
    }

    public function state(): TableStateData
    {
        return new TableStateData(
            columns: array_values($this->array('state.columns')),
            sort: $this->filled('state.sort') ? $this->string('state.sort')->toString() : null,
            filters: [
                'conditions' => ['match' => 'all', 'rules' => array_values($this->array('state.rules'))],
                'trashed' => ['value' => FilterRules::deletedValue($this->filled('state.deleted') ? $this->string('state.deleted')->toString() : null)],
            ],
            grouping: $this->filled('state.grouping') ? $this->string('state.grouping')->toString() : null,
            perPage: $this->integer('state.perPage'),
            widths: $this->array('state.widths'),
            labels: $this->array('state.labels'),
            pinned: array_values($this->array('state.pinned')),
        );
    }

    public function openViewId(): ?string
    {
        return $this->filled('view') ? $this->string('view')->toString() : null;
    }
}
