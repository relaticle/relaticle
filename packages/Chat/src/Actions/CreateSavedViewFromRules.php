<?php

declare(strict_types=1);

namespace Relaticle\Chat\Actions;

use App\Actions\Views\CreateSavedView;
use App\Data\BoardStateData;
use App\Data\TableStateData;
use App\Enums\CrmEntity;
use App\Enums\SavedViewType;
use App\Models\SavedView;
use App\Models\User;

final readonly class CreateSavedViewFromRules
{
    public function __construct(private CreateSavedView $createSavedView) {}

    /**
     * @param  array{entity_type: string, type: string, name: string, filters?: list<array<string, mixed>>}  $data
     */
    public function execute(User $user, array $data): SavedView
    {
        $filters = ['conditions' => ['match' => 'all', 'rules' => $data['filters'] ?? []], 'trashed' => ['value' => null]];

        return $this->createSavedView->execute(
            $user,
            $user->currentWorkspace,
            CrmEntity::from($data['entity_type']),
            $data['name'],
            SavedViewType::from($data['type']) === SavedViewType::Board
                ? new BoardStateData(filters: $filters)
                : new TableStateData(filters: $filters),
        );
    }
}
