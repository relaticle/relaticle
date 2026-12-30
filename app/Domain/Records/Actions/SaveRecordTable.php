<?php

declare(strict_types=1);

namespace App\Domain\Records\Actions;

use App\Data\TableStateData;
use App\Domain\Records\Queries\TableViewsQuery;
use App\Domain\Records\Support\RecordTable;
use App\Domain\SavedViews\Actions\SaveTableState;
use App\Enums\CrmEntity;
use App\Models\SavedView;
use App\Models\User;
use App\Models\Workspace;

final readonly class SaveRecordTable
{
    public function __construct(
        private RecordTable $table,
        private TableViewsQuery $views,
        private SaveTableState $save,
    ) {}

    /**
     * @return bool false when the open view is gone
     */
    public function execute(User $user, Workspace $workspace, CrmEntity $entity, TableStateData $state, ?string $viewId): bool
    {
        abort_unless($user->can('viewAny', $entity->model()), 403);

        $view = $viewId === null ? null : $this->views->get($user, $workspace, $entity)->find($viewId);
        $appliedHash = $view instanceof SavedView ? $this->table->normalized($entity, $user, $workspace, $view->tableState())->withoutWidths()->hash() : null;

        $open = $this->save->execute($user, $workspace, $entity, $this->table->normalized($entity, $user, $workspace, $state), $view, $appliedHash);

        return $viewId === null || $open instanceof SavedView;
    }
}
