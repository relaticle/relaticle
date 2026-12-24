<?php

declare(strict_types=1);

namespace App\Livewire\App\AccessTokens;

use App\Livewire\BaseLivewireComponent;
use App\Models\PersonalAccessToken;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Hidden;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use Livewire\Attributes\On;

final class ManageAccessTokens extends BaseLivewireComponent implements HasTable
{
    use InteractsWithTable;

    #[On('tokenCreated')]
    public function refreshTokenList(): void
    {
        // Filament table auto-refreshes on Livewire re-render
    }

    public function table(Table $table): Table
    {
        $user = $this->authUser();

        return $table
            ->heading(__('access-tokens.sections.manage.title'))
            ->description(__('access-tokens.sections.manage.description'))
            ->query(
                fn (): Builder => PersonalAccessToken::query()
                    ->with('workspace')
                    ->where('tokenable_type', $user->getMorphClass())
                    ->where('tokenable_id', $user->getKey()),
            )
            ->columns([
                TextColumn::make('name')->label(__('access-tokens.table.columns.name'))->searchable()->extraCellAttributes(['data-column-title' => '1']),
                TextColumn::make('workspace.name')
                    ->label(__('access-tokens.table.columns.workspace'))
                    ->placeholder(__('access-tokens.table.placeholders.no_workspace')),
                TextColumn::make('abilities')
                    ->label(__('access-tokens.table.columns.abilities'))
                    ->badge()
                    ->visibleFrom('sm')
                    ->formatStateUsing(
                        fn (string $state): string => $state === '*'
                            ? __('access-tokens.permissions.all')
                            : CreateAccessToken::permissionLabel($state),
                    ),
                TextColumn::make('expires_at')
                    ->label(__('access-tokens.table.columns.expires_at'))
                    ->extraAttributes(['data-phone-label' => __('access-tokens.table.columns.expires_at')])
                    ->date()
                    ->placeholder(__('access-tokens.table.placeholders.never')),
                TextColumn::make('last_used_at')
                    ->label(__('access-tokens.table.columns.last_used_at'))
                    ->extraCellAttributes(['data-phone-line' => '1'])
                    ->extraAttributes(['data-phone-label' => __('access-tokens.table.columns.last_used_at')])
                    ->since()
                    ->dateTimeTooltip()
                    ->placeholder(__('access-tokens.table.placeholders.never')),
                TextColumn::make('created_at')
                    ->label(__('access-tokens.table.columns.created_at'))
                    ->since()
                    ->dateTimeTooltip(),
            ])
            ->actions([
                $this->permissionsAction(),
                DeleteAction::make()
                    ->iconButton()
                    ->after(
                        fn () => $this->sendNotification(
                            title: __('access-tokens.notifications.deleted'),
                        ),
                    ),
            ])
            ->emptyStateHeading(__('access-tokens.empty_state.heading'))
            ->emptyStateDescription(__('access-tokens.empty_state.description'))
            ->paginated(false);
    }

    private function permissionsAction(): Action
    {
        return Action::make('permissions')
            ->label(__('access-tokens.modals.permissions.action_label'))
            ->icon('lucide-lock')
            ->iconButton()
            ->tooltip(__('access-tokens.modals.permissions.tooltip'))
            ->modalHeading(fn (PersonalAccessToken $record): string => __('access-tokens.modals.permissions.heading', ['name' => $record->name]))
            ->modalWidth(Width::Large)
            ->fillForm(
                fn (PersonalAccessToken $record): array => [
                    'workspace_id' => $record->workspace_id,
                    'permissions' => array_values(array_intersect(
                        $record->abilities ?? [],
                        CreateAccessToken::grantablePermissions($record->workspace_id),
                    )),
                ],
            )
            ->schema([
                Hidden::make('workspace_id'),
                CreateAccessToken::permissionsCheckboxList(),
            ])
            ->action(function (
                PersonalAccessToken $record,
                array $data,
            ): void {
                $record
                    ->forceFill([
                        'abilities' => array_values(array_intersect(
                            $data['permissions'] ?? [],
                            CreateAccessToken::grantablePermissions($record->workspace_id),
                        )),
                    ])
                    ->save();

                $this->sendNotification(
                    title: __('access-tokens.notifications.permissions_updated'),
                );
            });
    }

    public function render(): View
    {
        return view('livewire.app.access-tokens.manage-access-tokens');
    }
}
