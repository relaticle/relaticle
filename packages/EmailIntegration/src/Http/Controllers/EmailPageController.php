<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Relaticle\EmailIntegration\Http\Presenters\EmailListRows;
use Relaticle\EmailIntegration\Http\Requests\EmailPageRequest;
use Relaticle\EmailIntegration\Http\ViewModels\EmailPageViewModel;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Queries\ComposedEmailsQuery;
use Relaticle\EmailIntegration\Queries\EmailTemplatesQuery;
use Relaticle\EmailIntegration\Services\ComposerClient;
use Relaticle\EmailIntegration\Services\MailboxLinks;

final readonly class EmailPageController
{
    public function index(EmailPageRequest $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, EmailListRows $rows, ComposedEmailsQuery $emails, EmailTemplatesQuery $templates, MailboxLinks $links, ComposerClient $composer): Response
    {
        Gate::authorize('viewAny', Email::class);

        return Inertia::render('Emails/Index', new EmailPageViewModel($user, $workspace, $request->tab(), $request->toState(), $rows, $emails, $templates, $links, $composer));
    }
}
