<?php

declare(strict_types=1);

namespace App\Domain\Boards\Actions;

use App\Actions\CustomAttributes\SetCustomAttributeOptions;
use App\Domain\Boards\Data\BoardColumn;
use App\Domain\Boards\Data\OpenedBoard;
use App\Domain\Boards\Support\ColumnOptions;
use App\Models\User;

/**
 * Renames a column, colors it, or lets confetti fly when a card lands in it.
 */
final readonly class ChangeBoardColumn
{
    public function __construct(private SetCustomAttributeOptions $options) {}

    /**
     * @param  array{name?: string, was?: string, color?: string, celebrate?: bool}  $change
     */
    public function execute(User $user, OpenedBoard $board, BoardColumn $column, array $change): void
    {
        abort_if($column->isNoValue(), 422);

        if ($this->holds($board, $column, $change)) {
            return;
        }

        $this->options->execute($user, $board->field, [
            'options' => array_map(static fn (array $option): array => $option['id'] === $column->id ? [...$option, ...$change] : $option, ColumnOptions::of($board->field)),
            'removed' => [],
        ]);
    }

    /**
     * @param  array{name?: string, was?: string, color?: string, celebrate?: bool}  $change
     */
    private function holds(OpenedBoard $board, BoardColumn $column, array $change): bool
    {
        return ($change['name'] ?? $column->name) === $column->name
            && ($change['celebrate'] ?? $column->celebrates) === $column->celebrates
            && (! isset($change['color']) || ($board->field->settings->enable_option_colors && strcasecmp($change['color'], (string) $column->storedColor) === 0));
    }
}
