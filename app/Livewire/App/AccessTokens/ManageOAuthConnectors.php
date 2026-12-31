<?php

declare(strict_types=1);

namespace App\Livewire\App\AccessTokens;

use App\Actions\Mcp\RevokeOAuthConnector;
use App\Domain\Account\Queries\ConnectedAppsQuery;
use App\Livewire\BaseLivewireComponent;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use Laravel\Passport\Client;

/**
 * Lists the OAuth clients (Claude, ChatGPT, any MCP client) this user has authorized,
 * so the revocation the privacy policy promises actually exists.
 */
final class ManageOAuthConnectors extends BaseLivewireComponent implements HasTable
{
    use InteractsWithTable;

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('access-tokens.connectors.title'))
            ->description(__('access-tokens.connectors.description'))
            ->query(fn (): Builder => resolve(ConnectedAppsQuery::class)->of($this->authUser()))
            ->columns([
                TextColumn::make('name')->label(__('access-tokens.connectors.columns.name'))->extraCellAttributes(['data-column-title' => '1']),
                TextColumn::make('bound_workspace')
                    ->label(__('access-tokens.connectors.columns.workspace'))
                    ->placeholder(__('access-tokens.table.placeholders.no_workspace')),
                TextColumn::make('active_tokens_count')
                    ->label(__('access-tokens.connectors.columns.active_tokens'))
                    ->extraAttributes(['data-phone-label' => __('access-tokens.connectors.columns.active_tokens')])
                    ->badge(),
                TextColumn::make('created_at')
                    ->label(__('access-tokens.table.columns.created_at'))
                    ->since()
                    ->dateTimeTooltip(),
            ])
            ->recordActions([
                Action::make('revoke')
                    ->label(__('access-tokens.connectors.actions.revoke'))
                    ->icon('lucide-ban')
                    ->iconButton()
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(__('access-tokens.connectors.modals.revoke.title'))
                    ->modalDescription(__('access-tokens.connectors.modals.revoke.description'))
                    ->action(function (Client $record, RevokeOAuthConnector $revoke): void {
                        $revoke->execute($this->authUser(), (string) $record->getKey());

                        $this->sendNotification(
                            title: __('access-tokens.connectors.notifications.revoked'),
                        );
                    }),
            ])
            ->emptyStateHeading(__('access-tokens.connectors.empty_state.heading'))
            ->emptyStateDescription(__('access-tokens.connectors.empty_state.description'))
            ->paginated(false);
    }

    public function render(): View
    {
        return view('livewire.app.access-tokens.manage-oauth-connectors');
    }
}
