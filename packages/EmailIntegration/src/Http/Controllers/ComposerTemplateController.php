<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Domain\Records\Support\RecordTable;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Relaticle\EmailIntegration\Actions\CreateEmailTemplateAction;
use Relaticle\EmailIntegration\Actions\DeleteEmailTemplatesAction;
use Relaticle\EmailIntegration\Actions\UpdateEmailTemplate;
use Relaticle\EmailIntegration\Data\ComposerNotice;
use Relaticle\EmailIntegration\Http\Requests\EmailTemplateRequest;
use Relaticle\EmailIntegration\Http\ViewModels\EmailTemplateFormViewModel;
use Relaticle\EmailIntegration\Queries\EmailTemplatesQuery;
use Relaticle\EmailIntegration\Services\ComposerClient;
use Relaticle\EmailIntegration\Services\ComposerContent;

final readonly class ComposerTemplateController
{
    public function __construct(private EmailTemplatesQuery $templates) {}

    public function store(EmailTemplateRequest $request, #[CurrentUser] User $user, CreateEmailTemplateAction $create, ComposerClient $client): JsonResponse
    {
        $create->execute($user, $request->template());

        return response()->json(['notice' => ComposerNotice::templateCreated(), 'choices' => $client->choices($user)], 201);
    }

    public function edit(#[RouteParameter('template')] string $template, #[CurrentUser] User $user, ComposerContent $content): JsonResponse
    {
        $found = $this->templates->find($user, $template);
        Gate::authorize('update', $found);

        return response()->json(new EmailTemplateFormViewModel($user, $found, $content));
    }

    public function update(EmailTemplateRequest $request, #[RouteParameter('template')] string $template, #[CurrentUser] User $user, UpdateEmailTemplate $update): JsonResponse
    {
        $update->execute($user, $this->templates->find($user, $template), $request->template());

        return response()->json(new ComposerNotice('success', __('filament-actions::edit.single.notifications.saved.title')));
    }

    public function destroy(Request $request, #[CurrentUser] User $user, DeleteEmailTemplatesAction $delete): JsonResponse
    {
        $request->validate(['ids' => ['required', 'array', 'max:'.RecordTable::MAX_SELECTED], 'ids.*' => ['string']]);

        $found = $this->templates->findMany($user, $request->array('ids'));

        return response()->json(ComposerNotice::templatesDeleted($delete->execute($user, $found), $found->count()));
    }
}
