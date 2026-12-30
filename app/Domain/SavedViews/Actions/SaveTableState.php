<?php

declare(strict_types=1);

namespace App\Domain\SavedViews\Actions;

use App\Actions\Views\SaveTablePreference;
use App\Actions\Views\UpdateSavedView;
use App\Data\TableStateData;
use App\Enums\CrmEntity;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Views\StoredTablePreferenceQuery;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final readonly class SaveTableState
{
    public function __construct(
        private StoredTablePreferenceQuery $preferences,
        private SaveTablePreference $savePreference,
        private UpdateSavedView $updateView,
    ) {}

    public function execute(User $user, Workspace $workspace, CrmEntity $entity, TableStateData $state, ?SavedView $view = null, ?string $appliedHash = null): ?SavedView
    {
        $hash = $state->withoutWidths()->hash();

        if ($view instanceof SavedView && $hash !== $appliedHash) {
            $view = $this->updated($user, $view, $state);
        }

        $this->savePreference->execute($user, $workspace, $entity, $state, $view, $hash, $view instanceof SavedView ? $this->ownState($user, $workspace, $entity) : null);

        return $view;
    }

    private function updated(User $user, SavedView $view, TableStateData $state): ?SavedView
    {
        try {
            return $this->updateView->execute($user, $view, ['state' => $state]);
        } catch (ModelNotFoundException $exception) {
            throw_unless($exception->getModel() === SavedView::class, $exception);

            return null;
        }
    }

    private function ownState(User $user, Workspace $workspace, CrmEntity $entity): ?TableStateData
    {
        $preference = $this->preferences->get($user, $workspace, $entity);

        return match (true) {
            $preference?->active_view_id !== null => $preference->own_state,
            ! $preference instanceof TablePreference, $preference->state->columns === [] => null,
            default => $preference->state->withoutWidths(),
        };
    }
}
