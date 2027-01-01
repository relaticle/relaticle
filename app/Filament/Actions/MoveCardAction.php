<?php

declare(strict_types=1);

namespace App\Filament\Actions;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Flowforge\Modern\BoardResourcePage;

final class MoveCardAction extends Action
{
    public static function getDefaultName(): string
    {
        return 'moveTo';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament/pages/boards.move_to.label'))
            ->icon('lucide-arrow-right-left')
            ->authorize('update')
            ->modalHeading(__('filament/pages/boards.move_to.label'))
            ->modalDescription(fn (Model $record, BoardResourcePage $livewire): string => (string) $record->getAttribute($livewire->getBoard()->getRecordTitleAttribute()))
            ->modalWidth(Width::Small)
            ->modalAlignment(Alignment::Start)
            ->modalSubmitAction(false)
            ->modalCancelAction(false)
            ->modalContent(fn (Model $record, BoardResourcePage $livewire): View => view('filament.app.board-move-card', [
                'columns' => $livewire->getBoard()->getColumns(),
                'currentColumn' => $livewire->getBoard()->getRecordColumnId($record),
            ]))
            // A phone row lists the columns itself, so it arrives with the one that was picked.
            ->modalHidden(fn (array $arguments): bool => filled($arguments['to'] ?? null))
            ->action(function (Model $record, array $arguments, BoardResourcePage $livewire): void {
                $from = $livewire->getBoard()->getRecordColumnId($record);
                $to = (string) ($arguments['to'] ?? '');

                if ($livewire->moveCard((string) $record->getKey(), $to)) {
                    self::notifyMoved((string) $record->getKey(), $from, $livewire->getBoard()->getColumn($to)?->getLabel());
                }
            });
    }

    public static function notifyMoved(string $card, string $from, string|Htmlable|null $column): void
    {
        Notification::make()
            ->success()
            ->title(__('filament/pages/boards.move_to.moved', ['column' => $column instanceof Htmlable ? strip_tags($column->toHtml()) : e($column)]))
            ->actions($from === '' ? [] : [
                Action::make('undo')
                    ->label(__('filament/pages/boards.view_settings.undo'))
                    ->dispatch('undo-card-move', ['card' => $card, 'column' => $from])
                    ->close(),
            ])
            ->send();
    }
}
