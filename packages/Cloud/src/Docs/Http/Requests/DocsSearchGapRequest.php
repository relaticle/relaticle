<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Relaticle\Cloud\Marketing\Support\LocalizedUrl;

final class DocsSearchGapRequest extends FormRequest
{
    /** @return array<string, array<int, ValidationRule|In|string>> */
    public function rules(): array
    {
        return [
            'query' => ['required', 'string', 'max:500'],
            'locale' => ['required', 'string', Rule::in(LocalizedUrl::locales())],
        ];
    }
}
