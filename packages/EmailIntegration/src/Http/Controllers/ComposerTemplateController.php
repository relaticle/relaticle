<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Relaticle\EmailIntegration\Actions\CreateEmailTemplateAction;
use Relaticle\EmailIntegration\Data\ComposerNotice;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailTemplate;
use Relaticle\EmailIntegration\Services\ComposerClient;
use Relaticle\EmailIntegration\Services\ComposerContent;
use Relaticle\EmailIntegration\Services\EmailTemplateRenderService;

final readonly class ComposerTemplateController
{
    public function store(Request $request, #[CurrentUser] User $user, CreateEmailTemplateAction $create, ComposerContent $content, EmailTemplateRenderService $renderer, ComposerClient $client): JsonResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:'.EmailTemplate::NAME_MAX_LENGTH],
            'subject' => ['required', 'string', 'max:'.Email::SUBJECT_MAX_LENGTH],
            'body_html' => ['required', 'string'],
            'is_shared' => ['boolean'],
        ], attributes: [
            'name' => __('filament/resources/email-template.fields.name.label'),
            'subject' => __('filament/resources/email-template.fields.subject.label'),
            'body_html' => __('filament/resources/email-template.fields.body_html.label'),
        ]);

        $create->execute($user, [
            'name' => $request->string('name')->toString(),
            'subject' => $request->string('subject')->toString(),
            // Every use of the template puts the signature of that moment below it.
            'body_html' => $renderer->stripSignatureBlock($content->fromEditor($request->string('body_html')->toString())),
            'is_shared' => $request->boolean('is_shared'),
        ]);

        return response()->json(['notice' => ComposerNotice::templateCreated(), 'choices' => $client->choices($user)], 201);
    }
}
