<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Livewire;

use App\Filament\Components\Tables\RelatedRecordColumns;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DateTimePicker;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Relaticle\EmailIntegration\Actions\CancelQueuedEmailAction;
use Relaticle\EmailIntegration\Actions\RescheduleQueuedEmailAction;
use Relaticle\EmailIntegration\Actions\RetryFailedEmailAction;
use Relaticle\EmailIntegration\Contracts\LinkedMail;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Enums\OutboxTab;
use Relaticle\EmailIntegration\Exceptions\LinkedMailRefused;
use Relaticle\EmailIntegration\Models\Email;
use RuntimeException;

/**
 * The Outbox tab of the email page.
 */
final class OutboxTable extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    /**
     * @var array<string, mixed>|null
     */
    #[Url]
    public ?array $tableFilters = null;

    /** @var array<string, ?string> */
    private array $reviewUrls = [];

    public function table(Table $table): Table
    {
        return $table
            ->query($this->buildQuery())
            ->filters([$this->statusFilter()])
            ->emptyStateHeading(__('filament/pages/email-inbox.outbox.empty.heading'))
            ->emptyStateDescription(__('filament/pages/email-inbox.outbox.empty.description'))
            ->emptyStateIcon('lucide-clock')
            ->columns(RelatedRecordColumns::forPhone([
                TextColumn::make('subject')->limit(50)->searchable(),
                TextColumn::make('participants_to')
                    ->label(__('filament/pages/email-outbox.columns.recipients'))
                    ->state(fn (Email $record): string => $record->participants
                        ->where('role', 'to')->pluck('email_address')->implode(', ')),
                TextColumn::make('status')->badge(),
                TextColumn::make('scheduled_for')->dateTime()->label(__('filament/pages/email-outbox.columns.scheduled_for')),
                TextColumn::make('priority')->label(__('filament/pages/email-outbox.columns.type'))->badge(),
                TextColumn::make('last_error')
                    ->visible(fn (): bool => $this->isShowingFailed())
                    ->wrap(),
            ], ['scheduled_for' => null]))
            ->recordActions($this->rowActions())
            ->toolbarActions([
                BulkAction::make('bulkCancel')
                    ->label(__('filament/pages/email-outbox.actions.bulk_cancel'))
                    ->color('danger')
                    ->icon('lucide-x')
                    ->requiresConfirmation()
                    ->action(function (Collection $records): void {
                        $cancelled = 0;
                        $skipped = 0;
                        $action = resolve(CancelQueuedEmailAction::class);
                        foreach ($records as $record) {
                            if (! $record instanceof Email) {
                                continue;
                            }

                            try {
                                // The pre-check on $record->status uses stale, table-loaded
                                // data; the action re-locks the row and throws if it is no
                                // longer QUEUED (e.g. it transitioned to SENDING since render).
                                // Skip those rather than aborting the whole batch.
                                $action->execute($record);
                                $cancelled++;
                            } catch (RuntimeException) {
                                $skipped++;
                            }
                        }

                        $title = $skipped > 0
                            ? __('filament/pages/email-outbox.notifications.bulk_cancelled_with_skipped', ['cancelled' => $cancelled, 'skipped' => $skipped])
                            : trans_choice('filament/pages/email-outbox.notifications.bulk_cancelled', $cancelled);

                        $this->dispatch('outbox:changed');
                        Notification::make()->title($title)->success()->send();
                    }),
            ]);
    }

    /**
     * @return list<Action>
     */
    private function rowActions(): array
    {
        return [
            Action::make('cancel')
                ->label(__('filament/pages/email-outbox.actions.cancel'))
                ->icon('lucide-x')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading(__('filament/pages/email-outbox.cancel_confirmation.heading'))
                ->modalDescription(__('filament/pages/email-outbox.cancel_confirmation.description'))
                ->modalSubmitActionLabel(__('filament/pages/email-outbox.cancel_confirmation.submit'))
                ->modalCancelActionLabel(__('filament/pages/email-outbox.cancel_confirmation.keep'))
                ->visible(fn (Email $record): bool => $record->status === EmailStatus::QUEUED)
                ->action(function (Email $record): void {
                    try {
                        resolve(CancelQueuedEmailAction::class)->execute($record);
                    } catch (LinkedMailRefused $refusal) {
                        $this->refused($refusal);

                        return;
                    }
                    $this->dispatch('outbox:changed');
                    Notification::make()->title(__('filament/pages/email-outbox.notifications.cancelled'))->success()->send();
                }),
            $this->rescheduleAction(),
            Action::make('review')
                ->label(__('filament/emails/composer.linked.open'))
                ->icon('lucide-list-checks')
                ->visible(fn (Email $record): bool => $this->reviewUrl($record) !== null)
                ->url(fn (Email $record): ?string => $this->reviewUrl($record)),
            Action::make('retry')
                ->label(__('filament/pages/email-outbox.actions.retry'))
                ->icon('lucide-refresh-cw')
                ->color('warning')
                ->visible(fn (Email $record): bool => $record->status === EmailStatus::FAILED)
                ->action(function (Email $record): void {
                    try {
                        resolve(RetryFailedEmailAction::class)->execute($record);
                    } catch (LinkedMailRefused $refusal) {
                        $this->refused($refusal);

                        return;
                    }
                    $this->dispatch('outbox:changed');
                    Notification::make()->title(__('filament/pages/email-outbox.notifications.retry_queued'))->success()->send();
                }),
        ];
    }

    private function rescheduleAction(): Action
    {
        return Action::make('reschedule')
            ->label(__('filament/pages/email-outbox.actions.reschedule'))
            ->icon('lucide-clock')
            ->visible(fn (Email $record): bool => $record->status === EmailStatus::QUEUED)
            ->schema([
                DateTimePicker::make('scheduled_for')
                    ->label(__('filament/pages/email-outbox.actions.reschedule_field'))
                    ->native(false)
                    ->seconds(false)
                    ->minDate(now())
                    ->required(),
            ])
            ->fillForm(fn (Email $record): array => ['scheduled_for' => $record->scheduled_for])
            ->modalSubmitActionLabel(__('filament/pages/email-outbox.actions.reschedule'))
            ->action(function (Email $record, array $data): void {
                resolve(RescheduleQueuedEmailAction::class)->execute($record, Date::parse((string) $data['scheduled_for']));
                Notification::make()->title(__('filament/pages/email-outbox.notifications.rescheduled'))->success()->send();
            });
    }

    private function refused(LinkedMailRefused $refusal): void
    {
        Notification::make()->danger()->title(__('filament/pages/email-outbox.notifications.refused'))->body($refusal->getMessage())->send();
    }

    private function reviewUrl(Email $record): ?string
    {
        $key = (string) $record->getKey();
        if (! array_key_exists($key, $this->reviewUrls)) {
            $this->reviewUrls[$key] = resolve(LinkedMail::class)->reviewUrl($record);
        }

        return $this->reviewUrls[$key];
    }

    /**
     * Re-render when a send is queued or cancelled, so the list matches the
     * outbox badge without a page reload.
     */
    #[On('outbox:changed')]
    public function refresh(): void {}

    public function render(): View
    {
        return view('email-integration::livewire.table');
    }

    /**
     * @return Builder<Email>
     */
    private function buildQuery(): Builder
    {
        return Email::query()
            ->with(['participants'])
            ->where('workspace_id', filament()->getTenant()?->getKey())
            ->where('user_id', auth()->id())
            ->where('direction', EmailDirection::OUTBOUND);
    }

    private function statusFilter(): SelectFilter
    {
        return SelectFilter::make('status_tab')
            ->label(__('filament/pages/email-outbox.filters.status'))
            ->options($this->statusFilterOptions())
            ->default(OutboxTab::QUEUED->value)
            ->selectablePlaceholder(false)
            ->resetState(['value' => OutboxTab::QUEUED->value])
            ->indicateUsing(function (array $state): Indicator {
                $tab = OutboxTab::tryFrom((string) ($state['value'] ?? '')) ?? OutboxTab::QUEUED;

                return Indicator::make(__('filament/pages/email-outbox.filters.status_indicator', ['status' => $tab->getLabel()]))
                    ->removable($tab !== OutboxTab::QUEUED);
            })
            ->query(fn (Builder $query, array $data): Builder => $this->applyStatusTab(
                $query,
                OutboxTab::tryFrom((string) ($data['value'] ?? '')) ?? OutboxTab::QUEUED,
            ));
    }

    private function isShowingFailed(): bool
    {
        return ($this->getTableFilterState('status_tab')['value'] ?? null) === OutboxTab::FAILED->value;
    }

    /**
     * @return array<string, string>
     */
    private function statusFilterOptions(): array
    {
        return collect(OutboxTab::cases())
            ->mapWithKeys(fn (OutboxTab $tab): array => [$tab->value => $tab->getLabel()])
            ->all();
    }

    /**
     * @param  Builder<Email>  $query
     * @return Builder<Email>
     */
    private function applyStatusTab(Builder $query, OutboxTab $tab): Builder
    {
        $dueCutoff = $this->queuedDueCutoff();

        return match ($tab) {
            OutboxTab::SCHEDULED => $query->where('status', EmailStatus::QUEUED)
                ->whereNotNull('scheduled_for')->where('scheduled_for', '>', $dueCutoff)
                ->whereNot(fn (Builder $held): Builder => $held->createdOverMcp()),
            OutboxTab::QUEUED => $query->where('status', EmailStatus::QUEUED)
                ->where(fn (Builder $dueQuery): Builder => $dueQuery
                    ->whereNull('scheduled_for')
                    ->orWhere('scheduled_for', '<=', $dueCutoff)
                    ->orWhere(fn (Builder $held): Builder => $held->createdOverMcp())),
            OutboxTab::SENDING => $query->where('status', EmailStatus::SENDING),
            OutboxTab::FAILED => $query->where('status', EmailStatus::FAILED),
            OutboxTab::SENT => $query->where('status', EmailStatus::SENT)->where('sent_at', '>=', now()->subDay()),
        };
    }

    // An undo window and an assistant's hold are not scheduled sends, so the queued tab
    // shows both at once, matching the outbox badge.
    private function queuedDueCutoff(): CarbonInterface
    {
        return now()->addSeconds(Config::integer('email-integration.outbox.undo_send_window_seconds'));
    }
}
