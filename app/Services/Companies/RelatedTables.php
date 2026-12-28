<?php

declare(strict_types=1);

namespace App\Services\Companies;

use App\Data\RelatedRows;
use App\Data\TableColumn;
use App\Enums\CellKind;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\PeopleField;
use App\Enums\CustomAttributes\TaskField;
use App\Filament\Tables\FilterBar\SortList;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Companies\RelatedRecordsQuery;
use App\Services\Records\RecordCells;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Support\PageLinks;
use Carbon\CarbonInterface;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Database\Eloquent\Collection;

/**
 * The tables of people, tasks and notes on a company's page.
 */
final readonly class RelatedTables
{
    public const array ENTITIES = [CrmEntity::People, CrmEntity::Task, CrmEntity::Note];

    public function __construct(
        private WorkspaceCustomAttributes $attributes,
        private RelatedRecordsQuery $records,
        private RecordCells $cells,
    ) {}

    /**
     * What the page draws before the rows arrive.
     *
     * @return array<string, mixed>
     */
    public function describe(User $user, Workspace $workspace, Company $company, CrmEntity $entity): array
    {
        $isLinked = $entity !== CrmEntity::People;
        $words = $entity === CrmEntity::People ? 'person' : $entity->value;
        $labels = ['label' => __("filament/resources/{$words}.label"), 'model' => __("filament/resources/{$words}.plural_label")];

        return [
            'entity' => $entity,
            'columns' => array_map(static fn (TableColumn $column): array => [
                'name' => $column->name,
                'label' => $column->label,
                'kind' => $column->kind,
                'sortable' => $column->isSortable,
            ], $this->columns($workspace, $entity)),
            'can' => [
                'create' => $user->can('create', $entity->model()),
                'attach' => $isLinked && $user->can('update', $company),
                'detachSelected' => $entity === CrmEntity::Note && $user->can('update', $company),
                'deleteSelected' => $user->can('deleteAny', $entity->model()),
            ],
            'words' => [
                'create' => __('filament-actions::create.single.label', $labels),
                'attach' => __('filament-actions::attach.single.modal.heading', ['label' => $entity->label()]),
                'detachSelected' => __('filament-actions::detach.multiple.modal.heading', ['label' => $labels['model']]),
                'deleteSelected' => __('filament-actions::delete.multiple.modal.heading', ['label' => $labels['model']]),
                'empty' => __('filament-tables::table.empty.heading', $labels),
                'emptyHint' => __('filament-tables::table.empty.description', ['model' => $labels['label']]),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rows(User $user, Workspace $workspace, Company $company, CrmEntity $entity, string $search, ?string $sort, int $perPage, int $page): array
    {
        $columns = $this->columns($workspace, $entity);
        $sorts = SortList::parse($sort);
        $sorted = array_find($columns, static fn (TableColumn $column): bool => $column->isSortable && isset($sorts[$column->name]));

        $records = $this->records->paginate($user, $company, $entity, new RelatedRows(
            search: $search,
            searched: $this->searched($columns, $entity),
            sort: $sorted,
            direction: $sorted instanceof TableColumn ? $sorts[$sorted->name] : 'asc',
            perPage: in_array($perPage, CompaniesTable::PAGE_SIZES, true) ? $perPage : CompaniesTable::PAGE_SIZES[0],
            page: $page,
        ));

        $shown = $records->getCollection()->whereInstanceOf([People::class, Task::class, Note::class])->values();

        return [
            'data' => array_map(static fn (array $row, People|Task|Note $record): array => [
                ...$row,
                'title' => $record->getAttribute($entity->titleColumn()),
                'can' => ['update' => $user->can('update', $record), 'delete' => $user->can('delete', $record)],
            ], $this->cells->rows($entity, $workspace, $shown, $columns, FilamentTimezone::get()), $shown->all()),
            'ticks' => $entity === CrmEntity::Task ? $this->ticks($workspace, $shown) : null,
            'palettes' => (object) $this->cells->palettes($columns),
            ...PageLinks::of($records),
        ];
    }

    /**
     * Every record the search finds, for "Select all".
     *
     * @return list<string>
     */
    public function ids(User $user, Workspace $workspace, Company $company, CrmEntity $entity, string $search): array
    {
        return $this->records->ids($user, $company, $entity, $search, $this->searched($this->columns($workspace, $entity), $entity));
    }

    /**
     * @param  list<TableColumn>  $columns
     * @return list<CustomAttribute>
     */
    private function searched(array $columns, CrmEntity $entity): array
    {
        return $entity === CrmEntity::People ? array_values(array_filter(array_column($columns, 'attribute'))) : [];
    }

    /**
     * @return list<TableColumn>
     */
    private function columns(Workspace $workspace, CrmEntity $entity): array
    {
        $attributes = $this->attributes->forEntity($workspace, $entity->value)->where('active', true);
        $only = static fn (PeopleField|TaskField ...$fields): array => array_values($attributes->whereIn('code', array_column($fields, 'value'))->map(TableColumn::forAttribute(...))->all());
        $builtIn = static fn (string $name, string $label, CellKind $kind): TableColumn => new TableColumn($name, $label, '', $kind, isSortable: $kind === CellKind::DateTime);

        return match ($entity) {
            CrmEntity::Task => [
                $builtIn('title', __('filament/resources/task.fields.title.label'), CellKind::Text),
                ...$only(TaskField::STATUS, TaskField::DUE_DATE),
                $builtIn('assignees.name', __('filament/resources/task.fields.assignees.label'), CellKind::Records),
            ],
            CrmEntity::Note => [
                $builtIn('title', __('filament/resources/note.fields.title.label'), CellKind::Text),
                $builtIn('created_at', __('filament/resources/note.fields.created_at.label'), CellKind::DateTime),
            ],
            default => [
                $builtIn('name', __('Name'), CellKind::Title),
                ...$only(PeopleField::JOB_TITLE, PeopleField::EMAILS),
            ],
        };
    }

    /**
     * The tasks that are done or late, or null when no status of the workspace means done.
     *
     * @param  Collection<int, People|Task|Note>  $tasks
     * @return array{done: list<string>, late: list<string>}|null
     */
    private function ticks(Workspace $workspace, Collection $tasks): ?array
    {
        $attributes = $this->attributes->forEntity($workspace, CrmEntity::Task->value)->keyBy('code');
        $status = $attributes->get(TaskField::STATUS->value);
        $due = $attributes->get(TaskField::DUE_DATE->value);
        $finished = $status?->terminalOptionIds() ?? [];

        if (! $status instanceof CustomAttribute || $finished === []) {
            return null;
        }

        [$done, $open] = $tasks->partition(static fn (People|Task|Note $task): bool => in_array((string) $task->getCustomAttributeValue($status), $finished, true));

        return [
            'done' => array_values($done->modelKeys()),
            'late' => $due instanceof CustomAttribute
                ? array_values($open->filter(static function (People|Task|Note $task) use ($due): bool {
                    $date = $task->getCustomAttributeValue($due);

                    return $date instanceof CarbonInterface && $date->isPast();
                })->modelKeys())
                : [],
        ];
    }
}
