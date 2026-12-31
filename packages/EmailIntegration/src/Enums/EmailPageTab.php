<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Enums;

use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Str;

/**
 * Top-level tabs on the email page. Each renders a nested Livewire component that
 * is also hosted by a standalone page.
 */
enum EmailPageTab: string implements HasIcon, HasLabel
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

    /** What the top bar of a phone says while rows are being ticked. */
    public function selectLabel(): string
    {
        $records = $this === self::TEMPLATES ? $this->getLabel() : __('filament/pages/email-inbox.navigation_label');

        return __('filament/panel.phone.select', ['records' => Str::lower($records)]);
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::DRAFTS => 'lucide-square-pen',
            self::OUTBOX => 'lucide-clock',
            self::TEMPLATES => 'lucide-copy',
        };
    }

    /**
     * The columns a member may sort the list by.
     *
     * @return list<string>
     */
    public function sortable(): array
    {
        return match ($this) {
            self::DRAFTS => ['updated_at'],
            self::OUTBOX => [],
            self::TEMPLATES => ['name', 'created_at'],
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
