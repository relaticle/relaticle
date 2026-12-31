<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Queries\RecordsQuery;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Enums\RecordTab;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Relaticle\EmailIntegration\Http\ViewModels\RecordEmailsViewModel;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Queries\RecordEmailsQuery;
use Relaticle\EmailIntegration\Services\EmailPresenter;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;
use Relaticle\EmailIntegration\Services\MailboxLinks;

final readonly class RecordEmailController
{
    public function index(#[RouteParameter('records')] RecordPage $records, Request $request, #[RouteParameter('record')] string $record, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RecordsQuery $query, RecordEmailsQuery $emails, EmailPresenter $presenter, EmailVisibilityService $visibility, MailboxLinks $links, CanonicalRecordUrl $urls): JsonResponse
    {
        $request->validate(['search' => ['nullable', 'string', 'max:1000']]);

        $found = $query->find($workspace, $records->entity(), $record);
        Gate::authorize('view', $found);
        Gate::authorize('viewAny', Email::class);

        $page = $emails->paginate($user, $found, $request->string('search')->toString(), max(1, $request->integer('page', 1)));

        $tab = $urls->buildOrFail($records->entity(), $record, $workspace).'?relation='.array_search(RecordTab::Emails, $records->tabs(), true);

        return response()->json(new RecordEmailsViewModel($user, $workspace, $found, $page, $emails, $presenter, $visibility, $links, $tab));
    }
}
