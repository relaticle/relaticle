<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Filament\Concerns;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Laravel\Ai\Exceptions\AiException;
use Relaticle\EmailIntegration\Actions\ApproveEmailAccessRequestAction;
use Relaticle\EmailIntegration\Actions\DenyEmailAccessRequestAction;
use Relaticle\EmailIntegration\Actions\MarkEmailAsReadAction;
use Relaticle\EmailIntegration\Actions\RequestEmailAccessAction;
use Relaticle\EmailIntegration\Actions\UpdateEmailSharingAction;
use Relaticle\EmailIntegration\Enums\AccessApprovalOutcome;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailShare;
use Relaticle\EmailIntegration\Models\EmailThread;
use Relaticle\EmailIntegration\Services\EmailThreadSummaryService;

/**
 * Sharing, summarize, and request-access actions for `x-email-integration::email-view`,
 * used by the emails relation manager and the access notification handler.
 *
 * @property ?string $selectedEmailId
 *
 * @method Email|null selectedEmail()
 */
trait HasEmailReaderActions
{
    /**
     * Open the reader overlay only when the viewer has full body access.
     * Metadata and subject-only mail stay on the list with request-access.
     */
    protected function openEmailReader(string $id): bool
    {
        $this->selectedEmailId = $id;
        unset($this->selectedEmail);

        if (! $this->selectedEmail() instanceof Email) {
            $this->selectedEmailId = null;
            unset($this->selectedEmail);

            return false;
        }

        $this->dispatch('composer:dismiss-inline');
        $this->dispatch('composer:resume-draft', emailId: $id);

        resolve(MarkEmailAsReadAction::class)->execute($id, $this->readerUser());

        return true;
    }

    /**
     * @return Collection<int, EmailAccessRequest>
     */
    protected function pendingAccessRequestsFor(Email $email): Collection
    {
        if ($email->user_id !== $this->readerUser()->getKey()) {
            return collect();
        }

        return EmailAccessRequest::query()
            ->with('requester')
            ->where('email_id', $email->getKey())
            ->open()
            ->get();
    }

