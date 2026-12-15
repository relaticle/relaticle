<?php

declare(strict_types=1);

namespace Relaticle\Cloud\SelfHosted\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateCheckRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'instance_id' => ['required', 'uuid'],
            'version' => ['required', 'string', 'max:32', 'regex:/^(\d+\.\d+\.\d+|[a-z0-9][a-z0-9.-]*)$/'],
        ];
    }
}
