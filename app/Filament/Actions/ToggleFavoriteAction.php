<?php

declare(strict_types=1);

namespace App\Filament\Actions;

use App\Actions\Favorites\AddFavoriteRecord;
use App\Actions\Favorites\RemoveFavoriteRecord;
use App\Models\Company;
use App\Models\Favorite;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Support\Enums\Size;
use Livewire\Component;

final class ToggleFavoriteAction extends Action
{
    public static function getDefaultName(): string
    {
        return 'toggleFavorite';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $label = fn (): string => $this->isStarred() ? __('favorites.actions.remove') : __('favorites.actions.add');

        $this
            ->link()
            ->hiddenLabel()
            ->color('gray')
            ->size(Size::Small)
            ->icon('lucide-star')
            ->extraAttributes(fn (): array => [
                'aria-pressed' => $this->isStarred() ? 'true' : 'false',
                'class' => $this->isStarred() ? '[&_.fi-icon]:fill-warning-400 [&_.fi-icon]:text-warning-500' : '',
            ])
            ->hidden(fn (): bool => $this->crmRecord()->trashed())
            ->label($label)
            ->tooltip($label)
            ->action(function (Component $livewire): void {
                $user = $this->member();
                $record = $this->crmRecord();

                $this->isStarred()
                    ? resolve(RemoveFavoriteRecord::class)->execute($user, $record)
                    : resolve(AddFavoriteRecord::class)->execute($user, $record);

                $livewire->dispatch('refresh-favorites');
            });
    }

    private function member(): User
    {
        /** @var User */
        return auth()->user();
    }

    private function crmRecord(): Company|People|Opportunity
    {
        /** @var Company|People|Opportunity */
        return $this->getRecord();
    }

    private function isStarred(): bool
    {
        return Favorite::ownedFor($this->member(), $this->crmRecord()) instanceof Favorite;
    }
}
