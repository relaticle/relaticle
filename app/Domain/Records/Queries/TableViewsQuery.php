<?php

declare(strict_types=1);

namespace App\Domain\Records\Queries;

use App\Enums\CrmEntity;
use App\Enums\SavedViewType;
use App\Models\SavedView;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Views\VisibleSavedViewsQuery;
use Illuminate\Database\Eloquent\Collection;

final readonly class TableViewsQuery
{
    public function __construct(private VisibleSavedViewsQuery $views) {}

    /**
     * @return Collection<int, SavedView>
     */
    public function get(User $user, Workspace $workspace, CrmEntity $entity): Collection
    {
        return $this->views->get($user, $workspace, $entity)
            ->filter(static fn (SavedView $view): bool => $view->type === SavedViewType::Table)
            ->values();
    }
}
