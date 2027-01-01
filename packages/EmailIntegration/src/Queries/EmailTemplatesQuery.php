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
use Relaticle\EmailIntegration\Models\EmailTemplate;

final readonly class EmailTemplatesQuery
{
    /**
     * @return LengthAwarePaginator<int, EmailTemplate>
     */
    public function paginate(User $user, EmailListState $state): LengthAwarePaginator
    {
        return $this->found($user, $state)
            ->with('creator')
            ->when($state->sort !== null, static fn (Builder $query): Builder => $query->orderBy($state->sort['column'], $state->sort['direction']))
            ->orderBy('id')
            ->paginate($state->perPage, page: $state->page);
    }

    /**
     * @return list<string>
     */
    public function ids(User $user, EmailListState $state, int $limit): array
    {
        return array_values($this->found($user, $state)->limit($limit)->pluck('id')->all());
    }

    public function count(User $user): int
    {
        return EmailTemplate::query()->usableBy($user)->count();
    }

    public function find(User $user, string $id): EmailTemplate
    {
        return EmailTemplate::query()->usableBy($user)->findOrFail($id);
    }

    /**
     * @param  array<int, string>  $ids
     * @return Collection<int, EmailTemplate>
     */
    public function findMany(User $user, array $ids): Collection
    {
        return EmailTemplate::query()->usableBy($user)->whereKey($ids)->get();
    }

    /**
     * @return Builder<EmailTemplate>
     */
    private function found(User $user, EmailListState $state): Builder
    {
        $query = EmailTemplate::query()->usableBy($user);

        foreach (Str::of($state->search)->squish()->explode(' ')->filter(filled(...)) as $word) {
            $query->whereLike('name', '%'.LikePattern::escape($word).'%');
        }

        return $query;
    }
}
