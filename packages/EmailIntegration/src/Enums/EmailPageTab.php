<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Top-level tabs on the email page. Each renders a nested Livewire component that
 * is also hosted by a standalone page.
 */
enum EmailPageTab: string implements HasLabel
{
    case DRAFTS = 'drafts';
    case OUTBOX = 'outbox';
    case TEMPLATES = 'templates';

    public function getLabel(): string
    {
        return match ($this) {
            self::DRAFTS => __('filament/pages/email-inbox.tabs.drafts'),
            self::OUTBOX => __('filament/pages/email-inbox.tabs.outbox'),
            self::TEMPLATES => __('filament/pages/email-inbox.tabs.templates'),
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
            self::TEMPLATES => 'email-integration.templates-table',
        };
    }
}
