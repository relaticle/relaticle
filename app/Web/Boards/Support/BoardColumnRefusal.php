<?php

declare(strict_types=1);

namespace App\Web\Boards\Support;

use App\Domain\Boards\Data\OpenedBoard;
use App\Exceptions\OptionsChangedException;
use Illuminate\Validation\ValidationException;

/**
 * Why a column could not be changed, in the words of the board.
 */
final readonly class BoardColumnRefusal
{
    public static function of(ValidationException $exception, OpenedBoard $board, ?string $name): ValidationException
    {
        $isNameTaken = $name !== null && array_any($exception->validator->failed(), static fn (array $rules): bool => array_key_exists('Distinct', $rules));

        return ValidationException::withMessages(['column' => match (true) {
            $exception instanceof OptionsChangedException => __('filament/pages/boards.stage_menu.changed', ['noun' => $board->noun()]),
            $isNameTaken => __('filament/pages/boards.stage_menu.name_taken', ['noun' => $board->noun(), 'name' => $name]),
            default => (string) collect($exception->errors())->flatten()->first(),
        }]);
    }
}
