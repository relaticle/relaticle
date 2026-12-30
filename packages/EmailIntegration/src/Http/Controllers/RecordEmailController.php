<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Domain\Records\Support\RecordTable;
use App\Models\User;
use App\Support\PageLinks;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Relaticle\EmailIntegration\Enums\EmailProvider;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Queries\RecordEmailsQuery;
use Relaticle\EmailIntegration\Services\EmailPresenter;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;
use Relaticle\EmailIntegration\Support\MailboxOAuthWorkspace;

final readonly class RecordEmailController
{
    public function __construct(
        private RecordTable $table,
        private RecordEmailsQuery $emails,
        private EmailPresenter $presenter,
        private EmailVisibilityService $visibility,
    ) {}

    public function index(#[RouteParameter('records')] RecordPage $records, Request $request, #[RouteParameter('record')] string $record, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['search' => ['nullable', 'string', 'max:1000']]);

        $found = $this->table->record($records, $record);
        Gate::authorize('view', $found);
        Gate::authorize('viewAny', Email::class);

        $emails = $this->emails->paginate($user, $found, $request->string('search')->toString(), max(1, $request->integer('page', 1)));
        $hidden = $this->visibility->recordMailboxHiddenCopy($found);
        $isConnected = ConnectedAccount::hasConnectedFor($user, $this->table->workspace());

        return response()->json([
            ...PageLinks::of($emails),
            'data' => array_map(fn (Email $email): array => $this->row($user, $email), $emails->items()),
            'overview' => __('filament/pages/email-inbox.pagination.range', ['first' => $emails->firstItem() ?? 0, 'last' => $emails->lastItem() ?? 0, 'total' => $emails->total()]),
            'hidden' => $hidden,
            'canCompose' => $isConnected && $hidden === null,
            'connect' => $isConnected || $hidden !== null || $this->emails->hasAny($user, $found) ? null : $this->mailboxLinks(),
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
