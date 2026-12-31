<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Relaticle\EmailIntegration\Models\EmailSignature;
use Relaticle\EmailIntegration\Services\ComposerContent;

/**
 * A new signature names its mailbox. A saved one stays with the mailbox it has.
 */
final class SignatureRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'mailbox' => [$this->isMethod('POST') ? 'required' : 'exclude', 'string'],
            'name' => ['required', 'string', 'max:'.EmailSignature::NAME_MAX_LENGTH],
            'content_html' => ['required', 'string'],
            'is_default' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'mailbox' => __('filament/pages/email-signatures.fields.connected_account'),
            'name' => __('filament/pages/email-signatures.fields.name'),
            'content_html' => __('filament/pages/email-signatures.fields.content'),
        ];
    }

    /**
     * @return array{name: string, content_html: string, is_default: bool}
     */
    public function signature(): array
    {
        return [
            'name' => $this->string('name')->toString(),
            'content_html' => resolve(ComposerContent::class)->fromEditor($this->string('content_html')->toString()),
            'is_default' => $this->boolean('is_default'),
        ];
    }
}
