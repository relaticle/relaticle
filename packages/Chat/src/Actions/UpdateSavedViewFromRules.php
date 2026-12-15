<?php

declare(strict_types=1);

namespace Relaticle\Chat\Actions;

use App\Actions\Views\UpdateSavedView;
use App\Data\BoardStateData;
use App\Data\TableStateData;
use App\Models\SavedView;
use App\Models\User;

final readonly class UpdateSavedViewFromRules
{
    public function __construct(private UpdateSavedView $updateSavedView) {}

    /**
     * @param  array{name?: string, filters?: list<array<string, mixed>>}  $data
     */
    public function execute(User $user, SavedView $view, array $data): SavedView
    {
        $attributes = array_key_exists('name', $data) ? ['name' => $data['name']] : [];

        if (array_key_exists('filters', $data)) {
            $attributes['state'] = $this->withRules($view->state, $data['filters']);
        }

        return $this->updateSavedView->execute($user, $view, $attributes);
    }

    /**
     * @param  list<array<string, mixed>>  $rules
     */
    private function withRules(TableStateData|BoardStateData $state, array $rules): TableStateData|BoardStateData
    {
        $filters = [...$state->filters, 'conditions' => ['match' => 'all', 'rules' => $rules]];

        return $state instanceof BoardStateData
            ? BoardStateData::from([...$state->toArray(), 'filters' => $filters])
            : TableStateData::from([...$state->toArray(), 'filters' => $filters]);
    }
}
