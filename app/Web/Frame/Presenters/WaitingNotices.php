<?php

declare(strict_types=1);

namespace App\Web\Frame\Presenters;

use App\Support\PlainText;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Notifications\NotificationMailbox;

/**
 * What a Livewire page or a redirect left for the next page to say.
 */
final readonly class WaitingNotices
{
    public function __construct(private NotificationMailbox $mailbox) {}

    /**
     * @return list<array{status: string, title: string, body: ?string, links?: list<array{label: string, url: string}>}>
     */
    public function pull(): array
    {
        $this->mailbox->flush();

        return array_values(array_map(static fn (array $sent): array => self::toast(Notification::fromArray($sent)), $this->mailbox->tryPull() ?? []));
    }

    /**
     * @return array{status: string, title: string, body: ?string, links?: list<array{label: string, url: string}>}
     */
    private static function toast(Notification $notification): array
    {
        $links = collect($notification->getActions())
            ->whereInstanceOf(Action::class)
            ->filter(static fn (Action $action): bool => filled($action->getUrl()))
            ->map(static fn (Action $action): array => ['label' => PlainText::of($action->getLabel()), 'url' => (string) $action->getUrl()])
            ->all();

        return [
            'status' => $notification->getStatus() ?? 'info',
            'title' => PlainText::fromHtml((string) $notification->getTitle()),
            'body' => filled($notification->getBody()) ? PlainText::fromHtml($notification->getBody()) : null,
            ...($links === [] ? [] : ['links' => array_values($links)]),
        ];
    }
}
