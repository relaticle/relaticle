<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Queries;

use App\Models\User;
use App\Support\LikePattern;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Data\EmailListState;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\Email;

final readonly class ComposedEmailsQuery
{
    public function draft(User $user, string $id): ?Email
    {
        return Email::query()
            ->composedBy($user)
            ->where('status', EmailStatus::DRAFT)
            ->whereKey($id)
            ->first();
    }

    public function outbox(User $user, string $id): ?Email
    {
        return Email::query()
            ->composedBy($user)
            ->whereNot('status', EmailStatus::DRAFT)
            ->whereKey($id)
            ->first();
    }

    /**
     * @param  array<int, string>  $ids
     * @return Collection<int, Email>
     */
    public function outboxMany(User $user, array $ids): Collection
    {
        return Email::query()
            ->composedBy($user)
            ->whereNot('status', EmailStatus::DRAFT)
            ->whereKey($ids)
            ->get();
    }

    /**
     * @return LengthAwarePaginator<int, Email>
     */
    public function paginateDrafts(User $user, EmailListState $state): LengthAwarePaginator
    {
        return $this->drafts($user, $state)
            ->with('participants')
            ->orderBy('updated_at', $state->sort['direction'] ?? 'desc')
            ->orderBy('id')
            ->paginate($state->perPage, page: $state->page);
    }

    /**
     * @return list<string>
     */
    public function draftIds(User $user, EmailListState $state, int $limit): array
    {
        return array_values($this->drafts($user, $state)->limit($limit)->pluck('id')->all());
    }

    public function countDrafts(User $user): int
    {
        return Email::query()->draftedBy($user)->count();
    }

    /**
     * @return LengthAwarePaginator<int, Email>
     */
    public function paginateOutbox(User $user, EmailListState $state): LengthAwarePaginator
    {
        return $this->outboxed($user, $state)
            ->with('participants')
            ->orderBy('id')
            ->paginate($state->perPage, page: $state->page);
    }

    /**
     * @return list<string>
     */
    public function outboxIds(User $user, EmailListState $state, int $limit): array
    {
        return array_values($this->outboxed($user, $state)->limit($limit)->pluck('id')->all());
    }

    /** What still waits to go out, scheduled or not. */
    public function countWaiting(User $user): int
    {
        return Email::query()->composedBy($user)->where('status', EmailStatus::QUEUED)->count();
    }

    /**
     * @return Builder<Email>
     */
    private function drafts(User $user, EmailListState $state): Builder
    {
        return $this->withSubject(Email::query()->draftedBy($user), $state->search);
    }

    /**
     * @return Builder<Email>
     */
    private function outboxed(User $user, EmailListState $state): Builder
    {
        return $this->withSubject(Email::query()->composedBy($user)->inOutboxTab($state->status), $state->search);
    }

    /**
     * @param  Builder<Email>  $query
     * @return Builder<Email>
     */
    private function withSubject(Builder $query, string $search): Builder
    {
        foreach (Str::of($search)->squish()->explode(' ')->filter(filled(...)) as $word) {
            $query->whereLike('subject', '%'.LikePattern::escape($word).'%');
        }

        return $query;
    }
}
