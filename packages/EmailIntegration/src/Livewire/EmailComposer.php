<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Livewire;

use App\Models\User;
use App\Services\AvatarService;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\ToolbarButtonGroup;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use LogicException;
use Relaticle\EmailIntegration\Actions\CreateEmailTemplateAction;
use Relaticle\EmailIntegration\Actions\CreateSignatureAction;
use Relaticle\EmailIntegration\Actions\DeleteDraftAttachmentAction;
use Relaticle\EmailIntegration\Actions\DeleteEmailDraftAction;
use Relaticle\EmailIntegration\Actions\SaveComposerDraft;
use Relaticle\EmailIntegration\Actions\SendComposedBatch;
use Relaticle\EmailIntegration\Actions\SendComposedEmail;
use Relaticle\EmailIntegration\Data\ComposerDraft;
use Relaticle\EmailIntegration\Data\ComposerNotice;
use Relaticle\EmailIntegration\Data\ComposerResult;
use Relaticle\EmailIntegration\Exceptions\AttachmentsUnavailable;
use Relaticle\EmailIntegration\Exceptions\OutboxFull;
use Relaticle\EmailIntegration\Filament\Resources\EmailTemplateResource\Schemas\EmailTemplateForm;
use Relaticle\EmailIntegration\Filament\RichContent\SignatureBlock;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\EmailIntegration\Models\EmailSignature;
use Relaticle\EmailIntegration\Services\ComposerChoices;
use Relaticle\EmailIntegration\Services\ComposerFiles;
use Relaticle\EmailIntegration\Services\ComposerMailboxes;
use Relaticle\EmailIntegration\Services\ComposerOpener;
use Relaticle\EmailIntegration\Services\ComposerRecipients;
use Relaticle\EmailIntegration\Services\ComposerSource;
use Relaticle\EmailIntegration\Services\EmailTemplateRenderService;
use Relaticle\EmailIntegration\Services\RecipientSuggestionService;
use Relaticle\EmailIntegration\Support\ComposerInlineImage;
use Relaticle\EmailIntegration\Support\ComposerPageTo;
use Relaticle\EmailIntegration\Support\MailboxOAuthWorkspace;
use Relaticle\EmailIntegration\Support\QueuedSendNotifier;

/**
 * The composer on the Filament pages. What an email means is decided in the Composer services and actions, which the
 * React composer shares.
 *
 * @property-read Action $createSignatureAction
 * @property-read Action $createTemplateAction
 * @property-read Action $grantSendPermissionAction
 *
 * @phpstan-import-type MassRecipient from ComposerRecipients
 * @phpstan-import-type PersonOption from ComposerRecipients
 * @phpstan-import-type CompanyTeamOption from ComposerRecipients
 * @phpstan-import-type SavedFile from ComposerDraft
 */
