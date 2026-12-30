<?php

declare(strict_types=1);

namespace App\Domain\Records\Actions;

use App\Data\TableStateData;
use App\Domain\Records\Data\OpenedTable;
use App\Domain\Records\Queries\TableViewsQuery;
use App\Domain\Records\Support\RecordColumns;
use App\Domain\Records\Support\RecordTable;
use App\Domain\SavedViews\Actions\SaveTableState;
use App\Enums\CrmEntity;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Views\StoredTablePreferenceQuery;
use Illuminate\Support\Collection;

/**
 * Opens a list the way the member left it. A bare arrival opens the member's first view and remembers that.
 */
final readonly class OpenRecordTable
{
    public function __construct(
        private RecordTable $table,
        private RecordColumns $columns,
        private StoredTablePreferenceQuery $preferences,
        private TableViewsQuery $views,
        private SaveTableState $save,
    ) {}

    /**
     * @param  array<array-key, mixed>  $query  the filters, sorts and grouping the address asks for
     */
    public function execute(User $user, Workspace $workspace, CrmEntity $entity, array $query = [], bool $isBareArrival = false): OpenedTable
    {
        abort_unless($user->can('viewAny', $entity->model()), 403);

        $views = $this->views->get($user, $workspace, $entity);
        $preference = $this->preferences->get($user, $workspace, $entity);
        $stored = $preference instanceof TablePreference && $preference->state->columns !== [] ? $preference : null;
        $order = $this->order($entity, $views, $preference);
        $first = $views->find($order[0]);
        $opensFirst = $first instanceof SavedView && ($isBareArrival || ! $stored instanceof TablePreference);
        $view = $opensFirst ? $first : $views->find($stored?->active_view_id);

        $isUntouched = $stored instanceof TablePreference && $stored->state->withoutWidths()->hash() === $stored->applied_view_hash;
        $state = $view instanceof SavedView && ($opensFirst || $isUntouched) ? $this->table->viewState($view, $preference) : $stored->state ?? new TableStateData;
        $state = $this->table->normalized($entity, $user, $workspace, $this->withQuery($state, $query));

        if ($opensFirst && $stored instanceof TablePreference && (! $isUntouched || $stored->active_view_id !== $first->getKey())) {
            $this->save->execute($user, $workspace, $entity, $state, $first, $state->withoutWidths()->hash());
        }

        $columns = $this->columns->for($entity, $workspace);
        $items = array_map(static fn (array $item): array => ['column' => $columns[$item['name'] ?? $entity->titleColumn()], 'shown' => $item['isToggled'] ?? true], $state->columns);

        return new OpenedTable($state, $items, $view, $views, $order);
    }

    /**
     * @param  Collection<int, SavedView>  $views
     * @return list<string>
     */
    private function order(CrmEntity $entity, Collection $views, ?TablePreference $preference): array
    {
        $natural = [
            ...$entity->builtInViews(),
            ...$views->sortBy([['created_at', 'asc'], ['id', 'asc']])->map(static fn (SavedView $view): string => (string) $view->getKey())->values()->all(),
        ];

        return array_values(array_unique([...array_intersect($preference->view_order ?? [], $natural), ...$natural]));
    }

    /**
     * @param  array<array-key, mixed>  $query
     */
    private function withQuery(TableStateData $state, array $query): TableStateData
    {
        $state = clone $state;
        $sort = implode(',', array_filter([$query['sort'] ?? null, $query['then_sort'] ?? null], is_string(...)));

        if ($sort !== '') {
            $state->sort = $sort;
        }

        if (is_string($query['grouping'] ?? null)) {
            $state->grouping = $query['grouping'];
        }

        if (is_array($query['filters'] ?? null) && $query['filters'] !== []) {
            $state->filters = $query['filters'];
        }

        return $state;
    }
}
