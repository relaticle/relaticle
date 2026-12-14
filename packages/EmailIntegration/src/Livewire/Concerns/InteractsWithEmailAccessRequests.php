<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Livewire\Concerns;

use App\Models\User;
use App\Support\LikePattern;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Relaticle\EmailIntegration\Actions\ApproveEmailAccessRequestAction;
use Relaticle\EmailIntegration\Actions\CancelEmailAccessRequestAction;
use Relaticle\EmailIntegration\Actions\DenyEmailAccessRequestAction;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Filament\Actions\CancelAccessRequestAction;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Services\EmailSearchService;

trait InteractsWithEmailAccessRequests
{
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
            ->columns([
                TextColumn::make('requester.name')
                    ->label(__('filament/pages/email-access-requests.columns.requested_by'))
                    ->searchable($isHistory)
                    ->visible(fn (): bool => ! $this->isShowingSent()),
                TextColumn::make('owner.name')
                    ->label(__('filament/pages/email-access-requests.columns.sent_to'))
                    ->searchable($isHistory)
                    ->visible($this->isShowingSent(...)),
                TextColumn::make('email.subject')
                    ->label(__('filament/pages/email-access-requests.columns.email'))
                    ->searchable($isHistory, query: $this->searchVisibleEmailSubject(...))
                    ->getStateUsing(fn (EmailAccessRequest $request): string => $request->visibleSubject($this->authUser()))
                    ->description(fn (EmailAccessRequest $request): ?string => $request->visibleContext($this->authUser()))
                    ->wrap()
                    ->extraAttributes(['class' => 'wrap-anywhere max-sm:[&_.fi-ta-text-item]:line-clamp-none!']),
                TextColumn::make('tier_requested')
                    ->label(__('filament/pages/email-access-requests.columns.access'))
                    ->badge()
                    ->description(fn (EmailAccessRequest $request): ?string => ! $this->isShowingSent() && $request->isOpen() ? $request->email?->sharingRestriction() : null)
                    ->formatStateUsing(fn (EmailAccessRequest $request): string => $request->accessLabel()),
                TextColumn::make('status')->badge(),
                TextColumn::make('created_at')
                    ->label(__('filament/pages/email-access-requests.columns.requested'))
                    ->since()
                    ->sortable($isHistory),
            ])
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
                    'accessRequests as viewer_has_pending_access_request' => fn (Builder $requests): Builder => $requests
                        ->where('requester_id', $user->getKey())
                        ->scopes(['open']),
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
                    $this->dispatch('review-email-access', requestId: $request->getKey());

                    return;
                }

                $this->dispatch('open-email-from-access-request', emailId: $request->email_id);
            });
    }

    private function needsReview(EmailAccessRequest $request): bool
    {
        return ! $this->isShowingSent() && $request->isOpen() && $request->requiresReview() && $request->email?->sharingRestriction() === null;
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
            ->icon('lucide-check')
            ->color('success')
            ->visible(fn (EmailAccessRequest $request): bool => ! $this->isShowingSent()
                && $request->isOpen()
                && ! $request->requiresReview()
                && $request->email?->sharingRestriction() === null
                && $this->canOpenEmail($request))
            ->action(function (EmailAccessRequest $request): void {
                $accessRequest = EmailAccessRequest::query()->with(['email', 'owner', 'requester'])->whereKey($request->getKey())->where('owner_id', $this->authUser()->getKey())->first();

                if ($accessRequest === null || $accessRequest->requiresReview()) {
                    return;
                }

                $approved = resolve(ApproveEmailAccessRequestAction::class)->execute($accessRequest, $this->authUser());
                $this->afterDecision($approved, 'approved', ! $approved && $accessRequest->fresh()?->isOpen());
            });
    }

    private function denyAccessRequestAction(): Action
    {
        return Action::make('denyAccessRequest')
            ->label(__('filament/pages/email-access-requests.actions.deny.label'))
            ->color('danger')
            ->visible(fn (EmailAccessRequest $request): bool => ! $this->isShowingSent() && $request->isOpen())
            ->requiresConfirmation()
            ->modalHeading(__('filament/pages/email-access-requests.actions.deny.modal_heading'))
            ->modalDescription(fn (EmailAccessRequest $request): string => __('filament/pages/email-access-requests.actions.deny.modal_description', ['name' => $request->requester->name ?? __('filament/pages/email-access-requests.actions.fallback_user')]))
            ->modalSubmitActionLabel(__('filament/pages/email-access-requests.actions.deny.modal_submit_label'))
            ->action(function (EmailAccessRequest $request): void {
                $accessRequest = EmailAccessRequest::query()->with(['requester'])->whereKey($request->getKey())->where('owner_id', $this->authUser()->getKey())->first();

                if ($accessRequest === null) {
                    return;
                }

                $this->afterDecision(resolve(DenyEmailAccessRequestAction::class)->execute($accessRequest, $this->authUser()), 'denied');
            });
    }

    private function cancelAccessRequestAction(): Action
    {
        return CancelAccessRequestAction::make()
            ->visible(fn (EmailAccessRequest $request): bool => $this->isShowingSent() && $request->isOpen())
            ->action(function (EmailAccessRequest $request): void {
                $accessRequest = EmailAccessRequest::query()->whereKey($request->getKey())->where('requester_id', $this->authUser()->getKey())->first();

                if ($accessRequest === null) {
                    return;
                }

                $this->afterDecision(resolve(CancelEmailAccessRequestAction::class)->execute($accessRequest, $this->authUser()), 'cancelled');
            });
    }

    private function afterDecision(bool $decided, string $outcome, bool $sharingBlocked = false): void
    {
        $this->refresh();
        $this->dispatch('access-requests:changed');
        $this->dispatch('databaseNotificationsSent');

        $notification = Notification::make();

        if ($decided) {
            $notification->success()->title(__("filament/pages/email-access-requests.notifications.{$outcome}"));
        } else {
            $notification->warning()->title($sharingBlocked
                ? __('filament/pages/record-emails.notifications.sharing_unavailable.title')
                : __('filament/pages/email-access-requests.notifications.no_longer_pending'));
        }

        $notification->send();
    }

    private function authUser(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
