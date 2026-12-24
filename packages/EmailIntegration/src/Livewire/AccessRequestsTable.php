<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Livewire;

use App\Models\User;
use App\Support\LikePattern;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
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
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Relaticle\EmailIntegration\Actions\ApproveEmailAccessRequestAction;
use Relaticle\EmailIntegration\Actions\CancelEmailAccessRequestAction;
use Relaticle\EmailIntegration\Actions\DenyEmailAccessRequestAction;
use Relaticle\EmailIntegration\Enums\AccessApprovalOutcome;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Filament\Actions\CancelAccessRequestAction;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Services\EmailSearchService;

final class AccessRequestsTable extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    /** @var array<string, mixed>|null */
    #[Url]
    public ?array $tableFilters = null;

    #[Url(as: 'request')]
    public ?string $requestId = null;

    #[On('inbox-requests:changed')]
    public function refresh(): void
    {
        $this->flushCachedTableRecords();

        if ($this->getTablePage() > 1) {
            $records = $this->getTableRecords();

            if ($records instanceof LengthAwarePaginator && $records->currentPage() > $records->lastPage()) {
                $this->setPage($records->lastPage());
                $this->flushCachedTableRecords();
            }
        }
    }

    public function render(): View
    {
        return view('email-integration::livewire.access-requests-table');
    }

    public function table(Table $table): Table
    {
        $isHistory = $this->requestId === null;

        return $table
            ->query($this->requestsQuery(...))
            ->defaultSort('created_at', 'desc')
            ->columnManager($isHistory)
            ->paginated($isHistory)
            ->searchPlaceholder(__('filament/pages/email-access-requests.search.placeholder'))
            ->emptyStateIcon('lucide-key')
            ->emptyStateHeading($this->accessRequestsEmptyHeading(...))
            ->emptyStateDescription($this->accessRequestsEmptyDescription(...))
            ->emptyStateActions($isHistory ? $this->historyEmptyActions() : [])
            ->columns($this->columns($isHistory))
            ->filters($isHistory ? [
                $this->directionFilter(),
                SelectFilter::make('status')
                    ->label(__('filament/pages/email-access-requests.filters.status'))
                    ->options(EmailAccessRequestStatus::class),
            ] : [])
            ->recordActions([
                $this->openEmailAction(),
                $this->requestAgainAction(),
                $this->approveAccessRequestAction(),
                $this->denyAccessRequestAction(),
                $this->cancelAccessRequestAction(),
            ]);
    }

    /** @return list<TextColumn> */
    private function columns(bool $isHistory): array
    {
        return [
            TextColumn::make('requester.name')
                ->label(__('filament/pages/email-access-requests.columns.requested_by'))
                ->extraCellAttributes(['data-column-title' => '1'])
                ->searchable($isHistory)
                ->visible(fn (): bool => ! $this->isShowingSent()),
            TextColumn::make('owner.name')
                ->label(__('filament/pages/email-access-requests.columns.sent_to'))
                ->extraCellAttributes(['data-column-title' => '1'])
                ->searchable($isHistory)
                ->visible($this->isShowingSent(...)),
            TextColumn::make('email.subject')
                ->label(__('filament/pages/email-access-requests.columns.email'))
                ->searchable($isHistory, query: $this->searchVisibleEmailSubject(...))
                ->getStateUsing(fn (EmailAccessRequest $request): string => $request->visibleSubject($this->authUser()))
                ->description(fn (EmailAccessRequest $request): ?string => $request->visibleContext($this->authUser()))
                ->wrap()
                ->extraAttributes(['class' => 'wrap-anywhere']),
            TextColumn::make('tier_requested')
                ->label(__('filament/pages/email-access-requests.columns.access'))
                ->badge()
                ->description($this->sharingWarning(...))
                ->formatStateUsing(fn (EmailAccessRequest $request): string => $request->accessLabel()),
            TextColumn::make('status')->badge(),
            TextColumn::make('created_at')
                ->label(__('filament/pages/email-access-requests.columns.requested'))
                ->extraCellAttributes(fn (EmailAccessRequest $request): array => [
                    'data-column-trailing' => '1',
                    'data-phone-date' => $request->created_at?->diffForHumans(short: true),
                ])
                ->since()
                ->sortable($isHistory),
        ];
    }

    private function directionFilter(): SelectFilter
    {
        $incoming = __('filament/pages/email-access-requests.filters.incoming');
        $sent = __('filament/pages/email-access-requests.filters.outgoing');

        return SelectFilter::make('direction')
            ->label(__('filament/pages/email-access-requests.filters.direction'))
            ->options(['incoming' => $incoming, 'outgoing' => $sent])
            ->default('incoming')
            ->selectablePlaceholder(false)
            ->resetState(['value' => 'incoming'])
            ->indicateUsing(fn (): Indicator => Indicator::make($this->isShowingSent() ? $sent : $incoming)
                ->removable($this->isShowingSent()))
            ->static();
    }

    private function isShowingSent(): bool
    {
        return $this->requestId !== null || ($this->getTableFilterState('direction')['value'] ?? null) === 'outgoing';
    }

    private function accessRequestsEmptyHeading(): string
    {
        if ($this->requestId !== null) {
            return __('filament/pages/email-access-requests.empty.unavailable');
        }

        if ($this->hasTableSearch()) {
            return __('filament/pages/email-inbox.list_empty.no_results', ['search' => $this->getTableSearch()]);
        }

        $status = $this->filteredStatus();

        if ($status instanceof EmailAccessRequestStatus) {
            return __("filament/pages/email-access-requests.empty.filtered_heading.{$status->value}");
        }

        return $this->isShowingSent()
            ? __('filament/pages/email-access-requests.empty.outgoing_heading')
            : __('filament/pages/email-access-requests.empty.incoming_heading');
    }

    private function accessRequestsEmptyDescription(): ?string
    {
        if ($this->requestId !== null || $this->hasTableSearch()) {
            return null;
        }

        if ($this->filteredStatus() instanceof EmailAccessRequestStatus) {
            return __('filament/pages/email-access-requests.empty.filtered_description');
        }

        return $this->isShowingSent()
            ? __('filament/pages/email-access-requests.empty.outgoing_description')
            : __('filament/pages/email-access-requests.empty.incoming_description');
    }

    /** @return list<Action> */
    private function historyEmptyActions(): array
    {
        return [
            Action::make('clearSearch')
                ->label(__('filament/pages/email-inbox.search.clear'))
                ->color('gray')
                ->visible($this->hasTableSearch(...))
                ->action($this->resetTableSearch(...)),
            Action::make('showAllRequests')
                ->label(__('filament/pages/email-access-requests.empty.show_all'))
                ->color('gray')
                ->visible(fn (): bool => ! $this->hasTableSearch() && $this->filteredStatus() instanceof EmailAccessRequestStatus)
                ->action(function (): void {
                    $this->removeTableFilter('status');
                }),
            Action::make('showSentRequests')
                ->label(__('filament/pages/email-access-requests.empty.show_sent'))
                ->color('gray')
                ->visible(fn (): bool => ! $this->hasTableSearch() && ! $this->filteredStatus() instanceof EmailAccessRequestStatus && ! $this->isShowingSent())
                ->action(function (): void {
                    $this->tableDeferredFilters['direction']['value'] = 'outgoing';
                    $this->applyTableFilters();
                }),
        ];
    }

    private function filteredStatus(): ?EmailAccessRequestStatus
    {
        return EmailAccessRequestStatus::tryFrom((string) ($this->getTableFilterState('status')['value'] ?? ''));
    }

    /** @return Builder<EmailAccessRequest> */
    private function requestsQuery(): Builder
    {
        $user = $this->authUser();

        $query = EmailAccessRequest::query()
            ->with(['requester', 'owner', 'email' => function (BelongsTo $email) use ($user): void {
                $email->with(['shares', 'participants'])->withExists([
                    'accessRequests as viewer_has_pending_access_request' => fn (Builder $requests): Builder => $requests->scopes(['openFrom' => [$user]]),
                ]);
            }])
            ->where('workspace_id', $user->current_workspace_id)
            ->whereHas('email', fn (Builder $query): Builder => $query->where('workspace_id', $user->current_workspace_id))
            ->where(fn (Builder $listed): Builder => $listed
                ->open()
                ->orWhere('status', '!=', EmailAccessRequestStatus::PENDING));

        if (! $this->isShowingSent()) {
            return $query->where('owner_id', $user->getKey());
        }

        return $query->where('requester_id', $user->getKey())
            ->when($this->requestId !== null, fn (Builder $query): Builder => $query->whereKey($this->requestId));
    }

    /**
     * @param  Builder<EmailAccessRequest>  $query
     * @return Builder<EmailAccessRequest>
     */
    private function searchVisibleEmailSubject(Builder $query, string $search): Builder
    {
        $viewer = $this->authUser();
        $term = '%'.LikePattern::escape($search).'%';

        return $query->whereHas('email', function (Builder $emailQuery) use ($term, $viewer): void {
            /** @var Builder<Email> $emailQuery */
            $emailQuery->where('subject', 'ilike', $term);
            resolve(EmailSearchService::class)->whereSubjectVisibleTo($emailQuery, $viewer);
        });
    }

    private function canOpenEmail(EmailAccessRequest $request): bool
    {
        return $request->email instanceof Email && $this->authUser()->can('viewBody', $request->email);
    }

    private function openEmailAction(): Action
    {
        return Action::make('openEmail')
            ->label(fn (EmailAccessRequest $request): string => $this->needsReview($request)
                ? $request->approvalLabel()
                : __('filament/pages/email-access-requests.actions.open_email'))
            ->visible($this->canOpenEmail(...))
            ->action(function (EmailAccessRequest $request): void {
                if ($this->needsReview($request)) {
                    $this->dispatch(EmailAccessNotificationHandler::REVIEW_EVENT, requestId: $request->getKey());

                    return;
                }

                $this->dispatch('open-email-from-access-request', emailId: $request->email_id);
            });
    }

    private function needsReview(EmailAccessRequest $request): bool
    {
        return ! $this->isShowingSent() && $request->isOpen() && $request->requiresReview() && ! $this->isSharingBlocked($request);
    }

    private function sharingWarning(EmailAccessRequest $request): ?string
    {
        if ($this->isShowingSent() || ! $request->isOpen() || ! $this->isSharingBlocked($request)) {
            return null;
        }

        return __('filament/pages/record-emails.notifications.sharing_unavailable.title');
    }

    private function isSharingBlocked(EmailAccessRequest $request): bool
    {
        $email = $request->email;

        return $email instanceof Email && once(fn (): bool => $email->isSharingBlocked());
    }

    private function requestAgainAction(): Action
    {
        return Action::make('requestAgain')
            ->label(__('filament/notifications/email-access-responded.retry'))
            ->visible(fn (EmailAccessRequest $request): bool => $this->isShowingSent()
                && $request->status === EmailAccessRequestStatus::EXPIRED
                && $request->email instanceof Email
                && $this->authUser()->can('requestAccess', $request->email)
                && ! $request->email->getAttribute('viewer_has_pending_access_request'))
            ->action(function (EmailAccessRequest $request): void {
                $this->dispatch('request-email-access', emailId: $request->email_id);
            });
    }

    private function approveAccessRequestAction(): Action
    {
        return Action::make('approveAccessRequest')
            ->label(fn (EmailAccessRequest $request): string => $request->approvalLabel())
            ->visible(fn (EmailAccessRequest $request): bool => ! $this->isShowingSent()
                && $request->isOpen()
                && ! $request->requiresReview()
                && ! $this->isSharingBlocked($request)
                && $this->canOpenEmail($request))
            ->action(function (EmailAccessRequest $request): void {
                if ($request->requiresReview()) {
                    return;
                }

                $request->loadMissing(['owner', 'requester']);
                $this->afterDecision('approved', resolve(ApproveEmailAccessRequestAction::class)->execute($request, $this->authUser()));
            });
    }

    private function denyAccessRequestAction(): Action
    {
        return Action::make('denyAccessRequest')
            ->label(__('filament/pages/email-access-requests.actions.deny.label'))
            ->color('gray')
            ->visible(fn (EmailAccessRequest $request): bool => ! $this->isShowingSent() && $request->isOpen())
            ->requiresConfirmation()
            ->modalHeading(__('filament/pages/email-access-requests.actions.deny.modal_heading'))
            ->modalDescription(fn (EmailAccessRequest $request): string => __('filament/pages/email-access-requests.actions.deny.modal_description', ['name' => $request->requester->name ?? __('filament/pages/email-access-requests.actions.fallback_user')]))
            ->modalSubmitActionLabel(__('filament/pages/email-access-requests.actions.deny.modal_submit_label'))
            ->action(function (EmailAccessRequest $request): void {
                $request->loadMissing('requester');
                $this->afterDecision('denied', resolve(DenyEmailAccessRequestAction::class)->execute($request, $this->authUser()));
            });
    }

    private function cancelAccessRequestAction(): CancelAccessRequestAction
    {
        return CancelAccessRequestAction::make()
            ->visible(fn (EmailAccessRequest $request): bool => $this->isShowingSent() && $request->isOpen())
            ->action(function (EmailAccessRequest $request): void {
                $this->afterDecision('cancelled', resolve(CancelEmailAccessRequestAction::class)->execute($request, $this->authUser()));
            });
    }

    private function afterDecision(string $decision, AccessApprovalOutcome|bool $outcome): void
    {
        $this->refresh();
        $this->dispatch('databaseNotificationsSent');

        $warning = match ($outcome) {
            true => null,
            false => AccessApprovalOutcome::NoLongerPending->warning(),
            default => $outcome->warning(),
        };

        $warning === null
            ? Notification::make()->success()->title(__("filament/pages/email-access-requests.notifications.{$decision}"))->send()
            : Notification::make()->warning()->title($warning)->send();
    }

    private function authUser(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
