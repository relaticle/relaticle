<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Models\Scopes\VisibleMeetingScope;

final readonly class ListMeetingsForDay
{
    private const string OWN_COPY_FIRST = 'CASE WHEN meetings.connected_account_id IN (SELECT id FROM connected_accounts WHERE user_id = ?) THEN 0 ELSE 1 END';

    /**
     * The first local day after $day that holds a meeting the user can see.
     */
    public function nextDayWithMeetings(User $user, CarbonImmutable $day): ?CarbonImmutable
    {
        $timezone = $user->effectiveTimezone();
        $localDay = $day->timezone($timezone)->startOfDay();
        $calendarDate = $localDay->toDateString();
        $endUtc = $localDay->endOfDay()->utc();

        $nextTimed = $this->visibleMeetings($user)
            ->where('all_day', false)
            ->where('starts_at', '>', $endUtc)
            ->reorder()
            ->oldest('starts_at')
            ->value('starts_at');

        $nextAllDay = $this->visibleMeetings($user)
            ->where('all_day', true)
            ->whereDate('starts_at', '>', $calendarDate)
            ->reorder()
            ->oldest('starts_at')
            ->value('starts_at');

        $nextDays = [];

        if ($nextTimed instanceof CarbonImmutable) {
            $nextDays[] = $nextTimed->timezone($timezone)->startOfDay();
        }

        if ($nextAllDay instanceof CarbonImmutable) {
            $nextDays[] = Date::parse($nextAllDay->utc()->toDateString(), $timezone)->startOfDay();
        }

        if ($nextDays === []) {
            return null;
        }

        usort($nextDays, fn (CarbonImmutable $left, CarbonImmutable $right): int => $left <=> $right);

        return $nextDays[0];
    }

    /**
     * @return Collection<int, Meeting>
     */
    public function execute(User $user, CarbonImmutable $day): Collection
    {
        $timezone = $user->effectiveTimezone();
        $localDay = $day->timezone($timezone)->startOfDay();
        $calendarDate = $localDay->toDateString();
        $startUtc = $localDay->utc();
        $endUtc = $localDay->endOfDay()->utc();

        $query = $this->visibleMeetings($user)
            ->where(function (Builder $query) use ($startUtc, $endUtc, $calendarDate): void {
                $query->where(function (Builder $timed) use ($startUtc, $endUtc): void {
                    $timed->where('all_day', false)
                        ->whereBetween('starts_at', [$startUtc, $endUtc]);
                })->orWhere(function (Builder $allDay) use ($calendarDate): void {
                    $allDay->where('all_day', true)
                        ->whereDate('starts_at', '<=', $calendarDate)
                        ->whereDate('ends_at', '>=', $calendarDate);
                });
            });

        $meetings = $query
            ->whereIn('meetings.id', $this->oneCopyEach($query, $user))
            ->with(['workspace', 'attendees.contact', 'connectedAccount.user'])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();

        resolve(MailboxDisplayNameDirectory::class)->primeFromMeetings($user, $meetings);

        return $meetings;
    }

    /**
     * @return Collection<int, Meeting>
     */
    public function upcoming(User $user, int $limit): Collection
    {
        return $this->nearNow($user, $limit, isUpcoming: true);
    }

    /**
     * @return Collection<int, Meeting>
     */
    public function recent(User $user, int $limit): Collection
    {
        $lastMonth = $this->nearNow($user, $limit, isUpcoming: false, startsAfter: now()->subMonth());

        return $lastMonth->count() === $limit ? $lastMonth : $this->nearNow($user, $limit, isUpcoming: false);
    }

    public function find(User $user, string $meetingId): ?Meeting
    {
        $meeting = $this->visibleMeetings($user)
            ->with(['workspace', 'attendees.contact', 'connectedAccount.user', 'people', 'companies', 'opportunities'])
            ->find($meetingId);

        if ($meeting instanceof Meeting) {
            resolve(MailboxDisplayNameDirectory::class)->primeFromMeetings($user, [$meeting]);
        }

        return $meeting;
    }

    /**
     * @return Collection<int, Meeting>
     */
    private function nearNow(User $user, int $limit, bool $isUpcoming, ?CarbonImmutable $startsAfter = null): Collection
    {
        $now = now();
        $today = $now->timezone($user->effectiveTimezone())->toDateString();

        $query = $this->visibleMeetings($user)
            ->when($startsAfter, fn (Builder $query): Builder => $query->where('starts_at', '>=', $startsAfter))
            ->where(fn (Builder $query): Builder => $query
                ->where(fn (Builder $timed): Builder => $timed->where('all_day', false)->where('ends_at', $isUpcoming ? '>' : '<=', $now))
                ->orWhere(fn (Builder $allDay): Builder => $allDay->where('all_day', true)->whereDate('ends_at', $isUpcoming ? '>=' : '<', $today)));

        return $query
            ->whereIn('meetings.id', $this->oneCopyEach($query, $user))
            ->reorder('starts_at', $isUpcoming ? 'asc' : 'desc')
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->toBase();
    }

    /**
     * One event synced from several mailboxes has a row per mailbox. The member's own copy wins.
     *
     * @param  Builder<Meeting>  $query
     * @return Builder<Meeting>
     */
    private function oneCopyEach(Builder $query, User $user): Builder
    {
        $identity = "COALESCE('uid:' || NULLIF(meetings.ical_uid, ''), 'id:' || meetings.id)";

        return (clone $query)
            ->select('meetings.id')
            ->distinct([DB::raw($identity), 'meetings.starts_at'])
            ->reorder()
            ->orderByRaw($identity)
            ->oldest('meetings.starts_at')
            ->orderByRaw(self::OWN_COPY_FIRST, [$user->getKey()])
            ->orderBy('meetings.id');
    }

    /**
     * @return Builder<Meeting>
     */
    private function visibleMeetings(User $user): Builder
    {
        return Meeting::query()
            ->withGlobalScope('visible', VisibleMeetingScope::personal($user));
    }
}
