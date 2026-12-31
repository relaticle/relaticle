<?php

declare(strict_types=1);

namespace App\Domain\Records\Actions;

use App\Actions\Views\CreateSavedView;
use App\Data\TableStateData;
use App\Domain\Records\Support\RecordTable;
use App\Domain\SavedViews\Actions\SaveTableState;
use App\Enums\CrmEntity;
use App\Models\SavedView;
use App\Models\User;
use App\Models\Workspace;

/**
 * Saves the open table as a new view and opens that view.
 */
final readonly class CreateTableView
{
    public function __construct(
        private RecordTable $table,
        private CreateSavedView $create,
        private SaveTableState $save,
    ) {}

    public function execute(User $user, Workspace $workspace, CrmEntity $entity, string $name, TableStateData $state, ?string $openViewId): SavedView
    {
        $state = $this->table->normalized($entity, $user, $workspace, $state);
        $view = $this->create->execute($user, $workspace, $entity, $name, $state);

        if ($openViewId === null) {
            $this->save->execute($user, $workspace, $entity, $state);
        }

        $this->save->execute($user, $workspace, $entity, $state, $view, $state->withoutWidths()->hash());

        return $view;
    }
}
