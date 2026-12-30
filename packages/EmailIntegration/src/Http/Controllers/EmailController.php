<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Models\User;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Relaticle\EmailIntegration\Actions\MarkEmailAsReadAction;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Services\EmailFinder;
use Relaticle\EmailIntegration\Services\EmailPresenter;

final readonly class EmailController
{
    public function __construct(private EmailFinder $emails, private EmailPresenter $presenter) {}

    public function show(Request $request, #[RouteParameter('records')] ?RecordPage $records, #[RouteParameter('record')] ?string $record, #[RouteParameter('email')] string $email, #[CurrentUser] User $user, MarkEmailAsReadAction $markAsRead): JsonResponse
    {
        $found = $this->emails->find($user, $records, $record, $email);
        Gate::authorize('viewBody', $found);
        $markAsRead->execute($found->id, $user);
        $canShare = $user->can('share', $found);

        return response()->json([
            ...$this->presenter->detail($user, $found),
            'canShare' => $canShare,
            'sharingBlocked' => $canShare && $found->isSharingBlocked() ? __('filament/pages/record-emails.notifications.sharing_unavailable.title') : null,
            'requests' => $canShare ? $this->requests($found, $request->string('request')->toString()) : null,
        ]);
    }

    /**
     * @param  string  $only  the one request under review, or an empty text for all of them
     * @return array{heading: string, items: list<array<string, mixed>>}|null
     */
    private function requests(Email $email, string $only): ?array
    {
        $words = 'filament/notifications/email-access-requested';
        $requests = $email->accessRequests()->with('requester')->open()->when($only !== '', fn (Builder $asked): Builder => $asked->whereKey($only))->get();

        return $requests->isEmpty() ? null : [
            'heading' => trans_choice('filament/pages/email-inbox.pending_access.heading', $requests->count(), ['count' => $requests->count()]),
            'items' => array_values($requests->map(static function (EmailAccessRequest $request) use ($words): array {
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
            })->all()),
        ];
    }
}