final class EmailComposer extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use WithFileUploads;

    /**
     * `floating` is the window that handles Compose. `inline` sits under a message being read and handles replies and
     * forwards only.
     */
    #[Locked]
    public string $dock = 'floating';

    public bool $isOpen = false;

    public bool $isMinimized = false;

    public bool $isExpanded = false;

    public ?string $sourceEmailId = null;

    public ?string $replyMode = null;

    public ?string $draftId = null;

    public ?string $accountId = null;

    public ?string $linkRecordType = null;

    public ?string $linkRecordId = null;

    /** @var list<string> */
    public array $to = [];

    /** @var list<string> */
    public array $cc = [];

    /** @var list<string> */
    public array $bcc = [];

    public bool $isMassSend = false;

    /** @var list<MassRecipient> */
    public array $massRecipients = [];

    public bool $showCc = false;

    public bool $showBcc = false;

    public ?string $subject = null;

    /**
     * The document of the rich editor, not HTML. Read and write it through {@see self::bodyHtmlValue()} and
     * {@see self::setBodyHtml()}.
     */
    public mixed $bodyHtml = null;

    public ?string $signatureId = null;

    /** @var list<string> */
    #[Locked]
    public array $prefilledTo = [];

    #[Locked]
    public ?string $prefilledSubject = null;

    #[Locked]
    public ?string $pageTo = null;

    #[Locked]
    public ?string $pageRecordType = null;

    #[Locked]
    public ?string $pageRecordId = null;

    /**
     * Uploads that no draft holds yet.
     *
     * @var array<int, mixed>
     */
    public array $attachments = [];

    /** @var list<SavedFile> */
    public array $savedAttachments = [];

    /**
     * @return array<string, string>
     */
    protected function getListeners(): array
    {
        return $this->dock === 'inline'
            ? [
                'composer:reply' => 'openReply',
                'composer:dismiss-inline' => 'dismissInline',
                'composer:resume-draft' => 'resumeDraftFor',
            ]
            : ['composer:open' => 'open'];
    }

    public function mount(): void
    {
        $this->pageTo ??= ComposerPageTo::email();
        $this->pageRecordType ??= ComposerPageTo::recordType();
        $this->pageRecordId ??= ComposerPageTo::recordId();
    }

    /**
     * The person moved to another page while this composer stayed. An email in progress steps aside,
     * and the next one starts from the page now on screen.
     */
    public function movedToPage(?string $to, ?string $recordType, ?string $recordId): void
    {
        $this->pageTo = $to;
        $this->pageRecordType = $recordType;
        $this->pageRecordId = $recordId;
        $this->isMinimized = $this->isOpen;
    }

    /**
     * Livewire matches the event's `draftId` to the parameter by name, so it is no key of the payload.
     *
     * @param  array{to?: list<string>, massSend?: bool, recipients?: list<MassRecipient>, linkRecordType?: class-string, linkRecordId?: string}  $payload
     */
    public function open(array $payload = [], ?string $draftId = null): void
    {
        if ($this->dock !== 'floating') {
            return;
        }

        $isMassSend = (bool) ($payload['massSend'] ?? false);

        // The `c` shortcut or a second click must not wipe what is being written. A mass send is a new session.
        if ($this->isOpen && ! $isMassSend) {
            $this->isMinimized = false;

            return;
        }

        $start = $isMassSend
            ? new ComposerDraft(linkRecordType: $payload['linkRecordType'] ?? null, linkRecordId: $payload['linkRecordId'] ?? null, isMassSend: true, massRecipients: $payload['recipients'] ?? [])
            : new ComposerDraft(
                linkRecordType: $payload['linkRecordType'] ?? $this->pageRecordType,
                linkRecordId: $payload['linkRecordId'] ?? $this->pageRecordId,
                to: $payload['to'] ?? (filled($this->pageTo) ? [$this->pageTo] : []),
            );

        if ($this->show(resolve(ComposerOpener::class)->compose($this->authUser(), $start, $draftId))) {
            $this->isExpanded = true;
        }
    }

    public function openReply(string $emailId, string $mode = 'reply'): void
    {
        if ($this->dock === 'inline') {
            $this->show(resolve(ComposerOpener::class)->reply($this->authUser(), $emailId, $mode));
        }
    }

    /**
     * The reader moved to a different message, and a draft must not stay attached under that one.
     */
    public function dismissInline(): void
    {
        if ($this->dock === 'inline' && $this->isOpen) {
            $this->close();
        }
    }

    public function resumeDraftFor(string $emailId): void
    {
        if ($this->dock !== 'inline' || $this->isOpen) {
            return;
        }

        if ($this->show(resolve(ComposerOpener::class)->resume($this->authUser(), $emailId))) {
            // Nothing was clicked, so the reader has to be told to scroll down to the draft.
            $this->dispatch('composer:opened-inline');
        }
    }

    /**
     * Only the window shows the message being answered. The inline dock already sits under the real thing.
     */
    #[Computed]
    public function sourceEmail(): ?Email
    {
        return $this->dock === 'floating' ? resolve(ComposerSource::class)->find($this->authUser(), $this->sourceEmailId) : null;
    }

    public function send(): void
    {
        if (! $this->canSendFromSelectedAccount()) {
            return;
        }

        $this->resetErrorBag();
        $email = null;

        try {
            if ($this->isMassSend) {
                $this->tell(ComposerNotice::massQueued(resolve(SendComposedBatch::class)->execute($this->authUser(), $this->draftToKeep(), $this->uploads())));
            } else {
                $email = resolve(SendComposedEmail::class)->execute($this->authUser(), $this->draftToKeep(), $this->uploads());
                resolve(QueuedSendNotifier::class)->send($email);
            }
        } catch (OutboxFull|AttachmentsUnavailable $exception) {
            $this->tell(ComposerNotice::notSent($exception));

            return;
        }

        $this->closeComposer();

        if ($email instanceof Email) {
            $this->dispatch('composer:sent', emailId: $email->getKey());
        }

        $this->dispatch('drafts:changed');
        $this->dispatch('outbox:changed');
    }

    public function minimize(): void
    {
        $this->isMinimized = true;
    }

    public function restore(): void
    {
        $this->isMinimized = false;
    }

    public function toggleExpand(): void
    {
        $this->isExpanded = ! $this->isExpanded;
        $this->isMinimized = false;
    }

    /**
     * Put the email away and keep it as a draft.
     */
    public function close(): void
    {
        $saved = resolve(SaveComposerDraft::class)->execute($this->authUser(), $this->draftToKeep(), $this->uploads());

        if ($saved instanceof ComposerResult) {
            array_map($this->tell(...), [...$saved->notices, ComposerNotice::draftSaved()]);
            $this->dispatch('drafts:changed');
        }

        $this->closeComposer();
    }

    /**
     * Throw the email away, a draft that was saved before included.
     */
    public function discard(): void
    {
        if ($this->draftId !== null) {
            resolve(DeleteEmailDraftAction::class)->executeIfExists($this->authUser(), $this->draftId);

            $this->dispatch('drafts:changed');
        }

        $this->closeComposer();
    }

    public function updatedIsMassSend(bool $value): void
    {
        if (! $value) {
            $this->to = array_column($this->massRecipients, 'email');

            return;
        }

        $this->massRecipients = resolve(ComposerRecipients::class)->fromAddresses($this->authUser(), $this->to);
        $this->reset(['to', 'cc', 'bcc', 'showCc', 'showBcc']);
    }

    public function removeMassRecipient(string $personId): void
    {
        $this->massRecipients = array_values(array_filter($this->massRecipients, static fn (array $recipient): bool => $recipient['personId'] !== $personId));
    }

    public function addMassRecipient(string $personId): void
    {
        $this->addMassRecipients(resolve(ComposerRecipients::class)->person($this->authUser(), $personId));
    }

    public function addMassCompanyTeamRecipients(string $companyId): void
    {
        $this->addMassRecipients(resolve(ComposerRecipients::class)->companyTeam($this->authUser(), $companyId));
    }

    public function toggleCc(): void
    {
        $this->showCc = ! $this->showCc;
    }

    public function toggleBcc(): void
    {
        $this->showBcc = ! $this->showBcc;
    }

    public function updatedAttachments(): void
    {
        $uploads = $this->uploads();
        [$this->attachments, $notices] = resolve(ComposerFiles::class)->accept($uploads, array_sum(array_column($this->savedAttachments, 'size')));

        foreach ($uploads as $file) {
            if (! in_array($file, $this->attachments, true)) {
                $file->delete();
            }
        }

        array_map($this->tell(...), $notices);
    }

    public function removeAttachment(int $index): void
    {
        unset($this->attachments[$index]);

        $this->attachments = array_values($this->attachments);
    }

    /**
     * Until a draft exists these are the files a forward would bring along, and nothing is stored for them yet.
     */
    public function removeSavedAttachment(string $attachmentId): void
    {
        if ($this->draftId !== null) {
            resolve(DeleteDraftAttachmentAction::class)->execute($this->authUser(), $this->draftId, $attachmentId);
            $this->dispatch('drafts:changed');
        }

        $this->savedAttachments = array_values(array_filter($this->savedAttachments, static fn (array $attachment): bool => $attachment['id'] !== $attachmentId));
    }

    public function bodySchema(Schema $schema): Schema
    {
        return $schema->components([
            RichEditor::make('bodyHtml')
                ->label(__('filament/emails/composer.fields.message'))
                ->hiddenLabel()
                ->resizableImages()
                ->fileAttachmentsDisk(EmailAttachment::disk())
                ->fileAttachmentsDirectory(fn (): string => EmailAttachment::composeImagesDirectory((string) $this->authUser()->current_workspace_id))
                ->fileAttachmentsVisibility('private')
                // The local disk cannot sign a URL, and Storage::url() points at the public disk.
                ->getFileAttachmentUrlUsing(fn (mixed $file): ?string => resolve(ComposerInlineImage::class)->previewUrl($this->authUser(), $file))
                ->statePath('bodyHtml')
                ->mergeTags(EmailTemplateRenderService::MERGE_TAGS)
                ->customBlocks([SignatureBlock::class])
                ->placeholder(__('filament/emails/composer.fields.body_placeholder'))
                ->toolbarButtons([
                    ['bold', 'italic', 'underline', 'strike', 'attachFiles'],
                    [ToolbarButtonGroup::make(__('filament/emails/composer.toolbar.paragraph'), ['paragraph', 'h1', 'h2', 'h3'])],
                    [ToolbarButtonGroup::make(__('filament/emails/composer.toolbar.alignment'), ['alignStart', 'alignCenter', 'alignEnd', 'alignJustify'])],
                    ['blockquote', 'codeBlock'],
                    [ToolbarButtonGroup::make(__('filament/emails/composer.toolbar.lists'), ['bulletList', 'orderedList'])],
                    ['undo', 'redo'],
                    ['mergeTags'],
                ])
                ->floatingToolbars([
                    'paragraph' => ['bold', 'italic', 'underline', 'strike', 'link', 'bulletList', 'orderedList', 'blockquote'],
                ])
                ->extraAttributes(['class' => 'email-composer-body']),
        ]);
    }

    /**
     * @return list<string>
     */
    #[Computed(persist: true, seconds: 300)]
    public function recipientSuggestions(): array
    {
        return resolve(RecipientSuggestionService::class)->addressesFor($this->authUser());
    }

    /**
     * @return list<PersonOption|CompanyTeamOption>
     */
    #[Computed(persist: true, seconds: 300)]
    public function recipientOptions(): array
    {
        return resolve(ComposerRecipients::class)->options($this->authUser());
    }

    public function addCompanyTeamRecipients(string $companyId, string $field = 'to'): void
    {
        $emails = array_column(resolve(ComposerRecipients::class)->companyTeam($this->authUser(), $companyId), 'email');

        match ($field) {
            'to' => $this->to = array_values(array_unique([...$this->to, ...$emails])),
            'cc' => $this->cc = array_values(array_unique([...$this->cc, ...$emails])),
            'bcc' => $this->bcc = array_values(array_unique([...$this->bcc, ...$emails])),
            default => null,
        };
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function accountOptions(): array
    {
        return $this->mailboxes()->all($this->authUser())
            ->mapWithKeys(fn (ConnectedAccount $account): array => [(string) $account->getKey() => $account->label])
            ->all();
    }

    #[Computed]
    public function fromAccount(): ?ConnectedAccount
    {
        return $this->mailboxes()->find($this->authUser(), $this->accountId);
    }

    /**
     * Drawn from the mailbox and not from the member, whose photo would mislead on a shared mailbox.
     */
    #[Computed]
    public function fromAvatarUrl(): ?string
    {
        $account = $this->fromAccount();

        return $account instanceof ConnectedAccount
            ? resolve(AvatarService::class)->generate($account->display_name ?? $account->email_address)
            : null;
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function templateOptions(): array
    {
        return resolve(ComposerChoices::class)->templateNames($this->authUser());
    }

    public function applyTemplate(string $templateId): void
    {
        $this->choose(resolve(ComposerChoices::class)->template($this->authUser(), $this->draft(), $templateId));
    }

    /**
     * Save what is currently in the composer as a reusable template, without
     * leaving the composer. The signature block is stripped from the prefilled
     * body: applying a template puts the current signature below it, so keeping
     * it here would duplicate it.
     */
    public function createTemplateAction(): Action
    {
        return Action::make('createTemplate')
            ->label(__('filament/emails/composer.actions.create_template'))
            ->modalWidth('2xl')
            ->fillForm(fn (): array => [
                'name' => $this->subject,
                'subject' => $this->subject,
                'body_html' => resolve(EmailTemplateRenderService::class)->stripSignatureBlock($this->bodyHtmlValue()),
            ])
            ->schema(fn (Schema $schema): Schema => EmailTemplateForm::configure($schema))
            ->action(function (array $data, CreateEmailTemplateAction $createEmailTemplate): void {
                $createEmailTemplate->execute($this->authUser(), [
                    'name' => $data['name'],
                    'subject' => $data['subject'],
                    'body_html' => $data['body_html'],
                    'is_shared' => (bool) ($data['is_shared'] ?? false),
                ]);

                unset($this->templateOptions);

                Notification::make()
                    ->success()
                    ->title(__('filament/emails/composer.notifications.template_created.title'))
                    ->send();
            });
    }

    /**
     * Send the user back through OAuth when the selected mailbox cannot send.
     */
    public function grantSendPermissionAction(): Action
    {
        return Action::make('grantSendPermission')
            ->label(__('filament/emails/composer.actions.grant_send.label'))
            ->color('primary')
            ->visible(fn (): bool => ! $this->canSendFromSelectedAccount())
            ->action(function (): void {
                $account = $this->fromAccount();

                if (! $account instanceof ConnectedAccount || $account->isSendable()) {
                    return;
                }

                $this->redirect(MailboxOAuthWorkspace::redirectUrl(
                    $account->provider->value,
                    $account->workspace,
                ));
            });
    }

    /**
     * Create a signature for the account currently selected in the "From" row and
     * apply it to the message immediately.
     */
    public function createSignatureAction(): Action
    {
        return Action::make('createSignature')
            ->label(__('filament/emails/composer.actions.create_signature'))
            ->modalWidth('2xl')
            ->schema([
                TextInput::make('name')
                    ->label(__('filament/emails/composer.fields.signature_name'))
                    ->required()
                    ->maxLength(EmailSignature::NAME_MAX_LENGTH),
                RichEditor::make('content_html')
                    ->label(__('filament/emails/composer.fields.signature_content'))
                    ->required()
                    ->toolbarButtons(['bold', 'italic', 'underline', 'link']),
                Toggle::make('is_default')
                    ->label(__('filament/emails/composer.fields.signature_default')),
            ])
            ->action(function (array $data, CreateSignatureAction $createSignature): void {
                $account = $this->fromAccount();

                if (! $account instanceof ConnectedAccount) {
                    return;
                }

                $signature = $createSignature->execute($account, [
                    'name' => $data['name'],
                    'content_html' => $data['content_html'],
                    'is_default' => (bool) ($data['is_default'] ?? false),
                ]);

                unset($this->signatureOptions);

                $this->signatureId = (string) $signature->getKey();
                $this->updatedSignatureId($this->signatureId);

                Notification::make()
                    ->success()
                    ->title(__('filament/emails/composer.notifications.signature_created.title'))
                    ->send();
            });
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function signatureOptions(): array
    {
        return $this->mailboxes()->signatureNames($this->fromAccount());
    }

    public function updatedAccountId(?string $value): void
    {
        $this->choose(resolve(ComposerChoices::class)->mailbox($this->authUser(), $this->draft(), $value));
    }

    public function updatedSignatureId(?string $value): void
    {
        $this->choose(resolve(ComposerChoices::class)->signature($this->authUser(), $this->draft(), $value));
    }

    public function render(): View
    {
        return view('email-integration::livewire.email-composer');
    }

    /**
     * Write an HTML string into the RichEditor field's bound state, applying the
     * field's own state cast (HTML -> internal Tiptap document) so the raw
     * `bodyHtml` property stays in the format the editor expects.
     */
    private function setBodyHtml(string $html): void
    {
        $this->bodyField()->state($html);
    }

    /**
     * Read the RichEditor field's current value dehydrated back to HTML, applying
     * the field's own state cast (internal Tiptap document -> HTML).
     */
    private function bodyHtmlValue(): string
    {
        $state = $this->bodyField()->getState();

        return is_string($state) ? $state : '';
    }

    private function bodyField(): RichEditor
    {
        $component = $this->getSchema('bodySchema')?->getComponent('bodyHtml');

        throw_unless($component instanceof RichEditor, LogicException::class, 'The email composer body field is not registered on the bodySchema.');

        return $component;
    }

    public function canSendFromSelectedAccount(): bool
    {
        return $this->fromAccount()?->isSendable() ?? false;
    }

    private function choose(ComposerDraft $draft): void
    {
        $this->accountId = $draft->accountId;
        $this->signatureId = $draft->signatureId;
        $this->subject = $draft->subject;
        $this->setBodyHtml($draft->bodyHtml);
    }

    private function show(?ComposerResult $result): bool
    {
        if (! $result instanceof ComposerResult) {
            return false;
        }

        $this->resetComposerState();
        $this->fill(Arr::except($result->draft->toArray(), ['bodyHtml']));
        $this->setBodyHtml($result->draft->bodyHtml);
        $this->showCc = $this->cc !== [];
        $this->showBcc = $this->bcc !== [];
        $this->isOpen = true;
        $this->isMinimized = false;
        array_map($this->tell(...), $result->notices);

        return true;
    }

    private function draft(): ComposerDraft
    {
        return new ComposerDraft(
            draftId: $this->draftId,
            accountId: $this->accountId,
            signatureId: $this->signatureId,
            sourceEmailId: $this->sourceEmailId,
            replyMode: $this->replyMode,
            linkRecordType: $this->linkRecordType,
            linkRecordId: $this->linkRecordId,
            to: $this->to,
            cc: $this->cc,
            bcc: $this->bcc,
            isMassSend: $this->isMassSend,
            massRecipients: $this->massRecipients,
            subject: $this->subject,
            bodyHtml: $this->bodyHtmlValue(),
            savedAttachments: $this->savedAttachments,
            prefilledTo: $this->prefilledTo,
            prefilledSubject: $this->prefilledSubject,
        );
    }

    /**
     * The editor holds a new image as a Livewire upload until it is told to store it.
     */
    private function draftToKeep(): ComposerDraft
    {
        $this->bodyField()->saveFileAttachments();

        return $this->draft();
    }

    /**
     * @return list<TemporaryUploadedFile>
     */
    private function uploads(): array
    {
        return array_values(array_filter($this->attachments, static fn (mixed $file): bool => $file instanceof TemporaryUploadedFile));
    }

    /**
     * @param  list<MassRecipient>  $recipients
     */
    private function addMassRecipients(array $recipients): void
    {
        $this->massRecipients = array_values(array_column($this->massRecipients, null, 'personId') + array_column($recipients, null, 'personId'));
    }

    private function tell(ComposerNotice $notice): void
    {
        Notification::make()->title($notice->title)->body($notice->body)->status($notice->status)->send();
    }

    private function closeComposer(): void
    {
        $this->resetComposerState();
        $this->isOpen = false;
        $this->isMinimized = false;
    }

    private function resetComposerState(): void
    {
        $this->reset([
            'draftId', 'signatureId', 'sourceEmailId', 'replyMode', 'linkRecordType', 'linkRecordId', 'to', 'cc', 'bcc', 'showCc', 'showBcc',
            'isMassSend', 'massRecipients', 'subject', 'bodyHtml', 'attachments', 'savedAttachments', 'prefilledTo', 'prefilledSubject',
        ]);
        $this->resetErrorBag();
    }

    private function mailboxes(): ComposerMailboxes
    {
        return once(static fn (): ComposerMailboxes => resolve(ComposerMailboxes::class));
    }

    private function authUser(): User
    {
        /** @var User */
        return auth()->user();
    }
}
