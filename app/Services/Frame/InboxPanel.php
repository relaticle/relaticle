<?php

declare(strict_types=1);

namespace App\Services\Frame;

use App\Data\InboxRequest;
use App\Enums\Notifications\RequestOutcome;
use App\Filament\Pages\NotificationPreferences;
use App\Models\Notification as NotificationRow;
use App\Models\User;
use App\Models\Workspace;
use App\Support\IconPath;
use App\Support\Inbox\InboxRequests;
use App\Support\PlainText;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;

/**
 * @phpstan-type InboxAction array{label: string, url: ?string, isNewTab: bool, event: ?string, data: array<mixed>, to: ?string, marksRead: bool}
 * @phpstan-type RequestRow array{id: string, kind: string, title: string, body: ?string, image: ?string, at: string, age: string, expires: ?string, detail: string, primary: ?string, reviewEvent: ?string, outcome: ?array{label: string, icon: string, isGood: bool}}
 */
final readonly class InboxPanel
{
    private const int SHOWN = 50;

    private const array ROW_EVENTS = ['open-email-from-access-request', 'request-email-access'];

    public function __construct(private Inbox $inbox, private InboxRequests $requests) {}

    /**
     * @param  ?string  $since  the newest notification the reader has been told about
     * @return array<string, mixed>
     */
    public function props(User $user, Workspace $workspace, ?string $since = null, ?string $said = null): array
    {
        $stats = $this->inbox->stats($user, $workspace, $since);
        $pending = $this->requests->for($user, $workspace);
        $page = $this->inbox->rows($user, $workspace)->simplePaginate(self::SHOWN, page: 1);
        $rows = $page->getCollection();
        $waiting = $stats['unread'] + $pending->count();

        $this->inbox->loadPresentedRelations($rows);

        return [
            'unread' => $stats['unread'],
            'pending' => $pending->count(),
            'newest' => $stats['newest'],
            'label' => $waiting > 0
                ? trans_choice('notifications.panel.open_with_count', $waiting, ['count' => Number::format($waiting)])
                : __('notifications.panel.open'),
            'announcement' => $this->inbox->announcement($said, $since === null ? 0 : $stats['fresh']),
            'days' => $this->days($rows, $user->effectiveTimezone()),
            'older' => $page->hasMorePages() ? __('notifications.panel.footer', ['count' => self::SHOWN]) : null,
            'requests' => array_values($pending->map(fn (InboxRequest $request): array => $this->request($request))->all()),
            'history' => array_map(
                static fn (string $url, string $label): array => ['url' => $url, 'label' => $label],
                array_keys($links = $this->requests->historyLinks($workspace)),
                array_values($links),
            ),
            'settingsUrl' => NotificationPreferences::getUrl(tenant: $workspace),
            'channel' => "App.Models.User.{$user->getKey()}",
        ];
    }

    /**
     * @return RequestRow
     */
    public function request(InboxRequest $request, ?RequestOutcome $outcome = null): array
    {
        return [
            'id' => $request->id,
            'kind' => $request->kind,
            'title' => $request->title,
            'body' => $request->body,
            'image' => $request->requester instanceof User ? Filament::getUserAvatarUrl($request->requester) : null,
            'at' => $request->createdAt->toIso8601String(),
            'age' => $request->createdAt->diffForHumans(),
            'expires' => $request->expiresAt instanceof CarbonImmutable ? (string) __('notifications.panel.requests.expires', ['when' => $request->expiresAt->diffForHumans()]) : null,
            'detail' => $request->detail,
            'primary' => $request->primaryLabel,
            'reviewEvent' => $request->reviewEvent,
            'outcome' => $outcome instanceof RequestOutcome ? [
                'label' => $outcome->label(),
                'icon' => IconPath::for($outcome->icon()),
                'isGood' => $outcome === RequestOutcome::Approved,
            ] : null,
        ];
    }

    /**
     * @param  Collection<int, NotificationRow>  $rows
     * @return list<array{name: string, label: string, rows: list<array<string, mixed>>}>
     */
    private function days(Collection $rows, string $timezone): array
    {
        return array_values(collect($this->inbox->byDay($rows, $timezone))
            ->reject(static fn (array $ofDay): bool => $ofDay === [])
            ->map(fn (array $ofDay, string $day): array => [
                'name' => $day,
                'label' => __("notifications.panel.groups.{$day}"),
                'rows' => array_map($this->notification(...), $ofDay),
            ])
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function notification(NotificationRow $row): array
    {
        $presented = $this->inbox->present($row);
        $actions = collect($presented->getActions())->whereInstanceOf(Action::class)->values();
        $only = $actions->count() === 1 ? $actions->first() : null;
        $main = $actions->first(static fn (Action $action): bool => filled($action->getUrl()))
            ?? (in_array($only?->getEvent(), self::ROW_EVENTS, true) ? $only : null);
        $isHint = $main !== null && $only !== null;

        return [
            'id' => (string) $row->getKey(),
            'title' => (string) str($presented->getTitle())->sanitizeHtml(),
            'body' => filled($presented->getBody()) ? (string) str($presented->getBody())->sanitizeHtml() : null,
            'at' => $row->created_at?->toIso8601String(),
            'age' => $presented->getDate(),
            'image' => $row->actor instanceof User ? Filament::getUserAvatarUrl($row->actor) : null,
            'icon' => IconPath::for(is_string($icon = $presented->getIcon()) ? $icon : 'lucide-bell'),
            'tone' => is_string($color = $presented->getIconColor()) ? $color : 'gray',
            'isUnread' => $row->unread(),
            'main' => $main === null ? null : $this->action($main),
            'isHint' => $isHint,
            'actions' => $isHint ? [] : array_values($actions->map($this->action(...))->all()),
        ];
    }

    /**
     * @return InboxAction
     */
    private function action(Action $action): array
    {
        return [
            'label' => PlainText::of($action->getLabel()),
            'url' => $action->getUrl(),
            'isNewTab' => $action->shouldOpenUrlInNewTab(),
            'event' => $action->getEvent(),
            'data' => $action->getEventData(),
            'to' => $action->getDispatchToComponent(),
            'marksRead' => $action->shouldMarkAsRead(),
        ];
    }
}
