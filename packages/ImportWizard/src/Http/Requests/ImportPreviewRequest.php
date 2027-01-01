<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Relaticle\ImportWizard\Data\PreviewSelection;

final class ImportPreviewRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'link' => ['nullable', 'string'],
            'page' => ['integer', 'min:1'],
        ];
    }

    public function selection(): PreviewSelection
    {
        return new PreviewSelection($this->filled('link') ? $this->string('link')->toString() : null, $this->integer('page', 1));
    }
}
