<?php

declare(strict_types=1);

namespace App\Web\Frame\Requests;

use App\Exceptions\ReactPageException;
use Illuminate\Foundation\Http\FormRequest;

final class PageErrorRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:500'],
            'page' => ['required', 'string', 'max:100'],
            'stack' => ['required', 'string', 'max:5000'],
        ];
    }

    public function error(): ReactPageException
    {
        return new ReactPageException($this->string('message')->value(), $this->string('page')->value(), $this->string('stack')->value());
    }
}
