<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Presenters;

use App\Models\User;
use App\Support\PageLinks;
use Relaticle\EmailIntegration\Data\AccessRequestListState;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Queries\AccessRequestsQuery;
use Relaticle\EmailIntegration\Services\AccessRequestOffers;

final readonly class AccessRequestRows
{
    public function __construct(private AccessRequestsQuery $requests, private AccessRequestOffers $offers) {}

    /**
     * @return array<string, mixed>
     */
    public function of(User $viewer, AccessRequestListState $state): array
    {
        $found = $this->requests->paginate($viewer, $state);

        return [...PageLinks::of($found), 'data' => array_map(fn (EmailAccessRequest $request): array => $this->row($viewer, $request, $state->isSent), $found->items())];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(User $viewer, EmailAccessRequest $request, bool $isSent): array
    {
        $needsReview = $this->offers->needsReview($request, $isSent);
        $cancels = $this->offers->cancels($request, $isSent);
        $denies = $this->offers->denies($request, $isSent);

        return [
            'id' => $request->getKey(),
            'emailId' => $request->email_id,
            'person' => ($isSent ? $request->owner : $request->requester)->name ?? __('filament/pages/email-access-requests.request.unknown_user'),
            'subject' => $request->visibleSubject($viewer),
            'context' => $request->visibleContext($viewer),
            'access' => $request->accessLabel(),
            'warning' => $this->offers->warning($request, $isSent),
            'status' => ['label' => $request->status->getLabel(), 'tone' => $request->status->getColor()],
            'requested' => ['text' => $request->created_at?->diffForHumans(), 'phone' => $request->created_at?->diffForHumans(short: true)],
            'can' => [
                'open' => $this->offers->opens($viewer, $request),
                'review' => $needsReview,
                'share' => $this->offers->shares($viewer, $request, $isSent),
                'deny' => $denies,
                'cancel' => $cancels,
                'askAgain' => $this->offers->asksAgain($viewer, $request, $isSent),
            ],
            'approval' => $request->approvalLabel(),
            'question' => match (true) {
                $cancels => $request->withdrawalQuestion($viewer),
                $denies => __('filament/pages/email-access-requests.actions.deny.modal_description', ['name' => $request->requester->name ?? __('filament/pages/email-access-requests.actions.fallback_user')]),
                default => null,
            },
        ];
    }
}
