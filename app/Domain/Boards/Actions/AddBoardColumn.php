<?php

declare(strict_types=1);

namespace App\Domain\Boards\Actions;

use App\Actions\CustomAttributes\SetCustomAttributeOptions;
use App\Domain\Boards\Data\OpenedBoard;
use App\Domain\Boards\Support\ColumnOptions;
use App\Enums\OptionColor;
use App\Models\User;

final readonly class AddBoardColumn
{
    public function __construct(private SetCustomAttributeOptions $options) {}

    public function execute(User $user, OpenedBoard $board, string $name, ?string $color = null): void
    {
        $this->options->execute($user, $board->field, [
            'options' => [...ColumnOptions::of($board->field), ['name' => $name, 'color' => $color ?? OptionColor::FOR_NEW_OPTION->value]],
            'removed' => [],
        ], keepsColors: $color === null);
    }
}
