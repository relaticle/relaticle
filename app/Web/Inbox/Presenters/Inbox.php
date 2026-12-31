<?php

declare(strict_types=1);

namespace App\Web\Inbox\Presenters;

use App\Models\Notification as NotificationRow;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\InboxNotification;
use App\Support\PlainText;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Notifications\DatabaseNotification;

final readonly class Inbox
{
    /**
     * @return MorphMany<NotificationRow, User>
     */
    public function rows(User $user, ?Workspace $workspace): MorphMany
    {
        return $user->notifications()->visibleIn($workspace)->orderByDesc('id');
    }

    /**
     * @return array{unread: int, fresh: int, newest: ?string}
     */
    public function stats(User $user, ?Workspace $workspace, ?string $since): array
    {
        $stats = $this->rows($user, $workspace)
            ->reorder()
            ->toBase()
            ->selectRaw(
                'count(*) filter (where read_at is null) as unread, count(*) filter (where read_at is null and created_at > ?) as fresh, max(created_at) as newest',
                [$since],
            )
            ->first();

        return [
            'unread' => (int) $stats?->unread,
            'fresh' => (int) $stats?->fresh,
            'newest' => is_string($stats?->newest) ? $stats->newest : null,
        ];
    }

    public function present(DatabaseNotification $notification): FilamentNotification
    {
        $type = $notification->type;
        $isOurs = $notification instanceof NotificationRow && $notification->reason !== null && is_subclass_of($type, InboxNotification::class);

        return ($isOurs ? $type::present($notification) : FilamentNotification::fromDatabase($notification))
            ->date($notification->getAttributeValue('created_at')->diffForHumans());
    }

    public function plainText(NotificationRow $row): string
    {
        $presented = $this->present($row);

        return collect([$presented->getTitle(), $presented->getBody()])
            ->filter()
            ->map(PlainText::fromHtml(...))
            ->implode('. ');
    }

    public function announcement(?string $said, int $newCount): ?string
    {
        $text = collect([
            $said,
            $newCount > 0 ? trans_choice('notifications.panel.announce', $newCount, ['count' => $newCount]) : null,
        ])->filter()->implode(' ');

        return $text === '' ? null : $text;
    }

    /**
     * @param  EloquentCollection<int, NotificationRow>  $rows
     */
    public function loadPresentedRelations(EloquentCollection $rows): void
    {
        $rows->load(['actor', 'workspace', 'subject']);

        $rows->groupBy('type')->each(function (EloquentCollection $ofType, string $type): void {
            if (! is_subclass_of($type, InboxNotification::class) || $type::presentingRelations() === []) {
                return;
            }

            new EloquentCollection($ofType->pluck('subject')->filter()->values()->all())->loadMissing($type::presentingRelations());
        });
    }

    /**
     * @param  iterable<NotificationRow>  $rows
     * @return array{today: list<NotificationRow>, yesterday: list<NotificationRow>, earlier: list<NotificationRow>}
     */
    public function byDay(iterable $rows, string $timezone): array
    {
        $startOfToday = today($timezone);
        $startOfYesterday = $startOfToday->subDay();
        $groups = ['today' => [], 'yesterday' => [], 'earlier' => []];

        foreach ($rows as $row) {
            $createdAt = $row->created_at;

            $groups[match (true) {
                $createdAt === null || $createdAt->greaterThanOrEqualTo($startOfToday) => 'today',
                $createdAt->greaterThanOrEqualTo($startOfYesterday) => 'yesterday',
                default => 'earlier',
            }][] = $row;
        }

        return $groups;
    }
}
