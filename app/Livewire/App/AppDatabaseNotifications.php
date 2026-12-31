<?php

declare(strict_types=1);

namespace App\Livewire\App;

use App\Actions\Notifications\ArchiveNotification;
use App\Data\InboxRequest;
use App\Domain\Inbox\Actions\DecideInboxRequest;
use App\Enums\Notifications\RequestOutcome;
use App\Filament\Pages\NotificationPreferences;
use App\Models\Notification as NotificationRow;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\Inbox\InboxRequests;
use App\Web\Inbox\Presenters\Inbox;
use Carbon\CarbonImmutable;
use Filament\Livewire\DatabaseNotifications;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

final class AppDatabaseNotifications extends DatabaseNotifications
{
    /** @var array<string, array{outcome: string, title: string, body: ?string, avatar: ?string, created_at: string}> */
    #[Locked]
    public array $decidedRequests = [];

    #[Locked]
    public ?string $announcedThrough = null;

    private ?string $announcement = null;

    public function mount(): void
    {
        $this->announcedThrough = $this->inboxStats()['newest'];
    }

    public function getTrigger(): View
    {
        return view('filament.app.notifications-trigger');
    }

    public function placeholder(): string
    {
        $workspace = resolve(CurrentWorkspace::class)->get();

        return '<div>'.$this->getTrigger()->with([
            'unreadNotificationsCount' => $this->getUnreadNotificationsCount(),
            'pendingRequestsCount' => $workspace instanceof Workspace ? resolve(InboxRequests::class)->countFor($this->requireUser(), $workspace) : 0,
            'isPlaceholder' => true,
        ])->render().'</div>';
    }

    /** @return MorphMany<NotificationRow, User> */
    public function getNotificationsQuery(): MorphMany
    {
        return resolve(Inbox::class)->rows($this->requireUser(), resolve(CurrentWorkspace::class)->get());
    }

    public function archiveNotification(string $id): void
    {
        abort_unless(Str::isUuid($id), 404);

        $row = $this->getNotificationsQuery()->findOrFail($id);

        resolve(ArchiveNotification::class)->execute($this->requireUser(), $row);

        $this->announcement = __('notifications.panel.announcements.archived', ['title' => resolve(Inbox::class)->plainText($row)]);
    }

    public function clearNotifications(): void
    {
        $archive = resolve(ArchiveNotification::class);
        $user = $this->requireUser();

        foreach ($this->getNotificationsQuery()->get() as $row) {
            $archive->execute($user, $row);
        }
    }

    #[On('notificationClosed')]
    public function removeNotification(string $id): void
    {
        if (! Str::isUuid($id)) {
            return;
        }

        $row = $this->getNotificationsQuery()->whereKey($id)->first();

        if (! $row instanceof NotificationRow) {
            return;
        }

        resolve(ArchiveNotification::class)->execute($this->requireUser(), $row);
    }

    public function forgetDecidedRequests(): void
    {
        $this->decidedRequests = [];
    }

    public function approveRequest(string $kind, string $id): void
    {
        $this->decideRequest($kind, $id, RequestOutcome::Approved);
    }

    public function denyRequest(string $kind, string $id): void
    {
        $this->decideRequest($kind, $id, RequestOutcome::Denied);
    }

    public function render(): View
    {
        $user = $this->requireUser();
        $workspace = resolve(CurrentWorkspace::class)->get();
        $notifications = $this->getNotifications();
        $stats = $this->inboxStats();
        $unreadCount = $stats['unread'];
        $pending = $workspace instanceof Workspace ? resolve(InboxRequests::class)->for($user, $workspace) : new Collection;

        /** @var EloquentCollection<int, NotificationRow> $rows */
        $rows = $notifications instanceof Paginator ? new EloquentCollection($notifications->items()) : $notifications;
        $inbox = resolve(Inbox::class);

        $inbox->loadPresentedRelations($rows);

        return view('livewire.app.database-notifications', [
            'groups' => $inbox->byDay($rows, $user->effectiveTimezone()),
            'present' => $inbox->present(...),
            'requests' => $this->requestRows($pending),
            'historyLinks' => $workspace instanceof Workspace ? resolve(InboxRequests::class)->historyLinks($workspace) : [],
            'unreadCount' => $unreadCount,
            'pendingCount' => $pending->count(),
            'announcement' => $inbox->announcement($this->announcement, $this->takeNewCount($stats)),
            'hasOlderNotifications' => $notifications instanceof Paginator && $notifications->hasMorePages(),
            'pageSize' => $notifications instanceof Paginator ? $notifications->perPage() : null,
            'settingsUrl' => $workspace instanceof Workspace ? NotificationPreferences::getUrl(tenant: $workspace) : null,
        ]);
    }

