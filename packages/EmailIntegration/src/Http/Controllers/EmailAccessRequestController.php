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
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Relaticle\EmailIntegration\Actions\ApproveEmailAccessRequestAction;
use Relaticle\EmailIntegration\Actions\CancelEmailAccessRequestAction;
use Relaticle\EmailIntegration\Actions\DenyEmailAccessRequestAction;
use Relaticle\EmailIntegration\Actions\RequestEmailAccessAction;
use Relaticle\EmailIntegration\Enums\AccessApprovalOutcome;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Http\Presenters\AccessRequestRows;
use Relaticle\EmailIntegration\Http\Presenters\EmailSettingsFrame;
use Relaticle\EmailIntegration\Http\Requests\AccessRequestListRequest;
use Relaticle\EmailIntegration\Http\ViewModels\AccessRequestsViewModel;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Queries\OpenedEmailQuery;

final readonly class EmailAccessRequestController
{
    public function __construct(private OpenedEmailQuery $emails) {}

    public function index(AccessRequestListRequest $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, EmailSettingsFrame $frame, AccessRequestRows $rows): Response
    {
        Gate::authorize('viewAny', Email::class);

        return Inertia::render('EmailSettings/AccessRequests', new AccessRequestsViewModel($user, $workspace, $request->toState(), $frame, $rows));
    }

    public function store(Request $request, #[RouteParameter('records')] ?RecordPage $records, #[RouteParameter('record')] ?string $record, #[RouteParameter('email')] string $email, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RequestEmailAccessAction $ask): JsonResponse
    {
        $found = $this->emails->find($user, $workspace, $records?->entity(), $record, $email);
        Gate::authorize('requestAccess', $found);
        $request->validate(['tier' => ['required', Rule::enum(EmailPrivacyTier::class)]], attributes: ['tier' => Str::lcfirst(__('filament/pages/record-emails.fields.tier_requested.label'))]);

        return $ask->execute($found, $user, EmailPrivacyTier::from($request->string('tier')->toString())) instanceof EmailAccessRequest
            ? $this->done(__('filament/pages/record-emails.notifications.access_request_sent.title'))
            : $this->warn(__('filament/pages/record-emails.notifications.pending_request.title'));
    }

    public function update(Request $request, #[RouteParameter('records')] ?RecordPage $records, #[RouteParameter('record')] ?string $record, #[RouteParameter('email')] string $email, #[RouteParameter('accessRequest')] string $accessRequest, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, ApproveEmailAccessRequestAction $approve, DenyEmailAccessRequestAction $deny): JsonResponse
    {
        $found = $this->emails->find($user, $workspace, $records?->entity(), $record, $email);
        Gate::authorize('share', $found);
        $request->validate(['decision' => ['required', Rule::enum(EmailAccessRequestStatus::class)->only([EmailAccessRequestStatus::APPROVED, EmailAccessRequestStatus::DENIED])]]);
        $decision = EmailAccessRequestStatus::from($request->string('decision')->toString());
        $asked = $found->accessRequests()->with(['owner', 'requester'])->where('owner_id', $user->getKey())->open()->find($accessRequest);

        $warning = match (true) {
            ! $asked instanceof EmailAccessRequest => AccessApprovalOutcome::NoLongerPending->warning(),
            $decision === EmailAccessRequestStatus::APPROVED => $approve->execute($asked, $user)->warning(),
            default => $deny->execute($asked, $user) ? null : AccessApprovalOutcome::NoLongerPending->warning(),
        };

        return $warning === null ? $this->done(__("filament/pages/email-access-requests.notifications.{$decision->value}")) : $this->warn($warning);
    }

    public function destroy(#[RouteParameter('records')] ?RecordPage $records, #[RouteParameter('record')] ?string $record, #[RouteParameter('email')] string $email, #[RouteParameter('accessRequest')] string $accessRequest, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, CancelEmailAccessRequestAction $cancel): JsonResponse
    {
        $asked = $this->emails->find($user, $workspace, $records?->entity(), $record, $email)->accessRequests()->with('owner')->openFrom($user)->find($accessRequest);

        return $asked instanceof EmailAccessRequest && $cancel->execute($asked, $user)
            ? $this->done(__('filament/pages/email-access-requests.notifications.cancelled'))
            : $this->warn((string) AccessApprovalOutcome::NoLongerPending->warning());
    }

    private function done(string $title): JsonResponse
    {
        return response()->json(['status' => 'success', 'title' => $title]);
    }

    private function warn(string $title): JsonResponse
    {
        return response()->json(['status' => 'warning', 'title' => $title]);
    }
}
