<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services;

use Relaticle\Chat\Data\ProposalDockState;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Support\AttributeIcon;
use Relaticle\Chat\Support\RecordNameResolver;

/**
 * How the values of one step are laid out: short ones share a line, long text gets its own row, and an icon stands
 * in for a label only where no other value beside it has the same icon.
 */
final readonly class ProposalDockValues
{
    public const array EMPTY = ['pairs' => [], 'long' => [], 'editing' => null];

    private const int LONG_TEXT = 48;

    /**
     * @param  list<array{display: string, name: string, isNew: bool}>  $links
     * @param  list<string>  $editableCodes
     */
    public function __construct(
        private ProposalDockState $state,
        private PendingAction $step,
        private array $links,
        private array $editableCodes,
    ) {}

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function row(array $row): array
    {
        $values = array_values(array_map(strval(...), array_filter(
            is_array($row['values'] ?? null) ? $row['values'] : [],
            static fn (mixed $value): bool => is_scalar($value) && trim((string) $value) !== '',
        )));
        $text = $this->text($row['new'] ?? $row['value'] ?? null);
        $code = $row['code'] ?? null;

        return [
            ...$row,
            'values' => $values,
            'text' => $text,
            'before' => $this->text($row['old'] ?? null),
            'glyph' => AttributeIcon::path((string) ($row[AttributeIcon::KEY] ?? '')),
            'parts' => $text === null ? [] : RecordNameResolver::chipParts($text, $this->links),
            'isLong' => $text !== null && $values === []
                && ! in_array($row['type'] ?? null, ['boolean', 'link', 'badges'], true)
                && (mb_strlen($text) > self::LONG_TEXT || str_contains($text, "\n")),
            'canEdit' => is_string($code) && in_array($code, $this->editableCodes, true),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, int>  $iconsBeside
     * @return array{pairs: list<array<string, mixed>>, long: list<array<string, mixed>>, editing: array<string, mixed>|null}
     */
    public function line(array $rows, ?int $index = null, array $iconsBeside = [], bool $isEditable = true): array
    {
        $line = self::EMPTY;

        foreach ($rows as $row) {
            if ($this->isShownAbove($row)) {
                continue;
            }

            $row = $this->row($row);
            $row['canEdit'] = $isEditable && $row['canEdit'];

            if ($row['text'] === null && $row['before'] === null && $row['values'] === []) {
                continue;
            }

            if ($row['canEdit'] && $this->isOpen($row, $index)) {
                $line['editing'] = $row;
            } else {
                $line[$row['isLong'] ? 'long' : 'pairs'][] = $row;
            }
        }

        $icons = array_count_values(array_filter(array_column($line['pairs'], AttributeIcon::KEY), is_string(...)));

        $line['pairs'] = array_map(function (array $row) use ($icons, $iconsBeside): array {
            $icon = $row[AttributeIcon::KEY] ?? '';

            return [...$row, 'hidesLabel' => $this->hidesLabel($row, ($icons[$icon] ?? 0) + ($iconsBeside[$icon] ?? 0))];
        }, $line['pairs']);

        return $line;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function isOpen(array $row, ?int $index = null): bool
    {
        return $this->state->editingFieldCode !== null
            && $this->state->editingFieldCode === ($row['code'] ?? null)
            && $this->state->editingStepId === (string) $this->step->getKey()
            && ($index === null || $this->state->cursor === $index);
    }

    /**
     * The line's own heading already names the record. An update keeps the row, because there it is a change.
     *
     * @param  array<string, mixed>  $row
     */
    private function isShownAbove(array $row): bool
    {
        if ($this->step->operation === PendingActionOperation::Update) {
            return false;
        }

        $entity = $this->step->entity_type;

        return isset($row['code'])
            ? $row['code'] === $entity->titleKey()
            : in_array($row['label'] ?? null, $entity->titleLabels(), true);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function hidesLabel(array $row, int $sameIcons): bool
    {
        if (is_string($row['icon'] ?? null) && $row['icon'] !== '') {
            return true;
        }

        // A step approved on its own is shown in full, so no value trades its label for an icon.
        return $row['glyph'] !== null
            && $this->step->operation === PendingActionOperation::Create
            && ! $this->step->needsOwnApproval()
            && ! ($row[AttributeIcon::KEEPS_LABEL] ?? false)
            && $sameIcons === 1;
    }

    private function text(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? (string) $value : null;
    }
}
