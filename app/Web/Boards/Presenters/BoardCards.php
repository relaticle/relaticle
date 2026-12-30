<?php

declare(strict_types=1);

namespace App\Web\Boards\Presenters;

use App\Domain\Boards\Data\BoardLane;
use App\Domain\Boards\Data\BoardReach;
use App\Domain\Boards\Data\OpenedBoard;
use App\Domain\Boards\Enums\BoardGrouping;
use App\Domain\Boards\Queries\BoardCardsQuery;
use App\Domain\Records\Data\TableColumn;
use App\Domain\Records\Enums\CellKind;
use App\Enums\CustomAttributes\TaskField;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ChecklistHtml;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Support\PlainText;
use App\Web\Records\Presenters\RecordCells;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The cards of a board. A card that stands in two lanes is sent once.
 */
final readonly class BoardCards
{
    public function __construct(
        private BoardCardsQuery $query,
        private CardAttributes $attributes,
        private CardDates $dates,
        private PhoneCards $phone,
        private RecordCells $cells,
        private WorkspaceCustomAttributes $customAttributes,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function of(OpenedBoard $board, User $user, Workspace $workspace, BoardReach $reach): array
    {
        $shown = $this->attributes->shown($board, $user, $workspace);
        $found = $this->query->lanes($board, $user, $workspace, $reach);
        $records = collect($found['lanes'])->flatMap(static fn (BoardLane $lane): array => array_merge(...array_values($lane->cards)))->unique('id')->whereInstanceOf([Opportunity::class, Task::class])->values();
        $amount = $this->phone->amount($board, $shown);

        return [
            'cards' => (object) $this->cards($board, $user, $workspace, $records, $shown),
            'lanes' => array_map($this->lane(...), $found['lanes']),
            'laneTotal' => $found['total'],
            'counts' => (object) ($board->grouping instanceof BoardGrouping ? $this->query->counts($board, $user, $workspace) : $found['lanes'][0]->counts),
            'sums' => (object) ($amount instanceof CustomAttribute
                ? array_map(static fn (float $sum): string => $amount->formatAmount($sum, trimsWholeAmounts: true), $this->query->sums($board, $user, $workspace, $amount))
                : []),
            'palettes' => (object) $this->cells->palettes(array_values($shown)),
        ];
    }

    /**
     * The columns whose cards are finished. A phone folds them.
     *
     * @return list<string>
     */
    public function finished(OpenedBoard $board, Workspace $workspace): array
    {
        return $this->customAttributes->forEntity($workspace, $board->entity->value)
            ->first(static fn (CustomAttribute $attribute): bool => $attribute->active && $attribute->code === $board->entity->boardFieldCode())
            ?->terminalOptionIds() ?? [];
    }

    /**
     * @return array{id: ?string, name: string, image: ?string, isPerson: bool, counts: object, cards: object}
     */
    private function lane(BoardLane $lane): array
    {
        return [
            'id' => $lane->id,
            'name' => $lane->of->name ?? '',
            'image' => $lane->of instanceof User ? $lane->of->getFilamentAvatarUrl() : null,
            'isPerson' => $lane->of instanceof User,
            'counts' => (object) $lane->counts,
            'cards' => (object) array_map(static fn (array $cards): array => array_column($cards, 'id'), $lane->cards),
        ];
    }

    /**
     * @param  Collection<int, Opportunity|Task>  $records
     * @param  array<string, TableColumn>  $shown
     * @return array<string, array<string, mixed>>
     */
    private function cards(OpenedBoard $board, User $user, Workspace $workspace, Collection $records, array $shown): array
    {
        $zone = $user->effectiveTimezone();
        $rows = array_column($this->cells->rows($board->entity, $workspace, $records, array_values($shown), $zone), null, 'id');
        $finished = $this->finished($board, $workspace);
        $stage = $this->customAttributes->forEntity($workspace, $board->entity->value)->firstWhere('code', $board->entity->boardFieldCode());
        $description = $this->customAttributes->forEntity($workspace, $board->entity->value)->firstWhere('code', TaskField::DESCRIPTION->value);
        $cards = [];

        foreach ($records as $record) {
            $id = (string) $record->getKey();
            $isFinished = $stage instanceof CustomAttribute && in_array((string) $record->getCustomAttributeValue($stage), $finished, true);
            $cells = array_map(static fn (TableColumn $column): array => Arr::except($rows[$id]['cells'][$column->name] ?? [], ['marks', 'pending', 'phone']), $shown);

            foreach ($shown as $key => $column) {
                $cells[$key] = $this->cell($board, $record, $key, $column, array_keys($shown), $cells[$key], $isFinished, $zone);
            }

            if ($record instanceof Task) {
                $cells = [...$cells, ...array_intersect_key($this->summary($record, $description), $shown)];
            }

            $cards[$id] = [
                'id' => $id,
                'title' => $record->getAttribute($board->entity->titleColumn()),
                'url' => $rows[$id]['url'],
                'cells' => (object) array_filter($cells),
                'phone' => $this->phone->row($board, $record, $shown, $isFinished, $zone),
                'canUpdate' => $user->can('update', $record),
                'canDelete' => $user->can('delete', $record),
            ];
        }

        return $cards;
    }

    /**
     * @param  list<string>  $keys
     * @param  array<string, mixed>  $cell
     * @return array<string, mixed>|null
     */
    private function cell(OpenedBoard $board, Opportunity|Task $record, string $key, TableColumn $column, array $keys, array $cell, bool $isFinished, string $zone): ?array
    {
        $attribute = $column->attribute;

        return match (true) {
            $attribute instanceof CustomAttribute && CardAttributes::isDeadline($attribute) => $this->dates->deadline($board, $record, $attribute, $isFinished, $zone),
            $attribute instanceof CustomAttribute && $column->kind === CellKind::Checkbox => $record->getCustomAttributeValue($attribute) === null ? null : $cell,
            in_array($key, ['created_at', 'updated_at'], true) => array_filter(['text' => $this->dates->history($board, $record, $key, $keys, $zone)]),
            $key === 'creator' && isset($cell['text']) && ! $board->state->showLabels => ['text' => __('filament/pages/boards.card_attributes.created_by', ['name' => $cell['text']])],
            default => $cell,
        };
    }

    /**
     * @return array{description: array{text?: string}, checklist: array{text: string, title: string, done: bool}|null}
     */
    private function summary(Task $task, ?CustomAttribute $description): array
    {
        $html = $description instanceof CustomAttribute ? $task->getCustomAttributeValue($description) : null;
        $html = is_string($html) ? $html : '';
        $progress = ChecklistHtml::progress($html);

        return [
            'description' => array_filter(['text' => Str::limit(PlainText::fromHtmlWithoutTaskMarkers($html))]),
            'checklist' => $progress === null ? null : [
                'text' => "{$progress['checked']}/{$progress['total']}",
                'title' => trans_choice('filament/pages/boards.tasks.checklist_progress_tooltip', $progress['total'], $progress),
                'done' => $progress['checked'] === $progress['total'],
            ],
        ];
    }
}
