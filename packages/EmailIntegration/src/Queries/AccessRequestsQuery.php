<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Queries;

use App\Models\User;
use App\Support\LikePattern;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Data\AccessRequestListState;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;

final readonly class AccessRequestsQuery
{
    /**
     * @return LengthAwarePaginator<int, EmailAccessRequest>
     */
    public function paginate(User $user, AccessRequestListState $state): LengthAwarePaginator
    {
        $query = EmailAccessRequest::query()
            ->listedFor($user, $state->isSent)
            ->when($state->only !== null, static fn (Builder $query): Builder => $query->whereKey($state->only))
            ->when($state->status instanceof EmailAccessRequestStatus, static fn (Builder $query): Builder => $query->where('status', $state->status))
            ->orderBy('created_at', $state->sort ?? 'desc')
            ->orderBy('id');

        foreach (Str::of($state->search)->squish()->explode(' ')->filter(filled(...)) as $word) {
            $query->where(static fn (Builder $found): Builder => $found
                ->whereRelation($state->isSent ? 'owner' : 'requester', 'name', 'ilike', '%'.LikePattern::escape($word).'%')
                ->orWhere(static fn (Builder $about): Builder => $about->subjectContains($user, $word)));
        }

        return $query->paginate($state->perPage, page: $state->page);
    }
}
