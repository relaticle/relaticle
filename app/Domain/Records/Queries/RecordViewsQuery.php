<?php

declare(strict_types=1);

namespace App\Domain\Records\Queries;

use App\Domain\Records\Data\RecordViews;
use App\Enums\CrmEntity;
use App\Enums\SavedViewType;
use App\Models\SavedView;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Views\BoardColumnFieldsQuery;
use App\Queries\Views\StoredTablePreferenceQuery;
use App\Queries\Views\VisibleSavedViewsQuery;

final readonly class RecordViewsQuery
{
    public function __construct(
        private VisibleSavedViewsQuery $views,
        private StoredTablePreferenceQuery $preferences,
        private BoardColumnFieldsQuery $boardFields,
    ) {}

    public function get(User $user, Workspace $workspace, CrmEntity $entity): RecordViews
    {
        $hasBoard = $this->boardFields->get($user, $workspace, $entity)->isNotEmpty();
        $saved = $this->views->get($user, $workspace, $entity)
            ->filter(static fn (SavedView $view): bool => $hasBoard || $view->type === SavedViewType::Table)
            ->values();

        $natural = [
            ...array_diff($entity->builtInViews(), $hasBoard ? [] : [RecordViews::BOARD]),
            ...$saved->sortBy([['created_at', 'asc'], ['id', 'asc']])->map(static fn (SavedView $view): string => (string) $view->getKey())->all(),
        ];
        $preference = $this->preferences->get($user, $workspace, $entity);

        return new RecordViews($saved, array_values(array_unique([...array_intersect($preference->view_order ?? [], $natural), ...$natural])), $preference);
    }
}
