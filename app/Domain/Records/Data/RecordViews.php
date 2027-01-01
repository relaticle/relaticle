<?php

declare(strict_types=1);

namespace App\Domain\Records\Data;

use App\Enums\SavedViewType;
use App\Models\SavedView;
use App\Models\TablePreference;
use Illuminate\Database\Eloquent\Collection;

/**
 * The views a member can open on a record type, the built-in ones and their own, in the order they arranged them.
 */
final readonly class RecordViews
{
    public const string LIST = 'list';

    public const string BOARD = 'board';

    public const string CARDS = 'cards';

    /**
     * @param  Collection<int, SavedView>  $saved
     * @param  list<string>  $order  built-in views by name, saved views by id
     * @param  ?TablePreference  $preference  how the member left the record type
     */
    public function __construct(public Collection $saved, public array $order, public ?TablePreference $preference) {}

    public function find(?string $id): ?SavedView
    {
        return $this->saved->find($id);
    }

    public function table(?string $id): ?SavedView
    {
        return $this->ofType(SavedViewType::Table, $id);
    }

    public function board(?string $id): ?SavedView
    {
        return $this->ofType(SavedViewType::Board, $id);
    }

    public function isBoard(string $key): bool
    {
        return $key === self::BOARD || $this->board($key) instanceof SavedView;
    }

    /**
     * @return self::LIST|self::BOARD|self::CARDS
     */
    public function layout(string $key): string
    {
        return match (true) {
            $this->isBoard($key) => self::BOARD,
            $key === self::CARDS => self::CARDS,
            default => self::LIST,
        };
    }

    public function hasBoard(): bool
    {
        return in_array(self::BOARD, $this->order, true);
    }

    private function ofType(SavedViewType $type, ?string $id): ?SavedView
    {
        $view = $this->find($id);

        return $view?->type === $type ? $view : null;
    }
}
