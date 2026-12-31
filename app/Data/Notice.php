<?php

declare(strict_types=1);

namespace App\Data;

/**
 * What a member is told after an action. The Filament pages and the React ones each show it their own way.
 */
final readonly class Notice
{
    /**
     * @param  'success'|'warning'|'danger'  $status
     * @param  list<array{label: string, url: string}>  $links
     */
    public function __construct(
        public string $status,
        public string $title,
        public ?string $body = null,
        public array $links = [],
    ) {}

    public static function deletionCancelled(?SubscriptionEnding $ending): self
    {
        $title = __('workspaces.notifications.workspace_deletion_cancelled.success');

        return $ending instanceof SubscriptionEnding
            ? new self('success', $title, $ending->notice, [['label' => $ending->keepLabel, 'url' => $ending->keepUrl]])
            : new self('success', $title);
    }
}
