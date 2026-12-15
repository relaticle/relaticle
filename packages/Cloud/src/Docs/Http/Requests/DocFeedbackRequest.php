<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Relaticle\Cloud\Marketing\Support\LocalizedUrl;

final class DocFeedbackRequest extends FormRequest
{
    /** @return array<string, array<int, ValidationRule|In|string>> */
    public function rules(): array
    {
        return [
            'path' => ['required', 'string', 'max:120'],
            'locale' => ['required', 'string', Rule::in(LocalizedUrl::locales())],
            'helpful' => ['required', 'boolean'],
            'comment' => ['nullable', 'string', 'max:500'],
        ];
    }

    // A browser counts a textarea line break as one character but submits it as CRLF.
    protected function prepareForValidation(): void
    {
        $comment = $this->input('comment');

        if (is_string($comment)) {
            $this->merge(['comment' => str_replace("\r\n", "\n", $comment)]);
        }
    }
}
