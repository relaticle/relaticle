<?php

declare(strict_types=1);

namespace App\Web\Records\Presenters;

use App\Domain\Records\Data\SeenValue;
use App\Domain\Records\Data\TableColumn;
use App\Domain\Records\Enums\CellKind;
use App\Domain\Records\Support\RecordColumns;
use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\CustomAttributeRelationship;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Support\IconPath;
use App\Web\Records\Enums\RecordPage;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Relaticle\CustomAttributes\Data\FieldTypeData;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Services\Relationships\MissingRelationshipDefinitions;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;

/**
 * @phpstan-type Detail array{name: string, label: string, icon: string, kind: string, cell: array<string, mixed>, field?: string, isLocked?: bool, seen?: string}
 */
final readonly class RecordPageDetails
{
    public function __construct(
        private RecordColumns $columns,
        private RecordCells $cells,
        private WorkspaceCustomAttributes $attributes,
        private EmailVisibilityService $visibility,
        private MissingRelationshipDefinitions $missingDefinitions,
    ) {}

    /**
     * @return array{fields: list<Detail>, palettes: object}
     */
    public function all(RecordPage $records, Company|People|Opportunity $record, Workspace $workspace, string $zone): array
    {
        $columns = $this->shown($records, $workspace);

        return [
            'fields' => array_values($columns->map(function (TableColumn $column) use ($records, $record, $zone): array {
                ['kind' => $kind, 'cell' => $cell] = $this->cells->detail($record, $column, $zone);

                return [...$this->line($column->name, $column->label, $column->icon, $kind, $cell), ...$this->editing($records, $column)];
            })->all()),
            'palettes' => (object) $this->cells->palettes(array_values($columns->all())),
        ];
    }

    /**
     * The field an editor opens, or that nobody edits this one by hand.
     *
     * @return array{field?: string, isLocked?: bool}
     */
    private function editing(RecordPage $records, TableColumn $column): array
    {
        if (! $column->attribute instanceof CustomAttribute) {
            return ['field' => $records->editableColumns()[$column->name]];
        }

        if (! CustomAttributesType::getFieldType($column->attribute->type) instanceof FieldTypeData) {
            return [];
        }

        return $column->attribute->settings->read_only ? ['isLocked' => true] : ['field' => $column->name];
    }

    /**
     * @return list<string|Detail>
     */
    public function highlights(RecordPage $records, Company|People|Opportunity $record, User $viewer, string $zone): array
    {
        $lastInteraction = $this->visibility->lastInteractionAt($record, $viewer);

        return array_values(array_filter(array_map(fn (string $name): string|array|null => match ($name) {
            RecordSummary::STAGE_PROGRESS => $this->stageProgress($record),
            RecordSummary::NEXT_TASK => $this->line($name, __('filament/record-page.overview.next_task'), CrmEntity::Task->icon(), CellKind::Text, []),
            RecordSummary::LAST_INTERACTION => $this->line($name, __('filament/record-page.overview.last_interaction'), 'lucide-messages-square', CellKind::Ago, array_filter([
                'text' => $lastInteraction?->diffForHumans(),
                'title' => $this->cells->dateTime($lastInteraction, $zone),
            ])),
            default => $name,
        }, $records->highlights())));
    }

    /**
     * @return Detail|null
     */
    private function stageProgress(Company|People|Opportunity $record): ?array
    {
        $entity = CrmEntity::from($record->getMorphClass());
        $stage = $this->attributes->forEntity($record->workspace_id, $entity->value)->where('active', true)->firstWhere('code', $entity->boardFieldCode());

        if (! $stage instanceof CustomAttribute) {
            return null;
        }

        $current = (string) $record->getCustomAttributeValue($stage);

        $line = $this->line(RecordSummary::STAGE_PROGRESS, $stage->name, 'lucide-chart-no-axes-column', CellKind::Progress, [
            'steps' => $stage->options->map(static fn (CustomAttributeOption $option): array => [
                'id' => (string) $option->getKey(),
                'label' => (string) $option->name,
                'color' => $stage->settings->enable_option_colors ? $option->settings->color : null,
                'current' => (string) $option->getKey() === $current,
            ])->values()->all(),
        ]);

        return $stage->settings->read_only ? $line : [...$line, 'field' => $stage->getFieldName(), 'seen' => SeenValue::of($record, $stage)->fingerprint];
    }

    /**
     * @return list<Detail>
     */
    public function recordInfo(Company|People|Opportunity $record, string $zone): array
    {
        $creator = $record->isSystemCreated() ? null : $record->creator;

        return [
            $this->line('creator', __('filament/record-page.fields.created_by'), 'lucide-circle-user', $creator instanceof User ? CellKind::Member : CellKind::Text, $creator instanceof User
                ? array_filter(['text' => $creator->name, 'image' => $creator->getFilamentAvatarUrl()])
                : ['text' => $record->created_by]),
            $this->line('created_at', __('filament/record-page.fields.created_at'), 'lucide-calendar', CellKind::DateTime, ['text' => $this->cells->dateTime($record->created_at, $zone)]),
            $this->line('updated_at', __('filament/record-page.fields.updated_at'), 'lucide-refresh-cw', CellKind::DateTime, ['text' => $this->cells->dateTime($record->updated_at, $zone)]),
        ];
    }

    /**
     * @return list<Detail>
     */
    public function communicationIntelligence(Company|People|Opportunity $record, User $viewer, string $zone): array
    {
        $metrics = $this->visibility->visibleCommunicationIntelligence($record, $viewer);

        $line = fn (string $field, string $icon, ?string $text): array => $this->line($field, __("filament/communication-intelligence.fields.{$field}.label"), $icon, CellKind::Text, $text === null
            ? ['placeholder' => __("filament/communication-intelligence.fields.{$field}.placeholder")]
            : ['text' => $text]);
        $date = static fn (?CarbonInterface $at): ?string => $at?->translatedFormat(__('formats.php.date'));

        return [
            $line('first_interaction', 'lucide-clock', $date($metrics->firstInteractionAt())),
            $line('last_interaction', 'lucide-clock', $date($metrics->lastInteractionAt())),
            $this->line('connection_strength', __('filament/communication-intelligence.fields.connection_strength.label'), 'lucide-signal', CellKind::Badges, [
                'badges' => [['label' => $metrics->connectionStrength->getLabel(), 'color' => null, 'tone' => $metrics->connectionStrength->getColor()]],
            ]),
            $line('strongest_connection', 'lucide-user', $metrics->strongestConnectionName),
            $line('first_email', 'lucide-mail', $date($metrics->firstEmailAt)),
            $line('last_email', 'lucide-mail', $date($metrics->lastEmailAt)),
            $line('first_calendar', 'lucide-calendar', $date($metrics->firstMeetingAt)),
            $line('last_calendar', 'lucide-calendar', $date($metrics->lastMeetingAt)),
            $line('next_calendar', 'lucide-calendar', $this->cells->dateTime($metrics->nextMeetingAt, $zone)),
        ];
    }

    /**
     * @return Collection<int, TableColumn>
     */
    private function shown(RecordPage $records, Workspace $workspace): Collection
    {
        $attributes = array_filter($this->columns->for($records->entity(), $workspace), static fn (TableColumn $column): bool => $column->attribute instanceof CustomAttribute);

        return collect([...$records->builtInDetails(), ...array_values($attributes)])->filter(function (TableColumn $column): bool {
            if (! $column->attribute instanceof CustomAttribute) {
                return true;
            }

            if ($column->kind !== CellKind::Records || $column->attribute->relationshipDefinition() instanceof CustomAttributeRelationship) {
                return true;
            }

            $this->missingDefinitions->report($column->attribute);

            return false;
        });
    }

    /**
     * @param  array<string, mixed>  $cell
     * @return Detail
     */
    private function line(string $name, string $label, string $icon, CellKind $kind, array $cell): array
    {
        return ['name' => $name, 'label' => $label, 'icon' => IconPath::for($icon), 'kind' => $kind->value, 'cell' => $cell];
    }
}