    private function decideRequest(string $kind, string $id, RequestOutcome $outcome): void
    {
        $user = $this->requireUser();
        $workspace = resolve(CurrentWorkspace::class)->get();

        abort_unless($workspace instanceof Workspace, 404);

        $answer = resolve(DecideInboxRequest::class)->execute($user, $workspace, $kind, $id, $outcome);

        $this->dispatch('inbox-requests:changed');

        if ($answer === null) {
            return;
        }

        [$request, $recorded] = $answer;

        $this->announcement = $recorded->announcement($request->title);

        $this->decidedRequests[$id] = [
            'outcome' => $recorded->value,
            'title' => $request->title,
            'body' => $request->body,
            'avatar' => $request->requester instanceof User ? filament()->getUserAvatarUrl($request->requester) : null,
            'created_at' => $request->createdAt->toIso8601String(),
        ];
    }

    private function requireUser(): User
    {
        $user = $this->getUser();

        abort_unless($user instanceof User, 401);

        return $user;
    }

    /** @param  array{unread: int, fresh: int, newest: ?string}  $stats */
    private function takeNewCount(array $stats): int
    {
        $new = $this->announcedThrough === null ? $stats['unread'] : $stats['fresh'];

        $this->announcedThrough = $stats['newest'];

        return $new;
    }

    /** @return array{unread: int, fresh: int, newest: ?string} */
    private function inboxStats(): array
    {
        return resolve(Inbox::class)->stats($this->requireUser(), resolve(CurrentWorkspace::class)->get(), $this->announcedThrough);
    }

    /**
     * @param  Collection<int, InboxRequest>  $pending
     * @return array<int, array{
     *     id: string,
     *     kind: string,
     *     title: string,
     *     body: ?string,
     *     avatar: ?string,
     *     createdAt: CarbonImmutable,
     *     expiresAt: ?CarbonImmutable,
     *     detail: string,
     *     primaryLabel: ?string,
     *     reviewEvent: ?string,
     *     outcome: ?RequestOutcome
     * }>
     */
    private function requestRows(Collection $pending): array
    {
        $rows = $pending
            ->map(fn (InboxRequest $request): array => [
                'id' => $request->id,
                'kind' => $request->kind,
                'title' => $request->title,
                'body' => $request->body,
                'avatar' => $request->requester instanceof User ? filament()->getUserAvatarUrl($request->requester) : null,
                'createdAt' => $request->createdAt,
                'expiresAt' => $request->expiresAt,
                'detail' => $request->detail,
                'primaryLabel' => $request->primaryLabel,
                'reviewEvent' => $request->reviewEvent,
                'outcome' => null,
            ]);

        $decided = collect($this->decidedRequests)
            ->reject(fn (array $row, string $id): bool => $pending->contains('id', $id))
            ->map(fn (array $row, string $id): array => [
                'id' => $id,
                'kind' => '',
                'title' => $row['title'],
                'body' => $row['body'],
                'avatar' => $row['avatar'],
                'createdAt' => CarbonImmutable::parse($row['created_at']),
                'expiresAt' => null,
                'detail' => '',
                'primaryLabel' => null,
                'reviewEvent' => null,
                'outcome' => RequestOutcome::tryFrom($row['outcome']),
            ]);

        return $rows->concat($decided)->sortByDesc('createdAt')->values()->all();
    }
}
