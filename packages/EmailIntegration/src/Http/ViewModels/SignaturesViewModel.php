<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\ViewModels;

use App\Models\User;
use App\Models\Workspace;
use App\Support\Words;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Relaticle\EmailIntegration\Http\Presenters\EmailSettingsFrame;
use Relaticle\EmailIntegration\Http\Presenters\SignatureCards;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailSignature;

final readonly class SignaturesViewModel implements ProvidesInertiaProperties
{
    public function __construct(private User $user, private Workspace $workspace, private EmailSettingsFrame $frame, private SignatureCards $cards) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            ...$this->frame->of($context->request),
            'signatures' => fn (): array => $this->cards->of(EmailSignature::query()->ownedBy($this->user, $this->workspace)->with('connectedAccount')->orderBy('id')->get()),
            'mailboxes' => fn (): array => ConnectedAccount::query()->ownedBy($this->user, $this->workspace)->active()->defaultFirst()->get()
                ->map(static fn (ConnectedAccount $mailbox): array => ['value' => $mailbox->getKey(), 'label' => $mailbox->label])->all(),
            'strings' => fn (): array => [
                'signature' => Words::of('filament/pages/email-signatures'),
                'not_connected' => Words::of('filament/pages/email-accounts.not_connected.inbox'),
                ...$this->frame->words(),
            ],
        ];
    }
}
