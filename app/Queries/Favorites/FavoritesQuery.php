<?php

declare(strict_types=1);

namespace App\Queries\Favorites;

use App\Models\Company;
use App\Models\Favorite;
use App\Models\People;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use Relaticle\Sequences\Models\Sequence;

final readonly class FavoritesQuery
{
    /**
     * @return Collection<int, Favorite>
     */
    public function tree(User $user, string $workspaceId): Collection
    {
        return Favorite::query()
            ->ownedBy($user, $workspaceId)
            ->whereNull('parent_id')
            ->with(['record' => $this->withDetails(...), 'children.record' => $this->withDetails(...)])
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->each(fn (Favorite $favorite): Favorite => $favorite->setRelation(
                'children',
                $favorite->children->filter(fn (Favorite $child): bool => $this->isVisible($user, $child))->values(),
            ))
            ->filter(fn (Favorite $favorite): bool => $favorite->isFolder() || $this->isVisible($user, $favorite))
            ->values();
    }

    /**
     * @param  MorphTo<Model, Favorite>  $record
     */
    private function withDetails(MorphTo $record): void
    {
        $record->morphWith([Company::class => ['media', 'domainValue'], People::class => ['media'], Sequence::class => ['members']]);
    }

    private function isVisible(User $user, Favorite $favorite): bool
    {
        $record = $favorite->record;

        return $record !== null && (! $record instanceof Sequence || $record->archived_at === null) && $user->can('view', $record);
    }
}
