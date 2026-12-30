<?php

declare(strict_types=1);

namespace App\Domain\Records\Actions;

use App\Data\TableStateData;
use App\Domain\Records\Queries\RecordViewsQuery;
use App\Domain\Records\Support\RecordTable;
use App\Domain\SavedViews\Actions\SaveTableState;
use App\Enums\CrmEntity;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Views\StoredTablePreferenceQuery;

final readonly class OpenTableView
{
    public function __construct(
        private RecordTable $table,
        private StoredTablePreferenceQuery $preferences,
        private RecordViewsQuery $views,
        private SaveTableState $save,
    ) {}

    /**
     * @return bool false when the member can no longer see the view
     */
    public function execute(User $user, Workspace $workspace, CrmEntity $entity, string $viewId): bool
    {
        abort_unless($user->can('viewAny', $entity->model()), 403);

        $preference = $this->preferences->get($user, $workspace, $entity);

        if ($viewId === SavedView::BUILT_IN_LIST_LINK) {
            $this->openOwnTable($user, $workspace, $entity, $preference);

            return true;
        }

        $view = $this->views->get($user, $workspace, $entity)->table($viewId);

        if (! $view instanceof SavedView) {
            return false;
        }

        $state = $this->table->normalized($entity, $user, $workspace, $this->table->viewState($view, $preference));
        $this->save->execute($user, $workspace, $entity, $state, $view, $state->withoutWidths()->hash());

        return true;
    }

    private function openOwnTable(User $user, Workspace $workspace, CrmEntity $entity, ?TablePreference $preference): void
    {
        if ($preference instanceof TablePreference && $preference->active_view_id === null && $preference->state->columns !== []) {
            return;
        }

        $state = $preference->own_state ?? new TableStateData;
        $state->widths = $preference->state->widths ?? [];
        $this->save->execute($user, $workspace, $entity, $this->table->normalized($entity, $user, $workspace, $state));
    }
}
