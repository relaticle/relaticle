<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Models\User;
use App\Services\Companies\CompaniesTable;
use App\Support\PageLinks;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Relaticle\EmailIntegration\Actions\MarkEmailAsReadAction;
use Relaticle\EmailIntegration\Enums\EmailProvider;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Queries\RecordEmailsQuery;
use Relaticle\EmailIntegration\Services\EmailPresenter;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;
use Relaticle\EmailIntegration\Support\MailboxOAuthWorkspace;

final readonly class CompanyEmailController
{
    public function __construct(
        private CompaniesTable $table,
        private RecordEmailsQuery $emails,
        private EmailPresenter $presenter,
        private EmailVisibilityService $visibility,
    ) {}

    public function index(Request $request, #[RouteParameter('company')] string $company, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['search' => ['nullable', 'string', 'max:1000']]);

        $record = $this->table->company($company);
        Gate::authorize('view', $record);
        Gate::authorize('viewAny', Email::class);

        $emails = $this->emails->paginate($user, $record, $request->string('search')->toString(), max(1, $request->integer('page', 1)));
        $hidden = $this->visibility->recordMailboxHiddenCopy($record);
        $isConnected = ConnectedAccount::hasConnectedFor($user, $this->table->workspace());

        return response()->json([
            ...PageLinks::of($emails),
            'data' => array_map(fn (Email $email): array => $this->row($user, $email), $emails->items()),
            'overview' => __('filament/pages/email-inbox.pagination.range', ['first' => $emails->firstItem() ?? 0, 'last' => $emails->lastItem() ?? 0, 'total' => $emails->total()]),
            'hidden' => $hidden,
            'canCompose' => $isConnected && $hidden === null,
            'connect' => $isConnected || $hidden !== null || $this->emails->hasAny($user, $record) ? null : $this->mailboxLinks(),
        ]);
    }

    public function show(#[RouteParameter('company')] string $company, #[RouteParameter('email')] string $email, #[CurrentUser] User $user, MarkEmailAsReadAction $markAsRead): JsonResponse
    {
        Gate::authorize('viewAny', Email::class);
        $found = $this->emails->find($user, $this->table->company($company), $email);
        abort_unless($found instanceof Email, 404);
        Gate::authorize('viewBody', $found);
        $markAsRead->execute($found->id, $user);
        $canShare = $user->can('share', $found);

        return response()->json([
            ...$this->presenter->detail($user, $found),
            'canShare' => $canShare,
            'sharingBlocked' => $canShare && $found->isSharingBlocked() ? __('filament/pages/record-emails.notifications.sharing_unavailable.title') : null,
            'requests' => $canShare ? $this->requests($found) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(User $user, Email $email): array
    {
        $row = $this->presenter->row($user, $email);
        $request = $row['request'];
        $request?->setRelation('email', $email)->setRelation('owner', $email->user);

        return [
            ...Arr::except($row, ['canAsk', 'request']),
            'ask' => $row['canAsk'] ? [
                ...$this->presenter->accessForm($user, $email),
                'request' => $request instanceof EmailAccessRequest ? ['id' => $request->id, 'level' => $request->accessLabel(), 'question' => $request->withdrawalQuestion($user)] : null,
            ] : null,
        ];
    }

    /**
     * @return array{heading: string, items: list<array<string, mixed>>}|null
     */
    private function requests(Email $email): ?array
    {
        $words = 'filament/notifications/email-access-requested';
        $requests = $email->accessRequests()->with('requester')->open()->get();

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

    /**
     * @return list<array{provider: string, label: string, icon: string, url: string}>
     */
    private function mailboxLinks(): array
    {
        $providers = array_filter(EmailProvider::cases(), static fn (EmailProvider $provider): bool => $provider->isConfigured());

        return array_values(array_map(fn (EmailProvider $provider): array => [
            'provider' => $provider->value,
            'label' => __("filament/pages/email-accounts.actions.connect_{$provider->value}"),
            'icon' => svg($provider->getIcon())->toHtml(),
            'url' => MailboxOAuthWorkspace::redirectUrl($provider->value, $this->table->workspace(), url()->previous()),
        ], $providers));
    }
}
