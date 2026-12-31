<?php

declare(strict_types=1);

namespace App\Web\Frame\Presenters;

use App\Enums\CrmEntity;
use App\Models\Favorite;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Favorites\FavoritesQuery;
use App\Support\CanonicalRecordUrl;
use Filament\Models\Contracts\HasAvatar;

/**
 * @phpstan-type FavoriteRow array{id: string, name: string, kind: string, icon: string, image: ?string, isRound: bool, url: ?string}
 */
final readonly class SidebarFavorites
{
    public function __construct(private FavoritesQuery $favorites, private CanonicalRecordUrl $urls) {}

    /**
     * @return list<array{id: string, name: string, items: list<FavoriteRow>}|FavoriteRow>
     */
    public function tree(User $user, Workspace $workspace): array
    {
        return array_values($this->favorites->tree($user, $workspace->getKey())
            ->map(fn (Favorite $favorite): array => $favorite->isFolder() ? [
                'id' => (string) $favorite->getKey(),
                'name' => (string) $favorite->name,
                'items' => array_values($favorite->children->map(fn (Favorite $child): array => $this->row($child, $workspace))->all()),
            ] : $this->row($favorite, $workspace))
            ->all());
    }

    /**
     * @return FavoriteRow
     */
    private function row(Favorite $favorite, Workspace $workspace): array
    {
        $record = $favorite->record;
        $entity = CrmEntity::tryFromModel($record) ?? CrmEntity::Company;

        return [
            'id' => (string) $favorite->getKey(),
            'name' => (string) $record?->getAttribute($entity->titleColumn()),
            'kind' => $entity->label(),
            'icon' => $entity->iconPath(),
            'image' => $record instanceof HasAvatar ? $record->getFilamentAvatarUrl() : null,
            'isRound' => $entity !== CrmEntity::Company,
            'url' => $this->urls->build($entity, (string) $favorite->record_id, $workspace),
        ];
    }
}
