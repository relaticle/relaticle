<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Data\ReviewSelection;
use Relaticle\ImportWizard\Enums\ReviewFilter;
use Relaticle\ImportWizard\Enums\SortDirection;
use Relaticle\ImportWizard\Enums\SortField;
use Relaticle\ImportWizard\Models\Import;

final class ImportReviewRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'column' => ['required', 'string'],
            'filter' => ['required', Rule::enum(ReviewFilter::class)],
            'search' => ['nullable', 'string', 'max:1000'],
            'sort' => ['required', Rule::enum(SortField::class)],
            'direction' => ['required', Rule::enum(SortDirection::class)],
            'page' => ['required', 'integer', 'min:1'],
        ];
    }

    public function selection(Import $import): ReviewSelection
    {
        $column = $import->getColumnMapping($this->string('column')->toString());
        abort_unless($column instanceof ColumnData, 409);

        return new ReviewSelection(
            $column,
            ReviewFilter::from($this->string('filter')->toString()),
            $this->string('search')->toString(),
            SortField::from($this->string('sort')->toString()),
            SortDirection::from($this->string('direction')->toString()),
            $this->integer('page'),
        );
    }
}
