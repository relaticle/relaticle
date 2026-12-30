<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\ViewModels;

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Support\PageLinks;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Relations\MorphPivot;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Relaticle\EmailIntegration\Enums\EmailProvider;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Queries\RecordEmailsQuery;
use Relaticle\EmailIntegration\Services\EmailPresenter;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;
use Relaticle\EmailIntegration\Support\MailboxOAuthWorkspace;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class RecordEmailsViewModel implements Arrayable
{
    /**
     * @param  LengthAwarePaginator<int, Email&object{pivot: MorphPivot}>  $emails
     */
    public function __construct(
        private User $user,
        private Workspace $workspace,
        private Company|People|Opportunity $record,
        private LengthAwarePaginator $emails,
        private RecordEmailsQuery $query,
        private EmailPresenter $presenter,
        private EmailVisibilityService $visibility,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $hidden = $this->visibility->recordMailboxHiddenCopy($this->record);
        $isConnected = ConnectedAccount::hasConnectedFor($this->user, $this->workspace);

        return [
            ...PageLinks::of($this->emails),
            'data' => array_map($this->row(...), $this->emails->items()),
            'overview' => __('filament/pages/email-inbox.pagination.range', ['first' => $this->emails->firstItem() ?? 0, 'last' => $this->emails->lastItem() ?? 0, 'total' => $this->emails->total()]),
            'hidden' => $hidden,
            'canCompose' => $isConnected && $hidden === null,
            'connect' => $isConnected || $hidden !== null || $this->query->hasAny($this->user, $this->record) ? null : $this->mailboxLinks(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Email $email): array
    {
        $row = $this->presenter->row($this->user, $email);
        $request = $row['request'];
        $request?->setRelation('email', $email)->setRelation('owner', $email->user);

        return [
            ...Arr::except($row, ['canAsk', 'request']),
            'ask' => $row['canAsk'] ? [
                ...$this->presenter->accessForm($this->user, $email),
                'request' => $request instanceof EmailAccessRequest ? ['id' => $request->id, 'level' => $request->accessLabel(), 'question' => $request->withdrawalQuestion($this->user)] : null,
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
            'url' => MailboxOAuthWorkspace::redirectUrl($provider->value, $this->workspace, url()->previous()),
        ], $providers));
    }
}