    protected function manageSharingAction(): Action
    {
        return Action::make('manageSharing')
            ->label(__('filament/pages/record-emails.actions.manage_sharing.label'))
            ->icon('lucide-share-2')
            ->color('gray')
            ->iconButton()
            ->extraAttributes(['class' => 'fi-email-reader-action'])
            ->tooltip(__('filament/pages/record-emails.actions.manage_sharing.label'))
            ->modalHeading(__('filament/pages/record-emails.actions.manage_sharing.modal_heading'))
            ->modalWidth(Width::ExtraLarge)
            ->stickyModalHeader()
            ->stickyModalFooter()
            ->modalSubmitActionLabel(__('filament/pages/record-emails.actions.manage_sharing.submit'))
            ->visible(function (mixed $record = null): bool {
                if (! $record instanceof Email) {
                    return true;
                }

                return $record->user_id === $this->readerUser()->getKey();
            })
            ->schema([
                Section::make(__('filament/pages/record-emails.fields.privacy_tier.label'))
                    ->icon('lucide-globe')
                    ->compact()
                    ->columnSpanFull()
                    ->schema([
                        Radio::make('privacy_tier')
                            ->hiddenLabel()
                            ->options(EmailPrivacyTier::class)
                            ->view('email-integration::forms.sharing-tier-cards')
                            ->viewData(['ariaLabel' => __('filament/pages/record-emails.fields.privacy_tier.label')])
                            ->required(),
                    ]),

                Section::make(__('filament/pages/record-emails.fields.shares.label'))
                    ->description(__('filament/pages/email-inbox.sharing.fields.shares.description'))
                    ->icon('lucide-users')
                    ->compact()
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('shares')
                            ->hiddenLabel()
                            ->defaultItems(0)
                            ->reorderable(false)
                            ->addActionLabel(__('filament/pages/email-inbox.sharing.fields.shares.add_action_label'))
                            ->itemLabel(fn (array $state): string => $this->shareRowLabel($state))
                            ->schema([
                                Fieldset::make()
                                    ->hiddenLabel()
                                    ->columns(3)
                                    ->schema([
                                        Select::make('tier')
                                            ->label(__('filament/pages/record-emails.fields.tier.label'))
                                            ->options(EmailPrivacyTier::class)
                                            ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                                            ->required()
                                            ->columnSpan(1),
                                        Select::make('shared_with')
                                            ->label(__('filament/pages/record-emails.fields.shared_with.label'))
                                            ->placeholder(__('filament/pages/email-inbox.sharing.fields.shared_with.placeholder'))
                                            ->options(fn (): array => $this->teammateOptions())
                                            ->multiple()
                                            ->searchable()
                                            ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                                            ->required()
                                            ->columnSpan(2),
                                    ]),
                            ]),
                    ]),
            ])
            ->fillForm(function (array $arguments, mixed $record = null): array {
                $email = $this->emailForReaderAction($record instanceof Email ? $record : null, $arguments, 'share');

                if (! $email instanceof Email) {
                    return [];
                }

                return [
                    'privacy_tier' => $email->privacy_tier->value,
                    'shares' => $this->shareFormRows($email),
                ];
            })
            ->action(function (array $data, array $arguments, mixed $record = null): void {
                $email = $this->emailForReaderAction($record instanceof Email ? $record : null, $arguments, 'share');

                abort_if(! $email instanceof Email, 403);

                resolve(UpdateEmailSharingAction::class)->execute(
                    $email,
                    $this->readerUser(),
                    $data['privacy_tier'] instanceof EmailPrivacyTier
                        ? $data['privacy_tier']
                        : EmailPrivacyTier::from($data['privacy_tier']),
                    $data['shares'] ?? [],
                );

                Notification::make()
                    ->success()
                    ->title(__('filament/pages/record-emails.notifications.sharing_saved.title'))
                    ->send();
            });
    }

    protected function summarizeThreadAction(): Action
    {
        return Action::make('summarizeThread')
            ->label(__('filament/pages/record-emails.actions.summarize_thread.label'))
            ->icon('lucide-sparkles')
            ->color('gray')
            ->iconButton()
            ->extraAttributes(['class' => 'fi-email-reader-action'])
            ->tooltip(__('filament/pages/record-emails.actions.summarize_thread.label'))
            ->visible(function (mixed $record = null): bool {
                if (! $record instanceof Email) {
                    return true;
                }

                return $record->user_id === $this->readerUser()->getKey()
                    || $this->readerUser()->can('viewBody', $record);
            })
            ->modalHeading(__('filament/pages/record-emails.actions.summarize_thread.modal_heading'))
            ->modalIcon('lucide-sparkles')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('filament/emails/composer.actions.close'))
            ->modalContent(function (array $arguments, mixed $record = null): View {
                $email = $this->emailForReaderAction($record instanceof Email ? $record : null, $arguments, 'viewBody');

                if (! $email instanceof Email) {
                    return view('email-integration::filament.actions.ai-summary', ['summary' => null, 'failed' => false]);
                }

                return $this->buildThreadSummaryView($email);
            });
    }

    protected function requestAccessAction(): Action
    {
        return Action::make('requestAccess')
            ->label(__('filament/pages/record-emails.actions.request_access.label'))
            ->icon('lucide-key')
            ->color('gray')
            ->iconButton()
            ->extraAttributes(['class' => 'fi-email-reader-action'])
            ->tooltip(__('filament/pages/record-emails.actions.request_access.label'))
            ->modalHeading(__('filament/pages/record-emails.actions.request_access.modal_heading'))
            ->modalDescription(__('filament/pages/record-emails.actions.request_access.scope'))
            ->modalSubmitActionLabel(__('filament/pages/record-emails.actions.request_access.submit'))
            ->modalWidth(Width::Large)
            ->visible(function (mixed $record = null, array $arguments = []): bool {
                $email = $record instanceof Email
                    ? $record
                    : $this->emailForReaderAction(null, $arguments, 'requestAccess');

                if (! $email instanceof Email) {
                    return ! array_key_exists('emailId', $arguments);
                }

                return $this->canOpenRequestAccess($email);
            })
            ->schema(function (array $arguments, mixed $record = null): array {
                $email = $this->emailForReaderAction($record instanceof Email ? $record : null, $arguments, 'requestAccess');

                return $email instanceof Email ? [$this->requestAccessTierField($email)] : [];
            })
            ->action(function (array $data, array $arguments, mixed $record = null): void {
                $email = $this->emailForReaderAction($record instanceof Email ? $record : null, $arguments, 'requestAccess');

                abort_if(! $email instanceof Email, 403);

                $request = resolve(RequestEmailAccessAction::class)->execute(
                    $email,
                    $this->readerUser(),
                    $data['tier_requested'] instanceof EmailPrivacyTier
                        ? $data['tier_requested']
                        : EmailPrivacyTier::from($data['tier_requested']),
                );

                if (! $request instanceof EmailAccessRequest) {
                    Notification::make()
                        ->warning()
                        ->title(__('filament/pages/record-emails.notifications.pending_request.title'))
                        ->send();

                    return;
                }

                $this->refreshAccessRequestHistoryAndBell();

                Notification::make()
                    ->success()
                    ->title(__('filament/pages/record-emails.notifications.access_request_sent.title'))
                    ->send();
            });
    }

    private function requestAccessTierField(Email $email): Radio
    {
        $email->loadMissing(['user', 'participants']);
        $viewer = $this->readerUser();
        $canViewSubject = $viewer->can('viewSubject', $email);
        $options = [];

        if (! $canViewSubject) {
            $options[EmailPrivacyTier::SUBJECT->value] = __('filament/notifications/email-access-requested.level.subject');
        }

        $options[EmailPrivacyTier::FULL->value] = __('filament/pages/record-emails.fields.tier_requested.full');

        return Radio::make('tier_requested')
            ->label(__('filament/pages/record-emails.fields.tier_requested.label'))
            ->hiddenLabel()
            ->options($options)
            ->default($canViewSubject ? EmailPrivacyTier::FULL->value : null)
            ->view('email-integration::forms.request-access-tier-cards')
            ->viewData([
                'ownerName' => $email->user?->name ?: $email->user?->email ?: __('filament/pages/email-inbox.pending_access.unknown_user'),
                'subject' => $canViewSubject ? $email->displaySubject() : null,
                'context' => $email->accessContext($viewer),
            ])
            ->required();
    }

    private function canOpenRequestAccess(Email $email): bool
    {
        $user = $this->readerUser();

        return $user->can('requestAccess', $email)
            && ! $email->hasPendingAccessRequestFrom($user);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function emailForReaderAction(?Email $record, array $arguments, string $ability): ?Email
    {
        $emailId = $arguments['emailId'] ?? null;

        if (is_string($emailId) || is_int($emailId)) {
            return $this->resolveWorkspaceEmail((string) $emailId, $ability);
        }

        if (! $record instanceof Email) {
            return null;
        }

        if (! $this->readerUser()->can($ability, $record)) {
            return null;
        }

        return $record;
    }

    protected function resolveWorkspaceEmail(?string $emailId, string $ability): ?Email
    {
        if ($emailId === null) {
            return null;
        }

        $user = $this->readerUser();

        $email = Email::query()
            ->forWorkspace($user->current_workspace_id)
            ->whereKey($emailId)
            ->first();

        if ($email === null) {
            return null;
        }

        if (! $user->can($ability, $email)) {
            return null;
        }

        return $email;
    }

    /**
     * @return array<int, array{tier: string, shared_with: array<int, int|string>}>
     */
    private function shareFormRows(Email $email): array
    {
        return $email->shares()
            ->get()
            ->groupBy(fn (EmailShare $share): string => $this->tierValue($share->tier))
            ->map(fn (Collection $shares, string $tier): array => [
                'tier' => $tier,
                'shared_with' => $shares->pluck('shared_with')->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array{tier?: mixed}  $state
     */
    private function shareRowLabel(array $state): string
    {
        $tier = $state['tier'] ?? null;

        if ($tier instanceof EmailPrivacyTier) {
            return $tier->getLabel();
        }

        if (is_string($tier) || is_int($tier)) {
            return EmailPrivacyTier::tryFrom((string) $tier)?->getLabel()
                ?? __('filament/pages/email-inbox.sharing.fields.shares.new_item');
        }

        return __('filament/pages/email-inbox.sharing.fields.shares.new_item');
    }

    private function tierValue(mixed $tier): string
    {
        if ($tier instanceof EmailPrivacyTier) {
            return $tier->value;
        }

        if (is_string($tier) || is_int($tier)) {
            return (string) $tier;
        }

        return '';
    }

    /**
     * @return array<string, string>
     */
    private function teammateOptions(): array
    {
        $user = $this->readerUser();

        return User::query()
            ->inWorkspace($user->current_workspace_id)
            ->whereKeyNot($user->getKey())
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    private function buildThreadSummaryView(Email $email): View
    {
        $thread = EmailThread::query()
            ->where('thread_id', $email->thread_id)
            ->where('connected_account_id', $email->connected_account_id)
            ->first();

        if ($thread === null) {
            return view('email-integration::filament.actions.ai-summary', ['summary' => null, 'failed' => false]);
        }

        try {
            $summary = resolve(EmailThreadSummaryService::class)
                ->getSummary($thread, $this->readerUser());
        } catch (AiException|RequestException $exception) {
            report($exception);

            return view('email-integration::filament.actions.ai-summary', ['summary' => null, 'failed' => true]);
        }

        return view('email-integration::filament.actions.ai-summary', ['summary' => $summary, 'failed' => false]);
    }

    protected function approveAccessRequestAction(): Action
    {
        return Action::make('approveAccessRequest')
            ->color('success')
            ->action(function (array $arguments): void {
                $this->decideOwnedReaderAccessRequest($this->readerAccessRequestId($arguments), EmailAccessRequestStatus::APPROVED);
            });
    }

    protected function denyAccessRequestAction(): Action
    {
        return Action::make('denyAccessRequest')
            ->requiresConfirmation()
            ->modalHeading(__('filament/pages/email-access-requests.actions.deny.modal_heading'))
            ->modalDescription(fn (array $arguments): string => __('filament/pages/email-access-requests.actions.deny.modal_description', [
                'name' => $this->requesterNameForOwnedRequest($this->readerAccessRequestId($arguments)),
            ]))
            ->modalSubmitActionLabel(__('filament/pages/email-access-requests.actions.deny.modal_submit_label'))
            ->color('danger')
            ->action(function (array $arguments): void {
                $this->decideOwnedReaderAccessRequest($this->readerAccessRequestId($arguments), EmailAccessRequestStatus::DENIED);
            });
    }

    protected function decideOwnedReaderAccessRequest(?string $requestId, EmailAccessRequestStatus $decision): void
    {
        $email = $this->selectedEmail();
        if ($email === null || $email->user_id !== $this->readerUser()->getKey()) {
            return;
        }

        $accessRequest = $this->ownedPendingRequest($requestId);
        if ($accessRequest !== null && $accessRequest->email_id !== $email->getKey()) {
            $this->refreshDatabaseNotifications();

            return;
        }

        $warning = match (true) {
            $accessRequest === null => AccessApprovalOutcome::NoLongerPending->warning(),
            $decision === EmailAccessRequestStatus::APPROVED => resolve(ApproveEmailAccessRequestAction::class)->execute($accessRequest, $this->readerUser())->warning(),
            default => resolve(DenyEmailAccessRequestAction::class)->execute($accessRequest, $this->readerUser()) ? null : AccessApprovalOutcome::NoLongerPending->warning(),
        };

        $this->refreshAccessRequestHistoryAndBell();

        if ($warning !== null) {
            Notification::make()->warning()->title($warning)->send();

            return;
        }

        $this->afterOwnedReaderAccessRequestDecided($decision);
    }

    protected function afterOwnedReaderAccessRequestDecided(EmailAccessRequestStatus $decision): void
    {
        $this->notifyOwnedReaderAccessRequestDecision($decision);
    }

    protected function refreshAccessRequestHistoryAndBell(): void
    {
        $this->dispatch('access-requests:changed');
        $this->refreshDatabaseNotifications();
    }

    protected function refreshDatabaseNotifications(): void
    {
        $this->dispatch('databaseNotificationsSent');
    }

    protected function notifyOwnedReaderAccessRequestDecision(EmailAccessRequestStatus $decision): void
    {
        Notification::make()
            ->success()
            ->title(__("filament/pages/email-access-requests.notifications.{$decision->value}"))
            ->send();
    }

    protected function notifyAccessRequestNoLongerPending(): void
    {
        Notification::make()->warning()->title(AccessApprovalOutcome::NoLongerPending->warning())->send();
    }

    protected function ownedPendingRequest(?string $requestId): ?EmailAccessRequest
    {
        if ($requestId === null) {
            return null;
        }

        return EmailAccessRequest::query()
            ->with(['email', 'owner', 'requester'])
            ->whereKey($requestId)
            ->where('owner_id', $this->readerUser()->getKey())
            ->where('workspace_id', $this->readerUser()->current_workspace_id)
            ->open()
            ->first();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function readerAccessRequestId(array $arguments): ?string
    {
        $requestId = $arguments['requestId'] ?? null;

        if (is_string($requestId) || is_int($requestId)) {
            return (string) $requestId;
        }

        return null;
    }

    protected function requesterNameForOwnedRequest(?string $requestId): string
    {
        if ($requestId === null) {
            return __('filament/pages/email-access-requests.actions.fallback_user');
        }

        return EmailAccessRequest::query()
            ->with('requester')
            ->whereKey($requestId)
            ->where('owner_id', $this->readerUser()->getKey())
            ->first()?->requester->name ?? __('filament/pages/email-access-requests.actions.fallback_user');
    }

    private function readerUser(): User
    {
        /** @var User */
        return auth()->user();
    }
}
