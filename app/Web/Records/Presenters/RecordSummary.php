<?php

declare(strict_types=1);

namespace App\Web\Records\Presenters;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\NoteField;
use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\CustomAttributes\TaskField;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\CanonicalRecordUrl;
use App\Support\CustomAttributes\PhoneValue;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Support\PlainText;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * What the overview of a company, person or opportunity shows.
 *
 * @phpstan-type OpenTask array{id: string, title: string, due: ?CarbonInterface, assignee: ?User, canUpdate: bool}
 * @phpstan-type SummaryTab array{key: string, count: ?string}
 */
final readonly class RecordSummary
{
    public const string STAGE_PROGRESS = 'stage_progress';

    public const string NEXT_TASK = 'next_task';

    public const string LAST_INTERACTION = 'last_interaction_at';

    private const int LISTED_ITEMS = 3;

    private const int LISTED_OPPORTUNITIES = 5;

    public function __construct(private WorkspaceCustomAttributes $attributes, private CanonicalRecordUrl $urls) {}

    /**
     * @return Collection<int, mixed>
     */
    public function latestActivity(Company|People|Opportunity $record): Collection
    {
        return $record->timeline()->paginate(self::LISTED_ITEMS)->getCollection();
    }

    /**
     * @param  array<string, SummaryTab|null>  $tabs  under "notes", "tasks" and "emails"
     * @return array<int, array<string, mixed>>
     */
    public function sections(Company|People|Opportunity $record, array $tabs, string $zone): array
    {
        ['count' => $openTaskCount, 'items' => $openTasks] = $this->openTasks($record);

        $sections = [
            $this->section('notes', $tabs['notes']['count'] ?? null, $tabs['notes']['key'] ?? null, $this->noteItems($record), CrmEntity::Note, __('filament/record-page.actions.new_note')),
            $this->section('tasks', (string) $openTaskCount, $tabs['tasks']['key'] ?? null, $this->taskItems($openTasks, $zone), CrmEntity::Task, __('filament/record-page.actions.new_task'), $tabs['tasks']['count'] ?? null),
        ];

        if (isset($tabs['emails'])) {
            $sections[] = $this->section('emails', $tabs['emails']['count'], $tabs['emails']['key']);
        }

        // On a phone the tabs above already lead to notes, tasks and emails. Opportunities have no tab.
        return [
            ...array_map(static fn (array $section): array => [...$section, 'class' => 'max-sm:hidden'], $sections),
            ...$this->opportunitySections($record),
        ];
    }

    /**
     * @return array{label: string, tone: string}
     */
    public function due(CarbonInterface $due, string $zone): array
    {
        $local = $due->clone()->setTimezone($zone);
        $date = $local->isoFormat($local->isCurrentYear() ? __('formats.iso.date_without_year') : 'll');

        return match (true) {
            $local->isPast() => ['label' => $date, 'tone' => 'overdue'],
            $local->isToday() => ['label' => __('filament/record-page.overview.today'), 'tone' => 'today'],
            $local->isTomorrow() => ['label' => __('filament/record-page.overview.tomorrow'), 'tone' => 'upcoming'],
            default => ['label' => $date, 'tone' => 'upcoming'],
        };
    }

    /**
     * @return array{count: int, items: Collection<int, OpenTask>}
     */
    public function openTasks(Company|People|Opportunity $record): array
    {
        return once(fn (): array => $this->readOpenTasks($record));
    }

    /**
     * @return array{count: int, items: Collection<int, OpenTask>}
     */
    private function readOpenTasks(Company|People|Opportunity $record): array
    {
        $fields = $this->attributes->forEntity($record->workspace_id, CrmEntity::Task->value)->where('active', true)->keyBy('code');

        $dueField = $fields->get(TaskField::DUE_DATE->value);
        $statusField = $fields->get(TaskField::STATUS->value);
        $terminalOptionIds = $statusField instanceof CustomAttribute ? $statusField->terminalOptionIds() : [];

        $openTasks = $record->tasks()
            ->when($statusField instanceof CustomAttribute && $terminalOptionIds !== [], fn (Builder $tasks): Builder => $tasks->whereDoesntHave(
                'customAttributeValues',
                fn (Builder $value): Builder => $value->whereBelongsTo($statusField)->whereIn('string_value', $terminalOptionIds),
            ));

        $items = (clone $openTasks)
            ->with(['customAttributeValues.customAttribute', 'assignees'])
            ->when($dueField instanceof CustomAttribute, fn (Builder $tasks): Builder => $tasks->orderBy(
                CustomAttributeValue::query()
                    ->select('datetime_value')
                    ->whereBelongsTo($dueField)
                    ->whereColumn('entity_id', 'tasks.id')
                    ->where('entity_type', (new Task)->getMorphClass()),
            ))
            ->orderBy('tasks.id')
            ->limit(self::LISTED_ITEMS)
            ->get()
            ->map(fn (Task $task): array => [
                'id' => (string) $task->getKey(),
                'title' => (string) $task->title,
                'due' => $this->dueDate($task, $dueField),
                'assignee' => $task->assignees->first(),
                'canUpdate' => Gate::allows('update', $task),
            ]);

        return ['count' => $openTasks->count(), 'items' => $items];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private function section(string $section, ?string $count, ?string $tabKey, array $items = [], ?CrmEntity $creates = null, string $createLabel = '', ?string $tabCount = null): array
    {
        return [
            'label' => __("filament/record-page.overview.{$section}"),
            'count' => $count ?? '0',
            'empty' => (int) $count === 0 ? __("filament/record-page.overview.empty_{$section}") : null,
            'emptyIcon' => $creates?->icon() ?? 'lucide-mail',
            'viewAll' => (int) ($tabCount ?? $count) === 0 ? null : $tabKey,
            'create' => $creates instanceof CrmEntity && Gate::allows('create', $creates->model()) ? $creates : null,
            'createLabel' => $createLabel,
            'items' => $items,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function opportunitySections(Company|People|Opportunity $record): array
    {
        if ($record instanceof Opportunity || Gate::denies('viewAny', Opportunity::class)) {
            return [];
        }

        $related = Opportunity::query()->where($record instanceof Company ? 'company_id' : 'contact_id', $record->getKey());
        $opportunities = (clone $related)->with('customAttributeValues.customAttribute.options')->latest()->limit(self::LISTED_OPPORTUNITIES)->get();

        if ($opportunities->isEmpty()) {
            return [];
        }

        $fields = $this->attributes->forEntity($record->workspace_id, CrmEntity::Opportunity->value)->where('active', true)->keyBy('code');
        $value = static fn (Opportunity $opportunity, OpportunityField $field): ?string => $fields->has($field->value) ? PhoneValue::of($opportunity, $fields[$field->value]) : null;

        return [[
            'label' => __('filament/record-page.overview.opportunities'),
            'count' => (string) $related->count(),
            'class' => 'sm:hidden',
            'items' => $opportunities->map(fn (Opportunity $opportunity): array => [
                'title' => $opportunity->name,
                'snippet' => $value($opportunity, OpportunityField::STAGE),
                'icon' => CrmEntity::Opportunity->icon(),
                'author' => null,
                'assignee' => null,
                'due' => null,
                'time' => $value($opportunity, OpportunityField::AMOUNT),
                'url' => $this->urls->buildOrFail(CrmEntity::Opportunity, (string) $opportunity->getKey(), $record->workspace),
            ])->all(),
        ]];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function noteItems(Company|People|Opportunity $record): array
    {
        $bodyField = $this->attributes->forEntity($record->workspace_id, CrmEntity::Note->value)->where('active', true)->firstWhere('code', NoteField::BODY->value);

        return $record->notes()
            ->with(['customAttributeValues.customAttribute', 'creator'])
            ->latest('notes.created_at')
            ->limit(self::LISTED_ITEMS)
            ->get()
            ->map(fn (Note $note): array => [
                'title' => (string) $note->title,
                'snippet' => $bodyField instanceof CustomAttribute ? Str::limit(PlainText::fromHtml((string) $note->getCustomAttributeValue($bodyField)), 120) : null,
                'icon' => CrmEntity::Note->icon(),
                'author' => $note->creator,
                'assignee' => null,
                'due' => null,
                'time' => $note->created_at?->diffForHumans(),
                'open' => ['entity' => CrmEntity::Note, 'record' => (string) $note->getKey()],
            ])
            ->all();
    }

    /**
     * @param  Collection<int, OpenTask>  $openTasks
     * @return array<int, array<string, mixed>>
     */
    private function taskItems(Collection $openTasks, string $zone): array
    {
        return $openTasks
            ->take(self::LISTED_ITEMS)
            ->map(fn (array $task): array => [
                'title' => $task['title'],
                'snippet' => null,
                'icon' => 'lucide-circle',
                'author' => null,
                'assignee' => $task['assignee'],
                'due' => $task['due'] === null ? null : $this->due($task['due'], $zone),
                'time' => null,
                'open' => ['entity' => CrmEntity::Task, 'record' => $task['id']],
            ])
            ->all();
    }

    private function dueDate(Task $task, ?CustomAttribute $dueField): ?CarbonInterface
    {
        if (! $dueField instanceof CustomAttribute) {
            return null;
        }

        $due = $task->getCustomAttributeValue($dueField);

        return $due instanceof CarbonInterface ? $due : null;
    }
}
