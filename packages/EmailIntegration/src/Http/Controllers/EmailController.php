<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Relaticle\EmailIntegration\Actions\MarkEmailAsReadAction;
use Relaticle\EmailIntegration\Http\ViewModels\OpenedEmailViewModel;
use Relaticle\EmailIntegration\Queries\OpenedEmailQuery;
use Relaticle\EmailIntegration\Services\EmailPresenter;

final readonly class EmailController
{
    public function show(Request $request, #[RouteParameter('records')] ?RecordPage $records, #[RouteParameter('record')] ?string $record, #[RouteParameter('email')] string $email, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, OpenedEmailQuery $emails, MarkEmailAsReadAction $markAsRead, EmailPresenter $presenter): JsonResponse
    {
        $found = $emails->find($user, $workspace, $records?->entity(), $record, $email);
        Gate::authorize('viewBody', $found);
        $markAsRead->execute($found->id, $user);

        return response()->json(new OpenedEmailViewModel($user, $found, $request->string('request')->toString(), $presenter));
    }
}
