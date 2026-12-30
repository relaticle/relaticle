<?php

declare(strict_types=1);

namespace App\Domain\Boards\Actions;

use App\Actions\CustomAttributes\SetCustomAttributeOptions;
use App\Domain\Boards\Data\BoardColumn;
use App\Domain\Boards\Data\OpenedBoard;
use App\Domain\Boards\Support\ColumnOptions;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a column with its option. Its cards stay, without a value.
 */
final readonly class DeleteBoardColumn
{
    public function __construct(private SetCustomAttributeOptions $options) {}

    public function execute(User $user, OpenedBoard $board, BoardColumn $column): void
    {
        abort_if($column->isNoValue(), 422);

        $options = ColumnOptions::of($board->field);
        $shown = array_filter($board->shownColumns(), static fn (BoardColumn $shown): bool => ! $shown->isNoValue());

        throw_if(count($options) === 1, $this->refusal($board, 'delete_only'));
        throw_if(array_column($shown, 'id') === [$column->id], $this->refusal($board, 'delete_last_visible'));

        $this->options->execute($user, $board->field, [
            'options' => array_values(array_filter($options, static fn (array $option): bool => $option['id'] !== $column->id)),
            'replacements' => [$column->id => null],
            'removed' => [$column->id],
        ], capsClears: false);
    }

    private function refusal(OpenedBoard $board, string $reason): ValidationException
    {
        return ValidationException::withMessages(['column' => __("filament/pages/boards.stage_menu.{$reason}", ['noun' => $board->noun()])]);
    }
}
