<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Livewire;

use App\Filament\Components\Tables\RelatedRecordColumns;
use App\Models\User;
use App\Models\Workspace;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use Livewire\Component;
use Relaticle\EmailIntegration\Actions\DeleteEmailDraftAction;
use Relaticle\EmailIntegration\Contracts\LinkedMail;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Filament\Actions\ConnectMailboxAction;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailParticipant;

/**
 * Unsent drafts saved by the composer. Opening one dispatches `composer:open`
 * with its id, which the floating composer picks up and loads.
 */
final class DraftsTable extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    private ?bool $hasMailbox = null;

    /**
     * @return list<ConnectMailboxAction>
     */
    private function connectMailboxActions(): array
    {
        return [
            ConnectMailboxAction::make()->hidden(fn (): bool => $this->hasMailbox()),
            ConnectMailboxAction::microsoft()->hidden(fn (): bool => $this->hasMailbox()),
        ];
    }

    public function table(Table $table): Table
    {
        $composeEmail = $this->composeEmailAction();

        return $table
            ->query($this->buildQuery())
            ->defaultSort('updated_at', 'desc')
            ->headerActions([$composeEmail])
            ->emptyStateHeading(fn (): string => $this->hasMailbox()
                ? __('filament/pages/email-inbox.drafts.empty.heading')
                : __('filament/pages/email-accounts.not_connected.inbox.heading'))
            ->emptyStateDescription(fn (): string => $this->hasMailbox()
                ? __('filament/pages/email-inbox.drafts.empty.description')
                : __('filament/pages/email-accounts.not_connected.inbox.description'))
            ->emptyStateIcon(fn (): string => $this->hasMailbox()
                ? 'lucide-square-pen'
                : 'lucide-mail')
            ->emptyStateActions([
                $composeEmail,
                ...$this->connectMailboxActions(),
            ])
            ->recordAction('openDraft')
            ->columns(RelatedRecordColumns::forPhone([
                TextColumn::make('subject')
                    ->label(__('filament/pages/email-inbox.drafts.columns.subject'))
                    ->placeholder(fn (Email $record): Htmlable => $this->draftWithoutSubject($record))
                    ->limit(60)
                    ->description(fn (Email $record): Htmlable|string|null => $this->draftLine($record))
                    ->searchable(),
                TextColumn::make('updated_at')
                    ->label(__('filament/pages/email-inbox.drafts.columns.last_edited'))
                    ->since()
                    ->dateTimeTooltip()
                    ->color('gray')
                    ->alignEnd()
                    ->width('1%')
                    ->sortable(),
            ], ['updated_at' => null]))
            ->recordActions([
                ActionGroup::make([
                    Action::make('openDraft')
                        ->label(__('filament/pages/email-inbox.drafts.actions.open'))
                        ->icon('lucide-square-pen')
                        ->dispatch('composer:open', fn (Email $record): array => ['draftId' => (string) $record->getKey()])
                        // A row click mounts the action on the server, where the browser dispatch above never runs.
                        ->action(function (Email $record): void {
                            $this->dispatch('composer:open', draftId: (string) $record->getKey());
                        }),
                    Action::make('deleteDraft')
                        ->label(__('filament/pages/email-inbox.drafts.actions.delete'))
                        ->icon('lucide-trash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->action(fn (Email $record) => $this->deleteDraft($record)),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('deleteDrafts')
                        ->label(__('filament/pages/email-inbox.drafts.actions.delete_selected'))
                        ->icon('lucide-trash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->action(fn (Collection $records) => $this->deleteDrafts($records)),
                ]),
            ]);
    }

    /**
     * Re-render when the composer saves or discards a draft, so the list matches
     * what the composer just did without a page reload.
     */
    #[On('drafts:changed')]
    public function refresh(): void {}

    public function render(): View
    {
        return view('email-integration::livewire.table');
    }

    private function deleteDraft(Email $draft): void
    {
        if ($this->notifiesLinked($draft)) {
            return;
        }

        resolve(DeleteEmailDraftAction::class)->execute($this->authUser(), (string) $draft->getKey());
        $this->dispatch('drafts:changed');

        Notification::make()->success()->title(__('filament/pages/email-inbox.drafts.notifications.deleted'))->send();
    }

    /** @param  Collection<int, Email>  $drafts */
    private function deleteDrafts(Collection $drafts): void
    {
        $user = $this->authUser();
        $own = $drafts->reject(fn (Email $draft): bool => $this->notifiesLinked($draft));

        // Per record through the action, which re-checks ownership and clears each draft's stored attachments.
        $own->each(fn (Email $draft) => resolve(DeleteEmailDraftAction::class)->executeIfExists($user, (string) $draft->getKey()));
        $this->dispatch('drafts:changed');

        if ($own->isNotEmpty()) {
            Notification::make()->success()
                ->title(trans_choice('filament/pages/email-inbox.drafts.notifications.bulk_deleted', $own->count(), ['count' => $own->count()]))
                ->send();
        }
    }

    private function notifiesLinked(Email $draft): bool
    {
        $url = resolve(LinkedMail::class)->reviewUrl($draft);

        if ($url === null) {
            return false;
        }

        Notification::make()->warning()
            ->title(__('filament/emails/composer.linked.title'))
            ->body(__('filament/emails/composer.linked.body'))
            ->actions([Action::make('review')->label(__('filament/emails/composer.linked.open'))->url($url)])
            ->send();

        return true;
    }

    private function composeEmailAction(): Action
    {
        return Action::make('composeEmail')
            ->label(__('filament/concerns/email-compose.actions.compose.label'))
            ->icon('lucide-square-pen')
            ->tooltip(__('filament/concerns/email-compose.actions.compose.tooltip'))
            ->visible(fn (): bool => $this->hasMailbox())
            ->dispatch('composer:open');
    }

    /**
     * Drafts are private to their author, so this is scoped to the signed-in
     * user within the current workspace, never the whole workspace.
     *
     * @return Builder<Email>
     */
    private function buildQuery(): Builder
    {
        return Email::query()
            ->where('workspace_id', $this->currentWorkspace()?->getKey())
            ->where('user_id', auth()->id())
            ->where('status', EmailStatus::DRAFT)
            ->with('participants');
    }

    /**
     * A phone row also says who the draft is for, which is all that tells two drafts without a subject apart.
     */
    private function draftLine(Email $record): Htmlable|string|null
    {
        $preview = $this->bodyPreview($record);
        $recipients = $record->participants->where('role', EmailParticipantRole::TO)
            ->map(fn (EmailParticipant $participant): string => $participant->name ?: $participant->email_address)
            ->implode(', ');

        if ($recipients === '') {
            return $preview;
        }

        $to = __('filament/emails/composer.fields.to').': '.$recipients.($preview === null ? '' : ' · ');

        return new HtmlString('<span class="sm:hidden">'.e($to).'</span>'.e($preview));
    }

    // Filament leaves the description out of a cell that shows its placeholder.
    private function draftWithoutSubject(Email $record): Htmlable
    {
        return new HtmlString(e(__('filament/pages/email-inbox.subject.none')).'<span class="block truncate sm:hidden">'.e($this->draftLine($record)).'</span>');
    }

    private function bodyPreview(Email $record): ?string
    {
        $text = Str::squish(html_entity_decode((string) $record->snippet, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return $text === '' ? null : Str::limit($text, 90);
    }

    private function authUser(): User
    {
        /** @var User */
        return auth()->user();
    }

    private function hasMailbox(): bool
    {
        return $this->hasMailbox ??= ConnectedAccount::hasConnectedFor($this->authUser(), $this->currentWorkspace());
    }

    private function currentWorkspace(): ?Workspace
    {
        $tenant = filament()->getTenant();

        if ($tenant instanceof Workspace) {
            return $tenant;
        }

        $workspace = $this->authUser()->currentWorkspace;

        return $workspace instanceof Workspace ? $workspace : null;
    }
}
