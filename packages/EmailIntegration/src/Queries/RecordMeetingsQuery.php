<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Queries;

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Support\LikePattern;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Models\Scopes\VisibleMeetingScope;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;

/**
 * The meetings of a record a viewer may see. One that several members synced comes once, as the viewer's own copy.
 */
final readonly class RecordMeetingsQuery
{
    private const int SEARCH_WORDS = 50;

    public function __construct(private EmailVisibilityService $visibility) {}

    /**
     * @return Builder<Meeting>
     */
    public function for(User $viewer, Company|Opportunity|People $record): Builder
    {
        if ($this->visibility->hidesRecordMailbox($record)) {
            return Meeting::query()->whereRaw('0 = 1');
        }

        // Missing UIDs remain separate.
        $identity = "COALESCE('uid:' || NULLIF(meetings.ical_uid, ''), 'id:' || meetings.id)";

        return Meeting::query()->whereIn('meetings.id', $record->meetings()
            ->withGlobalScope('visible', new VisibleMeetingScope($viewer))
            ->select('meetings.id')
            ->distinct([DB::raw($identity), 'meetings.starts_at'])
            ->orderByRaw($identity)
            ->oldest('meetings.starts_at')
            ->orderByRaw('CASE WHEN meetings.connected_account_id IN (SELECT id FROM connected_accounts WHERE user_id = ?) THEN 0 ELSE 1 END', [$viewer->getKey()])
            ->orderBy('meetings.id'));
    }

    /**
     * @param  array{search: string, when: 'upcoming'|'past'|null, direction: 'asc'|'desc'}  $filters
     * @return LengthAwarePaginator<int, Meeting>
     */
    public function paginate(User $viewer, Company|Opportunity|People $record, array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        $query = $this->for($viewer, $record)->with(['attendees.contact', 'connectedAccount.user']);

        foreach (Str::of($filters['search'])->squish()->explode(' ', self::SEARCH_WORDS)->filter() as $word) {
            $query->where('meetings.title', 'ilike', '%'.LikePattern::escape($word).'%');
        }

        return $query
            ->when($filters['when'] === 'upcoming', static fn (Builder $meetings): Builder => $meetings->where('meetings.starts_at', '>=', now()))
            ->when($filters['when'] === 'past', static fn (Builder $meetings): Builder => $meetings->where('meetings.starts_at', '<', now()))
            ->orderBy('meetings.starts_at', $filters['direction'])
            ->orderBy('meetings.id')
            ->paginate($perPage, ['*'], 'page', $page);
    }
}
