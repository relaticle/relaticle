<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailTemplate;
use Relaticle\EmailIntegration\Services\ComposerContent;
use Relaticle\EmailIntegration\Services\EmailTemplateRenderService;

final class EmailTemplateRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.EmailTemplate::NAME_MAX_LENGTH],
            'subject' => ['required', 'string', 'max:'.Email::SUBJECT_MAX_LENGTH],
            'body_html' => ['required', 'string'],
            'is_shared' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('filament/resources/email-template.fields.name.label'),
            'subject' => __('filament/resources/email-template.fields.subject.label'),
            'body_html' => __('filament/resources/email-template.fields.body_html.label'),
        ];
    }

    /**
     * @return array{name: string, subject: string, body_html: string, is_shared: bool}
     */
    public function template(): array
    {
        $body = resolve(ComposerContent::class)->fromEditor($this->string('body_html')->toString());

        return [
            'name' => $this->string('name')->toString(),
            'subject' => $this->string('subject')->toString(),
            // Every use of the template puts the signature of that moment below it.
            'body_html' => resolve(EmailTemplateRenderService::class)->stripSignatureBlock($body),
            'is_shared' => $this->boolean('is_shared'),
        ];
    }
}
