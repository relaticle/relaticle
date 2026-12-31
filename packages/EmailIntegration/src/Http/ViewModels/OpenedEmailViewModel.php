<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\ViewModels;

use App\Models\User;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Builder;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Services\EmailPresenter;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class OpenedEmailViewModel implements Arrayable
{
    /**
     * @param  string  $request  the one request under review, or an empty text for all of them
     */
    public function __construct(private User $user, private Email $email, private string $request, private EmailPresenter $presenter) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $canShare = $this->user->can('share', $this->email);

        return [
            ...$this->presenter->detail($this->user, $this->email),
            'canShare' => $canShare,
            'sharingBlocked' => $canShare && $this->email->isSharingBlocked() ? __('filament/pages/record-emails.notifications.sharing_unavailable.title') : null,
            'requests' => $canShare ? $this->requests() : null,
        ];
    }

    /**
     * @return array{heading: string, items: list<array<string, mixed>>}|null
     */
    private function requests(): ?array
    {
        $requests = $this->email->accessRequests()->with('requester')->open()->when($this->request !== '', fn (Builder $asked): Builder => $asked->whereKey($this->request))->get();

        return $requests->isEmpty() ? null : [
            'heading' => trans_choice('filament/pages/email-inbox.pending_access.heading', $requests->count(), ['count' => $requests->count()]),
            'items' => array_values($requests->map($this->request(...))->all()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function request(EmailAccessRequest $request): array
    {
        $words = 'filament/notifications/email-access-requested';
        $name = $request->requester->name ?? __('filament/pages/email-inbox.pending_access.unknown_user');

        return [
            'id' => $request->id,
            'name' => $name,
            'level' => $request->accessLabel(),
            'canShare' => $request->requester instanceof User,
            'share' => __($words.($request->requiresReview() ? '.share_email' : '.share')),
            'shareWith' => __("{$words}.share_{$request->tier_requested}", ['name' => $name]),
            'denyFrom' => __("{$words}.deny_request", ['name' => $name]),
            'question' => __('filament/pages/email-access-requests.actions.deny.modal_description', ['name' => $name]),
        ];
    }
}
