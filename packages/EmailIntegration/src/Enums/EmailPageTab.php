<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * The outgoing lists of the email page. Each renders a nested Livewire component
 * that is also hosted by a standalone page.
 */
enum EmailPageTab: string implements HasLabel
{
    case DRAFTS = 'drafts';
    case OUTBOX = 'outbox';

    public function getLabel(): string
    {
        return match ($this) {
            self::DRAFTS => __('filament/pages/email-inbox.tabs.drafts'),
            self::OUTBOX => __('filament/pages/email-inbox.tabs.outbox'),
        };
    }

    /**
     * The registered Livewire component rendering this tab's body.
     */
    public function livewireComponent(): string
    {
        return match ($this) {
            self::DRAFTS => 'email-integration.drafts-table',
            self::OUTBOX => 'email-integration.outbox-table',
        };
    }
}
