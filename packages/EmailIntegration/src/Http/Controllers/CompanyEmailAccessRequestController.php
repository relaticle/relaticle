<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Models\User;
use App\Services\Companies\CompaniesTable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Relaticle\EmailIntegration\Actions\ApproveEmailAccessRequestAction;
use Relaticle\EmailIntegration\Actions\CancelEmailAccessRequestAction;
use Relaticle\EmailIntegration\Actions\DenyEmailAccessRequestAction;
use Relaticle\EmailIntegration\Actions\RequestEmailAccessAction;
use Relaticle\EmailIntegration\Enums\AccessApprovalOutcome;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Queries\RecordEmailsQuery;

final readonly class CompanyEmailAccessRequestController
{
    public function __construct(
        private CompaniesTable $table,
        private RecordEmailsQuery $emails,
    ) {}

    public function store(Request $request, #[RouteParameter('company')] string $company, #[RouteParameter('email')] string $email, #[CurrentUser] User $user, RequestEmailAccessAction $ask): JsonResponse
    {
        $found = $this->email($user, $company, $email);
        Gate::authorize('requestAccess', $found);
        $request->validate(['tier' => ['required', Rule::enum(EmailPrivacyTier::class)]], attributes: ['tier' => Str::lcfirst(__('filament/pages/record-emails.fields.tier_requested.label'))]);

        return $ask->execute($found, $user, EmailPrivacyTier::from($request->string('tier')->toString())) instanceof EmailAccessRequest
            ? $this->done(__('filament/pages/record-emails.notifications.access_request_sent.title'))
            : $this->warn(__('filament/pages/record-emails.notifications.pending_request.title'));
    }

    public function update(Request $request, #[RouteParameter('company')] string $company, #[RouteParameter('email')] string $email, #[RouteParameter('accessRequest')] string $accessRequest, #[CurrentUser] User $user, ApproveEmailAccessRequestAction $approve, DenyEmailAccessRequestAction $deny): JsonResponse
    {
        $found = $this->email($user, $company, $email);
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

    public function destroy(#[RouteParameter('company')] string $company, #[RouteParameter('email')] string $email, #[RouteParameter('accessRequest')] string $accessRequest, #[CurrentUser] User $user, CancelEmailAccessRequestAction $cancel): JsonResponse
    {
        $asked = $this->email($user, $company, $email)->accessRequests()->with('owner')->openFrom($user)->find($accessRequest);

        return $asked instanceof EmailAccessRequest && $cancel->execute($asked, $user)
            ? $this->done(__('filament/pages/email-access-requests.notifications.cancelled'))
            : $this->warn((string) AccessApprovalOutcome::NoLongerPending->warning());
    }

    private function email(User $user, string $company, string $id): Email
    {
        Gate::authorize('viewAny', Email::class);
        $email = $this->emails->find($user, $this->table->company($company), $id);
        abort_unless($email instanceof Email, 404);

        return $email;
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
