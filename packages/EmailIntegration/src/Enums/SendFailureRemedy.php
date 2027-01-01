<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Enums;

use App\Contracts\Billing;
use App\Contracts\Entitlements;
use App\Models\Workspace;
use Relaticle\EmailIntegration\Models\ConnectedAccount;

enum SendFailureRemedy: string
{
    case Retry = 'retry';

    case Reconnect = 'reconnect';

    case Subscribe = 'subscribe';

    public static function for(Workspace $workspace, ?ConnectedAccount $account): self
    {
        if (! resolve(Entitlements::class)->allowsAccess($workspace->loadMissing('subscriptions'))) {
            return self::Subscribe;
        }

        if ($account?->isSendable() !== true) {
            return self::Reconnect;
        }

        return self::Retry;
    }

    public function url(Workspace $workspace): ?string
    {
        return match ($this) {
            self::Retry => route('app.email', ['workspace' => $workspace, 'tab' => EmailPageTab::OUTBOX->value, 'tableFilters' => ['status_tab' => ['value' => OutboxTab::FAILED->value]]]),
            self::Reconnect => route('app.workspace.email', $workspace),
            self::Subscribe => resolve(Billing::class)->url($workspace),
        };
    }
}
