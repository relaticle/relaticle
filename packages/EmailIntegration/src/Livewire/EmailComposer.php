<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Livewire;

use App\Filament\Components\RecordChip;
use App\Models\Company;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Services\AvatarService;
use App\Support\Media\UploadAllowlist;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\ToolbarButtonGroup;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use LogicException;
use Relaticle\EmailIntegration\Actions\CreateEmailTemplateAction;
use Relaticle\EmailIntegration\Actions\CreateSignatureAction;
use Relaticle\EmailIntegration\Actions\DeleteDraftAttachmentAction;
use Relaticle\EmailIntegration\Actions\DeleteEmailDraftAction;
use Relaticle\EmailIntegration\Actions\SaveEmailDraftAction;
use Relaticle\EmailIntegration\Actions\SendEmailAction;
use Relaticle\EmailIntegration\Actions\SendEmailBatchAction;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\EmailPriority;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Enums\SendLaterPreset;
use Relaticle\EmailIntegration\Exceptions\OutboxFull;
use Relaticle\EmailIntegration\Exceptions\StaleDraft;
use Relaticle\EmailIntegration\Filament\Resources\EmailTemplateResource\Schemas\EmailTemplateForm;
use Relaticle\EmailIntegration\Filament\RichContent\ComposerCommandsPlugin;
use Relaticle\EmailIntegration\Filament\RichContent\SignatureBlock;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Models\EmailSignature;
use Relaticle\EmailIntegration\Models\EmailTemplate;
use Relaticle\EmailIntegration\Queries\PersonByEmailQuery;
use Relaticle\EmailIntegration\Queries\VisibleEmailsQuery;
use Relaticle\EmailIntegration\Services\EmailTemplateRenderService;
use Relaticle\EmailIntegration\Services\EmailVariableCatalogue;
use Relaticle\EmailIntegration\Services\ForwardAttachmentCopyService;
use Relaticle\EmailIntegration\Services\MassSendRecipientResolver;
use Relaticle\EmailIntegration\Services\PreferredEmailCopyService;
use Relaticle\EmailIntegration\Services\RecipientSuggestionService;
use Relaticle\EmailIntegration\Support\ComposerInlineImage;
use Relaticle\EmailIntegration\Support\ComposerPageTo;
use Relaticle\EmailIntegration\Support\EmailHtmlSanitizer;
use Relaticle\EmailIntegration\Support\MailboxOAuthWorkspace;
use Relaticle\EmailIntegration\Support\PersonRecipientFormatter;
use Relaticle\EmailIntegration\Support\QueuedSendNotifier;

/**
 * @property-read Action $createSignatureAction
 * @property-read Action $createTemplateAction
 * @property-read Action $grantSendPermissionAction
 */
final class EmailComposer extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use WithFileUploads;

    /**
     * Where this instance renders. `floating` is the bottom-right window that
     * handles Compose; `inline` is the copy docked under a message being read,
     * which handles replies and forwards only. Both are the same component, so
     * the toolbar, attachments, drafts, templates and signatures behave
     * identically on either surface. The dock only decides chrome and which
     * open event the instance answers.
     */
    #[Locked]
    public string $dock = 'floating';

    public bool $isOpen = false;

    public bool $isMinimized = false;

    public bool $isExpanded = false;

    /**
     * The message this draft was made from, replied to OR forwarded. Drives what is
     * shown above the draft and survives a save, so reopening resumes the same task.
     */
    public ?string $sourceEmailId = null;

    /**
     * Set only when the draft answers a message, so the outgoing email threads against
     * it. A forward has a source but must not thread, which is why this is separate
     * from {@see $sourceEmailId}.
     */
    #[Locked]
    public ?string $inReplyToEmailId = null;

    public ?string $replyMode = null;

    /** What a reply or forward held when it opened, so closing it untouched saves no draft. */
    #[Locked]
    public ?string $openedAs = null;

    public ?string $draftId = null;

    #[Locked]
    public int $draftVersion = 0;

    public string $autosaveState = 'idle';

    #[Locked]
    public bool $relaWriting = false;

    /** @var array<string, list<string>> */
    public array $variableWarning = [];

    public bool $showVariablePreview = false;

    public int $previewIndex = 0;

    public bool $followUp = false;

    #[Locked]
    public ?string $scheduledFor = null;

    public ?string $accountId = null;

    /**
     * Record this compose was opened from. The queued send is linked immediately
     * so it appears on that record's Emails tab without waiting for Gmail import.
     */
    public ?string $linkRecordType = null;

    public ?string $linkRecordId = null;

    /** @var list<string> */
    public array $to = [];

    /** @var list<string> */
    public array $cc = [];

    /** @var list<string> */
    public array $bcc = [];

    public bool $isMassSend = false;

    /**
     * @var list<array{personId: string, email: string, name: string}>
     */
    public array $massRecipients = [];

    public bool $showCc = false;

    public bool $showBcc = false;

    public ?string $subject = null;

    /**
     * Raw storage for the `bodyHtml` RichEditor field. Filament's RichEditor keeps
     * its bound Livewire property as the internal Tiptap document (an array), not
     * an HTML string. The HTML string only exists at the field's dehydrated
     * boundary (see {@see self::bodyHtmlValue()} / {@see self::setBodyHtml()}).
     * Do not read/write this property directly.
     */
    public mixed $bodyHtml = null;

    public ?string $signatureId = null;

    #[Locked]
    public ?string $pageTo = null;

    #[Locked]
    public ?string $pageRecordType = null;

    #[Locked]
    public ?string $pageRecordId = null;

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
     * Pending uploads: `TemporaryUploadedFile`s not yet written to the attachment
     * disk. They become {@see $savedAttachments} the moment the draft is saved.
     *
     * @var array<int, mixed>
     */
    public array $attachments = [];

    /**
     * Attachments already persisted against the open draft, as
     * `{id, filename, size}`. The chip row renders these alongside the pending
     * uploads, which expose the same three facts through a different API.
     *
     * @var list<array{id: string, filename: string, size: int}>
     */
    public array $savedAttachments = [];

    /**
     * `$draftId` is its own parameter, not a `$payload` key. Livewire resolves
     * event listener arguments by matching each incoming event parameter to
     * a method parameter BY NAME (`Livewire\ImplicitlyBoundMethod`, layered on
     * Laravel's container method-call binding), and this applies uniformly
     * whether the event came from a PHP-side `$this->dispatch('composer:open',
     * draftId: $id)` / the test helper, or a JS-side `$wire.dispatch('composer:open',
     * { draftId: id })`. The browser CustomEvent's `detail` object is decoded
     * into the exact same string-keyed shape server-side, it is NOT positional.
     * A same-named `$payload['draftId']` entry is never populated by either
     * caller; only a literal `draftId` parameter is.
     *
     * @param  array{
     *     to?: list<string>,
     *     massSend?: bool,
     *     recipients?: list<array{personId: string, email: string, name: string}>,
     *     linkRecordType?: class-string,
     *     linkRecordId?: string,
     * }  $payload
     */
    public function open(array $payload = [], ?string $draftId = null): void
    {
        // Compose belongs to the floating window. Both instances hear the event.
        if ($this->dock !== 'floating') {
            return;
        }

        // A second `composer:open` while a draft is already in progress (e.g. the `c`
        // shortcut firing after a click landed on a button, not an input) must not
        // wipe what the user has typed. Just bring the composer back into view.
        // Bulk mass send is different: it is a deliberate new session and must apply.
        if ($this->isOpen && ! ($payload['massSend'] ?? false)) {
            $this->isMinimized = false;

            return;
        }

        if ($this->isOpen) {
            $this->isMinimized = false;
        }

        $account = $this->sendableAccount() ?? $this->activeAccounts()->first();

        if (! $account instanceof ConnectedAccount) {
            return;
        }

        $this->resetComposerState();

        $this->accountId = (string) $account->getKey();
        $this->isMassSend = (bool) ($payload['massSend'] ?? false);
        $this->massRecipients = $this->isMassSend
            ? ($payload['recipients'] ?? [])
            : [];
        $this->to = $this->isMassSend
            ? []
            : ($payload['to'] ?? ($this->pageTo !== null && $this->pageTo !== '' ? [$this->pageTo] : []));
        $this->linkRecordType = $payload['linkRecordType'] ?? ($this->isMassSend ? null : $this->pageRecordType);
        $this->linkRecordId = $payload['linkRecordId'] ?? ($this->isMassSend ? null : $this->pageRecordId);

        $signature = $this->defaultSignatureFor($this->accountId);
        $this->signatureId = $signature?->getKey();
        $this->setBodyHtml(resolve(EmailTemplateRenderService::class)
            ->applySignatureBlock('<p></p>', $signature));

        if ($draftId !== null) {
            $this->loadDraft($draftId);
        }

        $this->isOpen = true;
        $this->isMinimized = false;
        $this->isExpanded = $this->isMassSend || $this->sourceEmailId !== null;
    }

    /**
     * Open the docked composer as a reply, reply-all or forward of `$emailId`.
     * Only the inline instance answers, so the floating window stays free for a
     * separate compose draft.
     */
    public function openReply(string $emailId, string $mode = 'reply'): void
    {
        if ($this->dock !== 'inline') {
            return;
        }

        $email = $this->replyableEmail($emailId);

        if (! $email instanceof Email) {
            return;
        }

        $account = $this->sendableAccount() ?? $this->activeAccounts()->first();

        if (! $account instanceof ConnectedAccount) {
            return;
        }

        $this->resetComposerState();

        $user = $this->authUser();
        $this->accountId = (string) $account->getKey();

        $this->replyMode = in_array($mode, ['reply', 'reply_all', 'forward'], true) ? $mode : 'reply';

        $this->to = $this->replyMode === 'forward' ? [] : $email->replyRecipients();
        $this->cc = $this->replyMode === 'reply_all'
            ? array_values(array_udiff($email->replyAllRecipients($account->email_address), $this->to, strcasecmp(...)))
            : [];
        $this->showCc = $this->cc !== [];

        // Only prefill the original subject when the viewer is entitled to see it.
        // `can('view')` is true at METADATA_ONLY; `viewSubject` is not.
        $originalSubject = $user->can('viewSubject', $email) ? ($email->subject ?? '') : '';
        $this->subject = $this->prefixedSubject($originalSubject);

        $this->sourceEmailId = (string) $email->getKey();
        // A forward carries its source for display, but must not thread against it.
        $this->inReplyToEmailId = $this->replyMode === 'forward' ? null : $this->sourceEmailId;

        if ($this->replyMode === 'forward' && $user->can('viewBody', $email)) {
            $this->loadForwardedAttachments($email);
        }

        $signature = $this->defaultSignatureFor($this->accountId);
        $this->signatureId = $signature?->getKey();
        $this->setBodyHtml(resolve(EmailTemplateRenderService::class)
            ->applySignatureBlock('<p></p>', $signature));

        $this->isOpen = true;
        $this->isMinimized = false;
        $this->openedAs = $this->draftFingerprint();

        $this->dispatch('composer:opened-inline');
    }

    /**
     * Close the docked composer because the reader moved to a different message.
     * The draft answers the email that was on screen, so it must not stay attached
     * under a different one. Anything typed is saved as a draft on the way out.
     */
    public function dismissInline(): void
    {
        if ($this->dock !== 'inline' || ! $this->isOpen) {
            return;
        }

        $this->close();
    }

    /**
     * Reopen an unfinished reply or forward when the message it belongs to is opened.
     * A draft written here and left behind should be waiting under that message, not
     * only findable by hunting through the Drafts tab.
     */
    public function resumeDraftFor(string $emailId): void
    {
        if ($this->dock !== 'inline' || $this->isOpen) {
            return;
        }

        $original = $this->replyableEmail($emailId);

        if (! $original instanceof Email || blank($original->rfc_message_id)) {
            return;
        }

        $user = $this->authUser();

        $draft = Email::query()
            ->where('user_id', $user->getKey())
            ->where('workspace_id', $user->current_workspace_id)
            ->where('status', EmailStatus::DRAFT)
            ->where('in_reply_to', $original->rfc_message_id)
            ->latest('updated_at')
            ->first();

        $account = $this->activeAccounts()->first();

        if (! $draft instanceof Email || $account === null) {
            return;
        }

        $this->resetComposerState();

        $this->accountId = (string) $account->getKey();

        $this->loadDraft((string) $draft->getKey());

        $this->isOpen = true;
        $this->isMinimized = false;

        $this->dispatch('composer:opened-inline');
    }

    /**
     * The message this draft answers or forwards, for display above it. Only the
     * fitted window shows it, because the inline dock already sits under the real thing.
     */
    #[Computed]
    public function sourceEmail(): ?Email
    {
        if ($this->sourceEmailId === null || $this->dock !== 'floating') {
            return null;
        }

        return $this->replyableEmail($this->sourceEmailId);
    }

    public function replyOnly(): void
    {
        if ($this->replyMode !== 'reply_all') {
            return;
        }

        $this->replyMode = 'reply';
        $this->cc = [];
        $this->showCc = false;
        unset($this->replyOnlyName);
    }

    #[Computed]
    public function replyOnlyName(): ?string
    {
        $email = $this->replyMode === 'reply_all' && $this->cc !== [] && $this->sourceEmailId !== null ? $this->replyableEmail($this->sourceEmailId) : null;
        $address = $email?->replyRecipients()[0] ?? null;

        if ($address === null) {
            return null;
        }

        $participant = $email->participants->first(fn (EmailParticipant $participant): bool => strcasecmp((string) $participant->email_address, $address) === 0);

        return Str::before(trim((string) ($participant?->name ?: $address)), ' ');
    }

    private function prefixedSubject(string $subject): string
    {
        $isForward = $this->replyMode === 'forward';
        $existingPrefix = $isForward ? '(fwd?|wg)' : '(re|aw|sv)';

        if (preg_match('/^\s*'.$existingPrefix.'\s*(\[\d+\]|\(\d+\))?\s*:/iu', $subject) === 1) {
            return $subject;
        }

        return ($isForward ? 'Fwd: ' : 'Re: ').$subject;
    }

    /**
     * The email a reply may target: visible to this user, in the current tenant.
     */
    private function replyableEmail(string $emailId): ?Email
    {
        $user = $this->authUser();

        return resolve(VisibleEmailsQuery::class)->replyableEmail($user, (string) $user->current_workspace_id, $emailId, ['participants', 'shares', 'body', 'attachments']);
    }

    public function send(bool $confirmEmptyVariables = false): void
    {
        if ($this->relaWriting) {
            return;
        }
        DB::transaction(function () use ($confirmEmptyVariables): void {
            if ($this->draftId !== null && ! $this->saveDraftSafely(withAttachments: false)) {
                return;
            }

            $this->sendCurrentMessage($confirmEmptyVariables);
        });
    }

    public function sendLater(string $preset): void
    {
        $option = SendLaterPreset::tryFrom($preset);
        abort_if($option === null || $this->isMassSend, 422);
        $this->sendAt($option->resolve($this->authUser())->toIso8601String());
    }

    public function sendAt(string $localDateTime): void
    {
        abort_if($this->isMassSend, 422);
        validator(['scheduledFor' => $localDateTime], ['scheduledFor' => ['required', 'date']])->validate();
        $date = Date::parse($localDateTime, $this->authUser()->effectiveTimezone())->utc();

        if ($date->lessThan(now()->addMinute())) {
            throw ValidationException::withMessages(['scheduledFor' => __('filament/emails/composer.send_later.too_soon')]);
        }

        $this->scheduledFor = $date->toIso8601String();
        try {
            $this->send();
        } finally {
            if ($this->variableWarning === []) {
                $this->scheduledFor = null;
            }
        }
    }

    /** @return array<string, string> */
    #[Computed]
    public function sendLaterOptions(): array
    {
        return collect(SendLaterPreset::cases())
            ->unique(fn (SendLaterPreset $preset): string => $preset->resolve($this->authUser())->toIso8601String())
            ->mapWithKeys(fn (SendLaterPreset $preset): array => [$preset->value => $preset->label().' · '.$preset->resolve($this->authUser())->setTimezone($this->authUser()->effectiveTimezone())->isoFormat('ddd, MMM D, HH:mm')])
            ->all();
    }

    public function sendLaterAction(): Action
    {
        return Action::make('sendLater')
            ->label(__('filament/emails/composer.send_later.custom'))
            ->modalHeading(__('filament/emails/composer.send_later.title'))
            ->schema([
                DateTimePicker::make('send_at')
                    ->label(__('filament/emails/composer.send_later.time'))
                    ->timezone($this->authUser()->effectiveTimezone())
                    ->native(false)->seconds(false)->minDate(now()->addMinute())->required(),
            ])
            ->action(fn (array $data) => $this->sendAt(Date::parse((string) $data['send_at'], 'UTC')->toIso8601String()));
    }

    private function sendCurrentMessage(bool $confirmEmptyVariables): void
    {
        if (! $this->canSendFromSelectedAccount()) {
            return;
        }

        if ($this->isMassSend) {
            $this->sendMass($confirmEmptyVariables);

            return;
        }

        $this->validate([
            'accountId' => ['required'],
            'to' => ['required', 'array', 'min:1'],
            'to.*' => ['email'],
            'cc.*' => ['email'],
            'bcc.*' => ['email'],
            'subject' => ['required', 'string', 'max:255'],
        ]);

        $bodyHtml = $this->bodyHtmlForPersistence();

        if ($this->isBlankBody($bodyHtml)) {
            $this->addError('bodyHtml', __('filament/emails/composer.validation.body_required'));

            return;
        }

        if (! $this->checkVariables($bodyHtml, $this->variableRecipients(), $confirmEmptyVariables)) {
            return;
        }

        [$paths, $names, $attributes, $unavailable] = $this->collectOutgoingAttachments();

        if ($unavailable !== []) {
            return;
        }

        $email = $this->queueEmail($bodyHtml, $paths, $names, $attributes);

        if (! $email instanceof Email) {
            return;
        }

        if ($this->draftId !== null) {
            resolve(DeleteEmailDraftAction::class)->executeIfExists($this->authUser(), $this->draftId);
        }

        resolve(QueuedSendNotifier::class)->send($email);

        $this->closeComposer();
        $this->dispatch('composer:sent', emailId: $email->getKey());
        // A send both removes the draft (if any) and adds an outbox row.
        $this->dispatch('drafts:changed');
        $this->dispatch('outbox:changed');
    }

    /**
     * @param  list<string>  $attachmentPaths
     * @param  array<string, string>  $attachmentNames
     * @param  array<string, array{is_inline?: bool, content_id?: ?string}>  $attachmentAttributes
     */
    private function queueEmail(string $bodyHtml, array $attachmentPaths, array $attachmentNames, array $attachmentAttributes): ?Email
    {
        $renderer = resolve(EmailTemplateRenderService::class);
        $mergeTagRecord = $this->mergeTagRecord();
        $linkRecord = $this->linkRecord();

        try {
            return resolve(SendEmailAction::class)->execute(
                user: $this->authUser(),
                data: [
                    'connected_account_id' => (string) $this->accountId,
                    'subject' => $renderer->renderPlainText((string) $this->subject, $mergeTagRecord, $this->authUser()),
                    'body_html' => $this->withQuotedBody($renderer->renderForSending($bodyHtml, $mergeTagRecord, $this->authUser())),
                    'to' => array_map(fn (string $email): array => ['email' => $email, 'name' => null], $this->to),
                    'cc' => array_map(fn (string $email): array => ['email' => $email, 'name' => null], $this->cc),
                    'bcc' => array_map(fn (string $email): array => ['email' => $email, 'name' => null], $this->bcc),
                    'in_reply_to_email_id' => $this->inReplyToEmailId,
                    'creation_source' => $this->creationSource(),
                    'batch_id' => null,
                    'follow_up' => $this->followUp,
                    'scheduled_for' => $this->scheduledFor === null ? null : Date::parse($this->scheduledFor),
                    // Interactive sends from the composer keep the undo-send window.
                    'priority' => EmailPriority::PRIORITY,
                    'attachments' => $attachmentPaths,
                    'attachment_file_names' => $attachmentNames,
                    'attachment_attributes' => $attachmentAttributes,
                ],
                linkToType: $linkRecord === null ? null : $linkRecord::class,
                linkToId: $linkRecord?->getKey(),
            );
        } catch (OutboxFull $exception) {
            $this->deleteCopiedAttachmentFiles($attachmentPaths);

            Notification::make()
                ->title(__('filament/emails/composer.notifications.outbox_full.title'))
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return null;
        }
    }

    // An untouched RichEditor still holds `<p></p>`, so `required` never catches a blank
    // message. A body with only a signature block or an image is a real email.
    private function isBlankBody(string $bodyHtml): bool
    {
        return trim(strip_tags($bodyHtml)) === ''
            && ! str_contains($bodyHtml, 'data-id="'.SignatureBlock::ID.'"')
            && ! str_contains($bodyHtml, '<img');
    }

    /**
     * @param  list<array{email: string, record: Model|null}>  $recipients
     */
    private function checkVariables(string $bodyHtml, array $recipients, bool $confirmEmpty): bool
    {
        $check = resolve(EmailVariableCatalogue::class)->check((string) $this->subject, $bodyHtml, $recipients, $this->authUser());
        $this->variableWarning = [];
        if ($check['unknown'] !== []) {
            $this->addError('bodyHtml', __('filament/emails/composer.variables.unresolved', ['tags' => implode(', ', $check['unknown'])]));

            return false;
        }
        if ($check['empty'] !== [] && ! $confirmEmpty) {
            $this->variableWarning = $check['empty'];
            $this->mountAction('confirmEmptyVariables');

            return false;
        }

        return true;
    }

    public function confirmEmptyVariablesAction(): Action
    {
        return Action::make('confirmEmptyVariables')
            ->modalHeading(__('filament/emails/composer.variables.warning_title'))
            ->modalContent(fn (): View => view('email-integration::components.composer-variable-warning', [
                'warnings' => $this->variableWarning,
                'labels' => resolve(EmailVariableCatalogue::class)->variables($this->authUser()),
            ]))
            ->modalSubmitActionLabel(__('filament/emails/composer.variables.send_anyway'))
            ->action(fn () => $this->send(confirmEmptyVariables: true));
    }

    /** @return list<array{email: string, record: Model|null}> */
    private function variableRecipients(): array
    {
        if ($this->isMassSend) {
            return array_map(fn (array $recipient): array => ['email' => $recipient['email'], 'record' => $recipient['person']], $this->massSendRecipients());
        }

        $record = $this->mergeTagRecord();

        return array_map(fn (string $email): array => ['email' => $email, 'record' => $record], $this->to);
    }

    /** @return list<array{person: People, email: string}> */
    private function massSendRecipients(): array
    {
        $personIds = array_values(array_unique(array_column($this->massRecipients, 'personId')));
        $order = array_flip($personIds);
        $people = People::query()->with('company')
            ->where('workspace_id', $this->authUser()->current_workspace_id)
            ->whereKey($personIds)->get()
            ->sortBy(fn (People $person): int => $order[(string) $person->getKey()] ?? PHP_INT_MAX)
            ->values();

        return resolve(MassSendRecipientResolver::class)->resolveFromPeople($people)->recipients;
    }

    /** @return array{email: string, subject: string, html: string|null, index: int, count: int}|null */
    #[Computed]
    public function variablePreview(): ?array
    {
        if (! $this->showVariablePreview) {
            return null;
        }

        $recipients = $this->variableRecipients();
        if ($recipients === []) {
            return null;
        }
        $index = max(0, min($this->previewIndex, count($recipients) - 1));
        $recipient = $recipients[$index];
        $renderer = resolve(EmailTemplateRenderService::class);

        return [
            'email' => $recipient['email'],
            'subject' => $renderer->renderPlainText((string) $this->subject, $recipient['record'], $this->authUser()),
            'html' => EmailHtmlSanitizer::sanitize($renderer->renderForSending($this->bodyHtmlValue(), $recipient['record'], $this->authUser())),
            'index' => $index,
            'count' => count($recipients),
        ];
    }

    private function sendMass(bool $confirmEmptyVariables): void
    {
        $this->validate([
            'accountId' => ['required'],
            'subject' => ['required', 'string', 'max:255'],
        ]);

        if ($this->massRecipients === []) {
            $this->addError('massRecipients', __('filament/emails/composer.mass_send.no_recipients'));

            return;
        }

        $bodyHtml = $this->bodyHtmlForPersistence();

        if ($this->isBlankBody($bodyHtml)) {
            $this->addError('bodyHtml', __('filament/emails/composer.validation.body_required'));

            return;
        }

        $recipients = $this->massSendRecipients();

        if ($recipients === []) {
            $this->addError('massRecipients', __('filament/emails/composer.mass_send.no_recipients'));

            return;
        }

        $variableRecipients = array_map(fn (array $recipient): array => ['email' => $recipient['email'], 'record' => $recipient['person']], $recipients);
        if (! $this->checkVariables($bodyHtml, $variableRecipients, $confirmEmptyVariables)) {
            return;
        }

        [$attachmentPaths, $attachmentNames, $attachmentAttributes, $unavailable] = $this->collectOutgoingAttachments();
        if ($unavailable !== []) {
            return;
        }

        resolve(SendEmailBatchAction::class)->execute(
            user: $this->authUser(),
            recipients: $recipients,
            payload: [
                'connected_account_id' => (string) $this->accountId,
                'subject' => (string) $this->subject,
                'body_html' => $bodyHtml,
                'attachments' => $attachmentPaths,
                'attachment_file_names' => $attachmentNames,
                'attachment_attributes' => $attachmentAttributes,
            ],
        );

        if ($this->draftId !== null) {
            resolve(DeleteEmailDraftAction::class)->executeIfExists($this->authUser(), $this->draftId);
        }

        Notification::make()
            ->success()
            ->title(__('filament/emails/composer.notifications.mass_queued.title'))
            ->body(trans_choice('filament/emails/composer.notifications.mass_queued.body', count($recipients)))
            ->send();

        $this->closeComposer();
        $this->dispatch('drafts:changed');
        $this->dispatch('outbox:changed');
    }

    /**
     * @return array{
     *     0: list<string>,
     *     1: array<string, string>,
     *     2: array<string, array{is_inline?: bool, content_id?: ?string}>,
     *     3: list<EmailAttachment>,
     * }
     */
    private function collectOutgoingAttachments(): array
    {
        [$copiedPaths, $copiedNames, $copiedAttributes, $copiedUnavailable] = $this->copySavedAttachments();
        [$forwardedPaths, $forwardedNames, $forwardedAttributes, $unavailable] = $this->copyForwardedSourceAttachments();
        [$inlinePaths, $inlineNames, $inlineAttributes, $inlineUnavailable] = $this->copyForwardedInlineAttachments();

        $unavailable = [...$copiedUnavailable, ...$unavailable, ...$inlineUnavailable];

        if ($unavailable !== []) {
            $this->notifyUnavailableForwardedAttachments($unavailable, abortingSend: true);
            $this->deleteCopiedAttachmentFiles([...$copiedPaths, ...$forwardedPaths, ...$inlinePaths]);

            return [[], [], [], $unavailable];
        }

        [$pendingPaths, $pendingNames, $pendingAttributes] = $this->storeAttachments();

        return [
            [...$pendingPaths, ...$copiedPaths, ...$forwardedPaths, ...$inlinePaths],
            [...$pendingNames, ...$copiedNames, ...$forwardedNames, ...$inlineNames],
            [...$pendingAttributes, ...$copiedAttributes, ...$forwardedAttributes, ...$inlineAttributes],
            [],
        ];
    }

    private function creationSource(): EmailCreationSource
    {
        if ($this->isMassSend) {
            return EmailCreationSource::MASS_SEND;
        }

        return match ($this->replyMode) {
            'reply' => EmailCreationSource::REPLY,
            'reply_all' => EmailCreationSource::REPLY_ALL,
            'forward' => EmailCreationSource::FORWARD,
            default => EmailCreationSource::COMPOSE,
        };
    }

    /**
     * Append the original message to a reply or forward. The composer never shows
     * this, because the message is on screen above the dock. The recipient's
     * client needs it for the conversation to read as a thread.
     */
    private function withQuotedBody(string $bodyHtml): string
    {
        if ($this->sourceEmailId === null || $this->replyMode === null) {
            return $bodyHtml;
        }

        // Read at send time: the original can be hundreds of KB, and a public property
        // would ship it to the browser and back on every composer request.
        $source = $this->replyableEmail($this->sourceEmailId);

        if (! $source instanceof Email || ! $this->authUser()->can('viewBody', $source)) {
            return $bodyHtml;
        }

        return $source->quotedBelow($bodyHtml, asForward: $this->replyMode === 'forward');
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
     * Put the draft away and keep it. Close and inline dismiss persist; minimize does not.
     */
    public function close(): void
    {
        if ($this->relaWriting) {
            $this->closeComposer();

            return;
        }
        if ($this->saveDraftSafely()) {
            $this->notifyDraftSaved();
        }

        if (in_array($this->autosaveState, ['stale', 'gone'], true)) {
            return;
        }

        $this->closeComposer();
    }

    public function autosave(): void
    {
        if (! $this->isOpen || $this->relaWriting || in_array($this->autosaveState, ['stale', 'gone'], true)) {
            return;
        }

        $this->saveDraftSafely(withAttachments: false);
    }

    #[On('composer:flush-autosave')]
    public function flushForRela(string $composerId): void
    {
        if ($composerId !== $this->getId() || ! $this->isOpen || $this->isMassSend || $this->relaWriting) {
            return;
        }
        if ($this->saveDraftSafely() && $this->draftId !== null) {
            $this->dispatch('composer:autosaved', composerId: $this->getId(), draftId: $this->draftId, draftVersion: $this->draftVersion);
        }
    }

    #[On('composer:rela-started')]
    public function relaStarted(string $composerId): void
    {
        if ($composerId === $this->getId()) {
            $this->relaWriting = true;
        }
    }

    #[On('composer:rela-finished')]
    public function relaFinished(string $composerId, bool $reload): void
    {
        if ($composerId !== $this->getId()) {
            return;
        }
        $this->relaWriting = false;
        if ($reload && $this->isOpen) {
            $this->reloadDraft();
        }
    }

    public function reloadDraft(): void
    {
        if ($this->draftId !== null) {
            $this->loadDraft($this->draftId);
        }
    }

    public function saveAsNewDraft(): void
    {
        $this->saveDraftSafely(asNew: true);
    }

    private function saveDraftSafely(bool $withAttachments = true, bool $asNew = false): bool
    {
        try {
            return $this->persistDraft($withAttachments, $asNew);
        } catch (StaleDraft $exception) {
            $this->autosaveState = $exception->gone ? 'gone' : 'stale';

            return false;
        }
    }

    /**
     * Throw the draft away, including any row a previous save already wrote. This is
     * what the × means: dismissing a draft should not quietly leave it behind in
     * Drafts. {@see close()} is the keep-it path.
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
        if ($value) {
            $this->isExpanded = true;
            $this->syncMassRecipientsFromTo();
            $this->to = [];
            $this->cc = [];
            $this->bcc = [];
            $this->showCc = false;
            $this->showBcc = false;

            return;
        }

        $this->to = $this->massRecipientEmails();
    }

    public function removeMassRecipient(string $personId): void
    {
        $this->massRecipients = array_values(array_filter(
            $this->massRecipients,
            fn (array $recipient): bool => $recipient['personId'] !== $personId,
        ));
    }

    public function addMassRecipient(string $personId): void
    {
        foreach ($this->massRecipients as $recipient) {
            if ($recipient['personId'] === $personId) {
                return;
            }
        }

        $workspaceId = (string) $this->authUser()->current_workspace_id;

        $person = People::query()
            ->where('workspace_id', $workspaceId)
            ->whereKey($personId)
            ->first(['id', 'name']);

        if (! $person instanceof People) {
            return;
        }

        $entries = $this->primaryEmailEntriesForPeople([(string) $person->getKey()], $workspaceId);
        $email = $this->primaryEmailForPersonId($entries, (string) $person->getKey());

        if ($email === null) {
            return;
        }

        $this->massRecipients[] = [
            'personId' => (string) $person->getKey(),
            'email' => $email,
            'name' => PersonRecipientFormatter::displayName($person, $email),
        ];
    }

    public function addMassCompanyTeamRecipients(string $companyId): void
    {
        $workspaceId = (string) $this->authUser()->current_workspace_id;

        $people = People::query()
            ->where('workspace_id', $workspaceId)
            ->where('company_id', $companyId)
            ->get(['id', 'name']);

        if ($people->isEmpty()) {
            return;
        }

        /** @var list<string> $peopleIds */
        $peopleIds = [];

        foreach ($people as $person) {
            $peopleIds[] = (string) $person->getKey();
        }

        $entries = $this->primaryEmailEntriesForPeople($peopleIds, $workspaceId);
        $existingPersonIds = array_column($this->massRecipients, 'personId');

        foreach ($people as $person) {
            $personId = (string) $person->getKey();

            if (in_array($personId, $existingPersonIds, true)) {
                continue;
            }

            $email = $this->primaryEmailForPersonId($entries, $personId);

            if ($email === null) {
                continue;
            }

            $existingPersonIds[] = $personId;
            $this->massRecipients[] = [
                'personId' => $personId,
                'email' => $email,
                'name' => PersonRecipientFormatter::displayName($person, $email),
            ];
        }
    }

    private function syncMassRecipientsFromTo(): void
    {
        if ($this->to === []) {
            $this->massRecipients = [];

            return;
        }

        $workspaceId = (string) $this->authUser()->current_workspace_id;
        $existingPersonIds = [];
        $nextRecipients = [];

        foreach ($this->to as $address) {
            $email = PersonRecipientFormatter::primaryEmailFromValue($address);

            if ($email === null) {
                continue;
            }

            $person = resolve(PersonByEmailQuery::class)->first($email, $workspaceId);

            if (! $person instanceof People) {
                continue;
            }

            $personId = (string) $person->getKey();

            if (in_array($personId, $existingPersonIds, true)) {
                continue;
            }

            $existingPersonIds[] = $personId;
            $nextRecipients[] = [
                'personId' => $personId,
                'email' => $email,
                'name' => PersonRecipientFormatter::displayName($person, $email),
            ];
        }

        $this->massRecipients = $nextRecipients;
    }

    private function mergeTagRecord(): Company|Opportunity|People|null
    {
        $record = $this->linkRecord();

        if ($record instanceof People) {
            $record->loadMissing('company');

            return $record;
        }

        if ($record instanceof Opportunity) {
            $record->loadMissing('company');

            return $record;
        }

        if ($record instanceof Company) {
            return $record;
        }

        $firstTo = $this->to[0] ?? null;

        if (! is_string($firstTo)) {
            return null;
        }

        $email = PersonRecipientFormatter::primaryEmailFromValue($firstTo);

        if ($email === null) {
            return null;
        }

        $person = resolve(PersonByEmailQuery::class)->first($email, (string) $this->authUser()->current_workspace_id);

        if (! $person instanceof People) {
            return null;
        }

        $person->loadMissing('company');

        return $person;
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function massRecipientEmails(): array
    {
        return array_map(
            fn (array $recipient): string => $recipient['email'],
            $this->massRecipients,
        );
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
        $kept = [];
        $tooLarge = [];
        $wrongType = [];
        $empty = [];
        $total = array_sum(array_column($this->savedAttachments, 'size'));

        foreach ($this->attachments as $file) {
            if (! $file instanceof TemporaryUploadedFile) {
                continue;
            }

            $size = $file->getSize();

            if ($size > ForwardAttachmentCopyService::MAX_ATTACHMENT_BYTES || $total + $size > ForwardAttachmentCopyService::MAX_ATTACHMENTS_TOTAL_BYTES) {
                $tooLarge[] = $file->getClientOriginalName();
                $file->delete();

                continue;
            }

            if ($size === 0) {
                $empty[] = $file->getClientOriginalName();
                $file->delete();

                continue;
            }

            if (! UploadAllowlist::isAllowedEmailAttachment($file)) {
                $wrongType[] = $file->getClientOriginalName();
                $file->delete();

                continue;
            }

            $total += $size;
            $kept[] = $file;
        }

        $this->attachments = $kept;

        $this->notifyRejected('attachment_too_large', $tooLarge, [
            'max' => Number::fileSize(ForwardAttachmentCopyService::MAX_ATTACHMENT_BYTES),
            'total' => Number::fileSize(ForwardAttachmentCopyService::MAX_ATTACHMENTS_TOTAL_BYTES),
        ]);
        $this->notifyRejected('attachment_empty', $empty);
        $this->notifyRejected('attachment_type_not_allowed', $wrongType);
    }

    /**
     * @param  list<string>  $files
     * @param  array<string, string>  $replace
     */
    private function notifyRejected(string $key, array $files, array $replace = []): void
    {
        if ($files === []) {
            return;
        }

        Notification::make()
            ->warning()
            ->title(__("filament/emails/composer.notifications.{$key}.title"))
            ->body(__("filament/emails/composer.notifications.{$key}.body", ['files' => implode(', ', $files), ...$replace]))
            ->send();
    }

    public function removeAttachment(int $index): void
    {
        unset($this->attachments[$index]);

        $this->attachments = array_values($this->attachments);
    }

    /**
     * Detach a file the open draft has already stored. Unlike a pending upload
     * this has to reach the database and the disk, so it goes through an action
     * that re-verifies ownership.
     */
    public function removeSavedAttachment(string $attachmentId): void
    {
        if ($this->draftId === null) {
            $this->savedAttachments = array_values(array_filter(
                $this->savedAttachments,
                fn (array $attachment): bool => $attachment['id'] !== $attachmentId,
            ));

            return;
        }

        resolve(DeleteDraftAttachmentAction::class)
            ->execute($this->authUser(), $this->draftId, $attachmentId);

        $this->savedAttachments = array_values(array_filter(
            $this->savedAttachments,
            fn (array $attachment): bool => $attachment['id'] !== $attachmentId,
        ));

        $this->dispatch('drafts:changed');
    }

    public function bodySchema(Schema $schema): Schema
    {
        return $schema->components([
            RichEditor::make('bodyHtml')
                ->label(__('filament/emails/composer.fields.message'))
                ->hiddenLabel()
                ->resizableImages()
                ->fileAttachmentsDisk(EmailAttachment::DISK)
                ->fileAttachmentsDirectory(fn (): string => EmailAttachment::composeImagesDirectory((string) $this->authUser()->current_workspace_id))
                ->fileAttachmentsVisibility('private')
                // The local disk cannot sign a URL, and Storage::url() points at the public disk.
                ->getFileAttachmentUrlUsing(fn (mixed $file): ?string => resolve(ComposerInlineImage::class)->previewUrl($this->authUser(), $file))
                ->statePath('bodyHtml')
                ->plugins([new ComposerCommandsPlugin])
                ->customBlocks([SignatureBlock::class])
                ->placeholder(__('filament/emails/composer.fields.body_placeholder'))
                ->toolbarButtons([
                    ['bold', 'italic', 'link'],
                    [ToolbarButtonGroup::make(__('filament/emails/composer.toolbar.lists'), ['bulletList', 'orderedList'])],
                    ['attachFiles'],
                    [ToolbarButtonGroup::make(__('filament/emails/composer.toolbar.more'), ['paragraph', 'h2', 'h3', 'strike', 'underline', 'blockquote', 'codeBlock'])],
                ])
                ->floatingToolbars([
                    'paragraph' => ['bold', 'italic', 'underline', 'strike', 'link', 'bulletList', 'orderedList', 'blockquote'],
                ])
                ->extraAttributes(fn (): array => ['class' => 'email-composer-body', ...$this->commandAttributes()]),
        ]);
    }

    /** @return array<string, string> */
    private function commandAttributes(): array
    {
        $commands = [];
        foreach ($this->templateOptions() as $id => $label) {
            $commands[] = ['id' => $id, 'label' => $label, 'kind' => 'template'];
        }
        foreach ($this->signatureOptions() as $id => $label) {
            $commands[] = ['id' => $id, 'label' => $label, 'kind' => 'signature'];
        }

        return ComposerCommandsPlugin::attributes($this->authUser(), $commands);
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
     * @return list<array{
     *     type: 'person'|'company_team',
     *     id: string,
     *     label: string,
     *     description: string|null,
     *     email?: string,
     *     count?: int,
     *     countLabel?: string,
     *     emails?: list<string>,
     *     avatarUrl: string|null,
     *     iconPath: string|null,
     *     circular: bool,
     * }>
     */
    #[Computed(persist: true, seconds: 300)]
    public function recipientOptions(): array
    {
        $workspaceId = (string) $this->authUser()->current_workspace_id;
        $people = People::query()
            ->where('workspace_id', $workspaceId)
            ->orderBy('name')
            ->limit(300)
            ->get(['id', 'name', 'company_id']);

        $peopleIds = [];

        foreach ($people as $person) {
            $peopleIds[] = (string) $person->getKey();
        }

        $primaryEmailEntries = $this->primaryEmailEntriesForPeople($peopleIds, $workspaceId);
        $options = [];

        foreach ($people as $person) {
            $personId = (string) $person->getKey();
            $email = $this->primaryEmailForPersonId($primaryEmailEntries, $personId);

            if ($email === null) {
                continue;
            }

            $options[] = [
                'type' => 'person',
                'id' => $personId,
                'label' => PersonRecipientFormatter::displayName($person, $email),
                'description' => $email,
                'email' => $email,
                ...$this->recipientChipAppearance($person),
            ];
        }

        foreach ($this->companyTeamRecipientOptions($workspaceId) as $companyOption) {
            $options[] = $companyOption;
        }

        return $options;
    }

    public function addCompanyTeamRecipients(string $companyId, string $field = 'to'): void
    {
        if (! in_array($field, ['to', 'cc', 'bcc'], true)) {
            return;
        }

        $workspaceId = (string) $this->authUser()->current_workspace_id;
        $people = People::query()
            ->where('workspace_id', $workspaceId)
            ->where('company_id', $companyId)
            ->get(['id']);

        $peopleIds = [];

        foreach ($people as $person) {
            $peopleIds[] = (string) $person->getKey();
        }

        $emails = [];

        foreach ($this->primaryEmailEntriesForPeople($peopleIds, $workspaceId) as $entry) {
            $emails[] = $entry['email'];
        }
        $nextRecipients = match ($field) {
            'cc' => $this->cc,
            'bcc' => $this->bcc,
            default => $this->to,
        };

        foreach ($emails as $email) {
            if (! in_array($email, $nextRecipients, true)) {
                $nextRecipients[] = $email;
            }
        }

        if ($field === 'cc') {
            $this->cc = $nextRecipients;

            return;
        }

        if ($field === 'bcc') {
            $this->bcc = $nextRecipients;

            return;
        }

        $this->to = $nextRecipients;
    }

    /**
     * @return list<array{
     *     type: 'company_team',
     *     id: string,
     *     label: string,
     *     description: string,
     *     count: int,
     *     countLabel: string,
     *     emails: list<string>,
     *     avatarUrl: string|null,
     *     iconPath: string|null,
     *     circular: bool,
     * }>
     */
    private function companyTeamRecipientOptions(string $workspaceId): array
    {
        $people = People::query()
            ->where('workspace_id', $workspaceId)
            ->whereNotNull('company_id')
            ->orderBy('name')
            ->get(['id', 'name', 'company_id']);

        $peopleIds = [];

        foreach ($people as $person) {
            $peopleIds[] = (string) $person->getKey();
        }

        $primaryEmailEntries = $this->primaryEmailEntriesForPeople($peopleIds, $workspaceId);
        $companyCounts = [];
        $companyEmails = [];

        foreach ($people as $person) {
            $email = $this->primaryEmailForPersonId($primaryEmailEntries, (string) $person->getKey());

            if ($email === null) {
                continue;
            }

            if ($person->company_id === null) {
                continue;
            }

            $companyId = (string) $person->company_id;
            $companyCounts[$companyId] = ($companyCounts[$companyId] ?? 0) + 1;
            $companyEmails[$companyId][] = $email;
        }

        if ($companyCounts === []) {
            return [];
        }

        /** @var list<array{type: 'company_team', id: string, label: string, description: string, count: int, countLabel: string, emails: list<string>, avatarUrl: string|null, iconPath: string|null, circular: bool}> */
        return Company::query()
            ->where('workspace_id', $workspaceId)
            ->whereKey(array_keys($companyCounts))
            ->with('media')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(function (Company $company) use ($companyCounts, $companyEmails): array {
                $companyId = (string) $company->getKey();

                return [
                    'type' => 'company_team',
                    'id' => $companyId,
                    'label' => $company->name,
                    'description' => __('filament/emails/composer.fields.company_team'),
                    'count' => $companyCounts[$companyId],
                    'countLabel' => trans_choice('filament/emails/composer.fields.company_team_people', $companyCounts[$companyId]),
                    'emails' => $companyEmails[$companyId],
                    ...$this->recipientChipAppearance($company),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array{avatarUrl: string|null, iconPath: string|null, circular: bool}
     */
    private function recipientChipAppearance(Model $record): array
    {
        $chip = RecordChip::forRecord($record);

        return [
            'avatarUrl' => $chip->imageUrl,
            'iconPath' => $chip->iconPath,
            'circular' => $chip->circular,
        ];
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function accountOptions(): array
    {
        return $this->activeAccounts()
            ->mapWithKeys(fn (ConnectedAccount $account): array => [(string) $account->getKey() => $account->label])
            ->all();
    }

    /**
     * The account the email will actually be sent from, for the "From" row.
     */
    #[Computed]
    public function fromAccount(): ?ConnectedAccount
    {
        $accountId = $this->ownedAccountId();

        return $accountId === null
            ? null
            : $this->activeAccounts()->firstWhere(fn (ConnectedAccount $account): bool => (string) $account->getKey() === $accountId);
    }

    /**
     * Avatar for the "From" row, generated from the sending account's own name,
     * not the signed-in user's profile photo, which would be misleading on a
     * shared or delegated mailbox.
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
     * @param  list<string>  $peopleIds
     * @return list<array{person_id: string, email: string}>
     */
    private function primaryEmailEntriesForPeople(array $peopleIds, string $workspaceId): array
    {
        if ($peopleIds === []) {
            return [];
        }

        $emailField = CustomField::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $workspaceId)
            ->where('entity_type', 'people')
            ->where('code', 'emails')
            ->first();

        if (! $emailField instanceof CustomField) {
            return [];
        }

        $entries = [];

        foreach (CustomFieldValue::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $workspaceId)
            ->where('entity_type', 'people')
            ->where('custom_field_id', $emailField->getKey())
            ->whereIn('entity_id', $peopleIds)
            ->get(['entity_id', 'json_value']) as $value) {
            $email = $this->primaryEmailFromValue($value->json_value);

            if ($email !== null) {
                $entries[] = [
                    'person_id' => (string) $value->entity_id,
                    'email' => $email,
                ];
            }
        }

        return $entries;
    }

    /**
     * @param  list<array{person_id: string, email: string}>  $entries
     */
    private function primaryEmailForPersonId(array $entries, string $personId): ?string
    {
        foreach ($entries as $entry) {
            if ($entry['person_id'] === $personId) {
                return $entry['email'];
            }
        }

        return null;
    }

    private function primaryEmailFromValue(mixed $value): ?string
    {
        return PersonRecipientFormatter::primaryEmailFromValue($value);
    }

    /**
     * Workspace templates the user may apply: shared ones plus their own.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function templateOptions(): array
    {
        return $this->ownedTemplates()->pluck('name', 'id')->all();
    }

    /**
     * Fill subject and body from a template, keeping the current signature below
     * the template body so applying one never discards it.
     */
    public function applyTemplate(string $templateId): void
    {
        $template = $this->ownedTemplates()->whereKey($templateId)->first();

        if (! $template instanceof EmailTemplate) {
            return;
        }

        $signature = filled($this->signatureId)
            ? EmailSignature::query()
                ->where('connected_account_id', $this->ownedAccountId())
                ->whereKey($this->signatureId)
                ->first()
            : null;

        $this->subject = $template->subject;
        $this->setBodyHtml(resolve(EmailTemplateRenderService::class)->applySignatureBlock((string) $template->body_html, $signature));
    }

    /**
     * Save what is currently in the composer as a reusable template, without
     * leaving the composer. The signature block is stripped from the prefilled
     * body: {@see self::applyTemplate()} re-applies the current signature below
     * the template body, so keeping it here would duplicate it.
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
                $account = $this->selectedAccount();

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
                    ->maxLength(100),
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
     * @return EloquentBuilder<EmailTemplate>
     */
    private function ownedTemplates(): EloquentBuilder
    {
        return EmailTemplate::query()
            ->where('workspace_id', $this->authUser()->current_workspace_id)
            ->where(fn (Builder $query): Builder => $query
                ->where('is_shared', true)
                ->orWhere('created_by', $this->authUser()->getKey()));
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function signatureOptions(): array
    {
        $accountId = $this->ownedAccountId();

        if ($accountId === null) {
            return [];
        }

        return EmailSignature::query()
            ->where('connected_account_id', $accountId)
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * `accountId` is a plain public Livewire property, so a client can post any
     * ULID. Reject anything that isn't one of this user's own active accounts so
     * every downstream read (signature options, the default signature, `send()`)
     * inherits ownership instead of re-deriving it. See {@see self::ownedAccountId()}.
     */
    public function updatedAccountId(?string $value): void
    {
        if ($value !== null && ! $this->isOwnedAccountId($value)) {
            $this->accountId = null;

            return;
        }

        $signature = $this->defaultSignatureFor($value);
        $this->signatureId = $signature?->getKey();
        $this->updatedSignatureId($this->signatureId);
    }

    public function updatedSignatureId(?string $value): void
    {
        $accountId = $this->ownedAccountId();

        $signature = (filled($value) && $accountId !== null)
            ? EmailSignature::query()
                ->where('connected_account_id', $accountId)
                ->whereKey($value)
                ->first()
            : null;

        $body = $this->bodyHtmlValue();
        $this->setBodyHtml(resolve(EmailTemplateRenderService::class)
            ->applySignatureBlock($body !== '' ? $body : '<p></p>', $signature));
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

    /**
     * Dehydrate the composer body for persistence or send. RichEditor keeps inline
     * images as Livewire upload ids until {@see RichEditor::saveFileAttachments()}
     * runs; Filament forms do that automatically on submit, but this composer sends
     * through a custom Livewire action instead.
     */
    private function bodyHtmlForPersistence(): string
    {
        $this->bodyField()->saveFileAttachments();

        return $this->bodyHtmlValue();
    }

    private function bodyField(): RichEditor
    {
        $component = $this->getSchema('bodySchema')?->getComponent('bodyHtml');

        throw_unless($component instanceof RichEditor, LogicException::class, 'The email composer body field is not registered on the bodySchema.');

        return $component;
    }

    /**
     * Persist pending uploads to the same disk/directory the old Filament
     * FileUpload used, in the shape SendEmailAction consumes.
     *
     * @return array{0: list<string>, 1: array<string, string>, 2: array<string, array{is_inline: bool, content_id: ?string}>}
     */
    private function storeAttachments(): array
    {
        $files = array_values(array_filter($this->attachments, static fn (mixed $file): bool => $file instanceof TemporaryUploadedFile));

        foreach ($files as $file) {
            if (! UploadAllowlist::isAllowedEmailAttachment($file)) {
                throw ValidationException::withMessages([
                    'attachments' => __('filament/emails/composer.notifications.attachment_type_not_allowed.body', ['files' => $file->getClientOriginalName()]),
                ]);
            }
        }

        $paths = [];
        $names = [];

        foreach ($files as $file) {
            $path = (string) $file->store('email-attachments', EmailAttachment::DISK);
            $paths[] = $path;
            $names[$path] = $file->getClientOriginalName();
        }

        return [$paths, $names, []];
    }

    /**
     * Duplicate the open draft's stored attachments for the outgoing email. The
     * copy is deliberate: the queued email and the draft must not share bytes,
     * or deleting the draft right after send (see {@see self::send()}) would pull
     * the files out from under a message that has not gone out yet.
     *
     * Rows with no bytes (a forward whose provider download failed at save)
     * are retried here. A second failure aborts send the same way a direct
     * forward does.
     *
     * @return array{0: list<string>, 1: array<string, string>, 2: array<string, array{is_inline: bool, content_id: ?string}>, 3: list<EmailAttachment>}
     */
    private function copySavedAttachments(): array
    {
        if ($this->draftId === null || $this->savedAttachments === []) {
            return [[], [], [], []];
        }

        $attachments = EmailAttachment::query()
            ->with('email.connectedAccount')
            ->where('email_id', $this->draftId)
            ->where('is_inline', false)
            ->whereIn('id', array_column($this->savedAttachments, 'id'))
            ->whereHas('email', fn (Builder $query): Builder => $query
                ->where('user_id', $this->authUser()->getKey())
                ->where('workspace_id', $this->authUser()->current_workspace_id)
                ->where('status', EmailStatus::DRAFT))
            ->get();

        [$paths, $names, $attributes, $unavailable] = $this->copyAttachmentRecords($attachments);

        // A missing local upload is still omitted. Placeholders and provider-backed
        // files abort send, matching a direct forward.
        $unavailable = array_values(array_filter(
            $unavailable,
            fn (EmailAttachment $attachment): bool => $attachment->storage_path === null
                || filled($attachment->provider_attachment_id),
        ));

        return [$paths, $names, $attributes, $unavailable];
    }

    /**
     * Put the source email's downloadable files into {@see $savedAttachments} so
     * they show as chips and are copied on send or save. Inline CID images are
     * copied separately ({@see self::copyForwardedInlineAttachments()}) so they
     * do not appear as removable files. Oversized files are dropped with the
     * same cap as uploads.
     */
    private function loadForwardedAttachments(Email $email): void
    {
        [$forwardable, $rejected] = resolve(ForwardAttachmentCopyService::class)
            ->forwardableNonInlineAttachments($email);

        /** @var list<array{id: string, filename: string, size: int}> $kept */
        $kept = [];

        foreach ($forwardable as $attachment) {
            $kept[] = [
                'id' => (string) $attachment->getKey(),
                'filename' => (string) $attachment->filename,
                'size' => (int) $attachment->size,
            ];
        }

        $this->savedAttachments = $kept;

        if ($rejected === []) {
            return;
        }

        Notification::make()
            ->warning()
            ->title(__('filament/emails/composer.notifications.attachment_too_large.title'))
            ->body(__('filament/emails/composer.notifications.attachment_too_large.body', [
                'files' => implode(', ', $rejected),
                'max' => Number::fileSize(ForwardAttachmentCopyService::MAX_ATTACHMENT_BYTES),
                'total' => Number::fileSize(ForwardAttachmentCopyService::MAX_ATTACHMENTS_TOTAL_BYTES),
            ]))
            ->send();
    }

    /**
     * Copy remaining source-email files for a forward that has not yet saved
     * them onto a draft. After persist, {@see $savedAttachments} holds draft
     * ids and this becomes a no-op. The source files themselves stay put.
     *
     * @return array{0: list<string>, 1: array<string, string>, 2: array<string, array{is_inline: bool, content_id: ?string}>, 3: list<EmailAttachment>}
     */
    private function copyForwardedSourceAttachments(): array
    {
        if ($this->replyMode !== 'forward' || $this->sourceEmailId === null || $this->savedAttachments === []) {
            return [[], [], [], []];
        }

        $source = $this->replyableEmail($this->sourceEmailId);

        if (! $source instanceof Email || $this->authUser()->cannot('viewBody', $source)) {
            return [[], [], [], []];
        }

        return resolve(ForwardAttachmentCopyService::class)->copyNonInlineByIds(
            $this->authUser(),
            $source,
            array_column($this->savedAttachments, 'id'),
        );
    }

    /**
     * Copy CID images for a forward. Before the first draft save they still live
     * on the source email. After persist they live on the draft (hidden from
     * chips) and must be copied from there so send does not share those bytes.
     *
     * @return array{0: list<string>, 1: array<string, string>, 2: array<string, array{is_inline: bool, content_id: ?string}>, 3: list<EmailAttachment>}
     */
    private function copyForwardedInlineAttachments(): array
    {
        if ($this->draftId !== null) {
            return $this->copyDraftInlineAttachments();
        }

        return $this->copySourceInlineAttachments();
    }

    /**
     * @return array{0: list<string>, 1: array<string, string>, 2: array<string, array{is_inline: bool, content_id: ?string}>, 3: list<EmailAttachment>}
     */
    private function copySourceInlineAttachments(): array
    {
        if ($this->replyMode !== 'forward' || $this->sourceEmailId === null || $this->draftId !== null) {
            return [[], [], [], []];
        }

        $source = $this->replyableEmail($this->sourceEmailId);

        if (! $source instanceof Email || $this->authUser()->cannot('viewBody', $source)) {
            return [[], [], [], []];
        }

        return resolve(ForwardAttachmentCopyService::class)->copyInlineFromSource($this->authUser(), $source);
    }

    /**
     * @return array{0: list<string>, 1: array<string, string>, 2: array<string, array{is_inline: bool, content_id: ?string}>, 3: list<EmailAttachment>}
     */
    private function copyDraftInlineAttachments(): array
    {
        if ($this->draftId === null) {
            return [[], [], [], []];
        }

        $attachments = EmailAttachment::query()
            ->with('email.connectedAccount')
            ->where('email_id', $this->draftId)
            ->where('is_inline', true)
            ->whereHas('email', fn (Builder $query): Builder => $query
                ->where('user_id', $this->authUser()->getKey())
                ->where('workspace_id', $this->authUser()->current_workspace_id)
                ->where('status', EmailStatus::DRAFT))
            ->get();

        return $this->copyAttachmentRecords($attachments, inline: true);
    }

    /**
     * @param  iterable<int, EmailAttachment>  $attachments
     * @return array{0: list<string>, 1: array<string, string>, 2: array<string, array{is_inline: bool, content_id: ?string}>, 3: list<EmailAttachment>}
     */
    private function copyAttachmentRecords(iterable $attachments, bool $inline = false): array
    {
        return resolve(ForwardAttachmentCopyService::class)->copyRecords(
            $this->authUser(),
            $attachments,
            $inline,
        );
    }

    /**
     * @param  list<EmailAttachment>  $attachments
     */
    private function notifyUnavailableForwardedAttachments(array $attachments, bool $abortingSend): void
    {
        $key = $abortingSend
            ? 'filament/emails/composer.notifications.send_attachment_unavailable'
            : 'filament/emails/composer.notifications.attachment_unavailable';

        $notification = Notification::make()
            ->title(__($key.'.title'))
            ->body(__($key.'.body', [
                'files' => implode(', ', array_map(
                    fn (EmailAttachment $attachment): string => (string) $attachment->filename,
                    $attachments,
                )),
            ]));

        $abortingSend ? $notification->danger() : $notification->warning();

        $notification->send();
    }

    /**
     * @param  list<string>  $paths
     */
    private function deleteCopiedAttachmentFiles(array $paths): void
    {
        resolve(ForwardAttachmentCopyService::class)->deleteCopiedFiles($paths);
    }

    private function persistDraft(bool $withAttachments = true, bool $asNew = false): bool
    {
        if ($this->isDraftEmpty($withAttachments)) {
            return false;
        }

        $accountId = $this->ownedAccountId();

        if ($accountId === null) {
            return false;
        }

        $files = $this->draftAttachmentData($withAttachments, $asNew);

        try {
            $draft = resolve(SaveEmailDraftAction::class)->execute(
                user: $this->authUser(),
                data: [
                    'connected_account_id' => $accountId,
                    'subject' => $this->subject,
                    'body_html' => $this->bodyHtmlForPersistence(),
                    'to' => $this->isMassSend ? $this->massRecipientEmails() : $this->to,
                    'cc' => $this->isMassSend ? [] : $this->cc,
                    'bcc' => $this->isMassSend ? [] : $this->bcc,
                    'source_email_id' => $this->sourceEmailId,
                    'creation_source' => $this->creationSource(),
                    ...$files,
                ],
                draftId: $asNew ? null : $this->draftId,
                expectedVersion: $this->draftVersion,
            );
        } catch (StaleDraft $exception) {
            $this->deleteCopiedAttachmentFiles($files['attachments']);

            throw $exception;
        }

        $created = $asNew || $this->draftId === null;
        $this->draftId = (string) $draft->getKey();
        $this->draftVersion = $draft->draft_version;
        $this->autosaveState = 'saved';

        if ($withAttachments) {
            $this->attachments = [];
        }
        $this->loadSavedAttachments($draft);

        if ($created || $withAttachments) {
            $this->dispatch('drafts:changed');
        }

        return true;
    }

    /** @return array{attachments: list<string>, attachment_file_names: array<string, string>, attachment_attributes: array<string, array{is_inline: bool, content_id: ?string}>, unresolved_attachments: list<array{filename: string, mime_type: string, size: int, is_inline: bool, content_id: ?string, provider_attachment_id: ?string}>} */
    private function draftAttachmentData(bool $withAttachments, bool $asNew): array
    {
        [$paths, $names, $attributes] = $withAttachments ? $this->storeAttachments() : [[], [], []];
        [$forwarded, $forwardedNames, $forwardedAttributes, $unavailable] = $withAttachments ? $this->copyForwardedSourceAttachments() : [[], [], [], []];
        [$inline, $inlineNames, $inlineAttributes, $inlineUnavailable] = $withAttachments ? $this->copySourceInlineAttachments() : [[], [], [], []];
        [$saved, $savedNames, $savedAttributes, $savedUnavailable] = $asNew ? $this->copySavedAttachments() : [[], [], [], []];
        $unavailable = [...$unavailable, ...$inlineUnavailable, ...$savedUnavailable];

        if ($unavailable !== []) {
            $this->notifyUnavailableForwardedAttachments($unavailable, abortingSend: false);
        }

        return [
            'attachments' => [...$paths, ...$forwarded, ...$inline, ...$saved],
            'attachment_file_names' => [...$names, ...$forwardedNames, ...$inlineNames, ...$savedNames],
            'attachment_attributes' => [...$attributes, ...$forwardedAttributes, ...$inlineAttributes, ...$savedAttributes],
            'unresolved_attachments' => $this->unresolvedAttachmentPayload($unavailable),
        ];
    }

    private function notifyDraftSaved(): void
    {
        Notification::make()
            ->success()
            ->title(__('filament/emails/composer.notifications.draft_saved.title'))
            ->send();
    }

    /**
     * @param  list<EmailAttachment>  $attachments
     * @return list<array{filename: string, mime_type: string, size: int, is_inline: bool, content_id: ?string, provider_attachment_id: ?string}>
     */
    private function unresolvedAttachmentPayload(array $attachments): array
    {
        return array_map(fn (EmailAttachment $attachment): array => [
            'filename' => (string) $attachment->filename,
            'mime_type' => (string) ($attachment->mime_type ?: 'application/octet-stream'),
            'size' => (int) $attachment->size,
            'is_inline' => $attachment->is_inline,
            'content_id' => $attachment->content_id,
            'provider_attachment_id' => $attachment->provider_attachment_id,
        ], $attachments);
    }

    private function isDraftEmpty(bool $withAttachments = true): bool
    {
        if ($this->draftId === null && $this->openedAs === $this->draftFingerprint()) {
            return true;
        }

        return blank($this->subject)
            && trim(strip_tags($this->bodyHtmlValue())) === ''
            && $this->to === []
            && $this->cc === []
            && $this->bcc === []
            && $this->massRecipients === []
            && (! $withAttachments || ($this->attachments === [] && $this->savedAttachments === []));
    }

    private function draftFingerprint(): string
    {
        return hash('xxh128', (string) json_encode([
            $this->subject,
            trim(strip_tags($this->bodyHtmlValue())),
            $this->to,
            $this->cc,
            $this->bcc,
            count($this->attachments) + count($this->savedAttachments),
        ]));
    }

    private function loadSavedAttachments(Email $draft): void
    {
        /** @var list<array{id: string, filename: string, size: int}> $rows */
        $rows = $draft->attachments()
            ->where('is_inline', false)
            ->get()
            ->map(fn (EmailAttachment $attachment): array => [
                'id' => (string) $attachment->getKey(),
                'filename' => (string) $attachment->filename,
                'size' => (int) $attachment->size,
            ])
            ->values()
            ->all();

        $this->savedAttachments = $rows;
    }

    /**
     * `$draftId` arrives from the same client-controlled `composer:open` event
     * payload as any other `open()` argument (see {@see self::open()}), so it
     * must be re-verified here rather than trusted. Scope the lookup to this
     * user's own DRAFT rows *within their current workspace* (a multi-workspace user has
     * one `user_id` but no cross-workspace access; Email has no workspace global scope)
     * so a foreign or cross-workspace id can never leak draft content into the
     * composer. A miss (foreign, cross-workspace, deleted, or already sent) is
     * silently ignored and the composer opens blank.
     */
    private function loadDraft(string $draftId): void
    {
        $draft = Email::query()
            ->with(['body', 'participants', 'attachments'])
            ->where('user_id', $this->authUser()->getKey())
            ->where('workspace_id', $this->authUser()->current_workspace_id)
            ->where('status', EmailStatus::DRAFT)
            ->whereKey($draftId)
            ->first();

        if ($draft === null) {
            return;
        }

        $this->draftId = (string) $draft->getKey();
        $this->draftVersion = $draft->draft_version;
        $this->autosaveState = 'saved';

        if ($this->isOwnedAccountId((string) $draft->connected_account_id)) {
            $this->accountId = (string) $draft->connected_account_id;
        } else {
            // The account this draft was composed from was disconnected since
            // it was saved. `open()` already selected a default active account
            // above, so keep that rather than loading a stale, unowned account id
            // that would crash `send()` inside SendEmailAction's ownedBy()
            // lookup with an unhandled ModelNotFoundException.
            Notification::make()
                ->warning()
                ->title(__('filament/emails/composer.notifications.draft_account_disconnected.title'))
                ->body(__('filament/emails/composer.notifications.draft_account_disconnected.body'))
                ->send();
        }

        $this->subject = $draft->subject;
        $this->setBodyHtml($draft->body?->body_html ?: '<p></p>');

        $this->to = $this->participantAddresses($draft, EmailParticipantRole::TO);
        $this->cc = $this->participantAddresses($draft, EmailParticipantRole::CC);
        $this->bcc = $this->participantAddresses($draft, EmailParticipantRole::BCC);

        if ($draft->creation_source === EmailCreationSource::MASS_SEND) {
            $this->isMassSend = true;
            $this->syncMassRecipientsFromTo();
            $this->to = [];
            $this->cc = [];
            $this->bcc = [];
            $this->showCc = false;
            $this->showBcc = false;
        } else {
            $this->showCc = $this->cc !== [];
            $this->showBcc = $this->bcc !== [];
        }

        $this->restoreReplyContext($draft);

        $this->loadSavedAttachments($draft);
    }

    /**
     * Put a reply draft back into reply mode. The link survives as the original's RFC
     * message id on the draft row, so it is resolved back to the email here. That is
     * what lets the composer show what is being answered and thread the sent message.
     */
    private function restoreReplyContext(Email $draft): void
    {
        if (blank($draft->in_reply_to)) {
            return;
        }

        $user = $this->authUser();

        $original = resolve(PreferredEmailCopyService::class)
            ->restrictToVisiblePreferredCopies(
                Email::query()
                    ->with(['body', 'participants', 'from', 'shares'])
                    ->where('workspace_id', $user->current_workspace_id)
                    ->where('rfc_message_id', $draft->in_reply_to),
                $user,
            )
            ->first();

        if (! $original instanceof Email || $user->cannot('view', $original)) {
            return;
        }

        $this->sourceEmailId = (string) $original->getKey();
        $this->replyMode = match ($draft->creation_source) {
            EmailCreationSource::REPLY_ALL => 'reply_all',
            EmailCreationSource::FORWARD => 'forward',
            default => 'reply',
        };
        $this->inReplyToEmailId = $this->replyMode === 'forward' ? null : $this->sourceEmailId;
    }

    /**
     * @return list<string>
     */
    private function participantAddresses(Email $draft, EmailParticipantRole $role): array
    {
        /** @var list<string> */
        return $draft->participants
            ->where('role', $role)
            ->pluck('email_address')
            ->values()
            ->all();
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
            'draftId',
            'draftVersion',
            'autosaveState',
            'relaWriting',
            'variableWarning',
            'showVariablePreview',
            'previewIndex',
            'followUp',
            'scheduledFor',
            'to',
            'cc',
            'bcc',
            'isMassSend',
            'massRecipients',
            'showCc',
            'showBcc',
            'subject',
            'bodyHtml',
            'signatureId',
            'attachments',
            'savedAttachments',
            'replyMode',
            'openedAs',
            'sourceEmailId',
            'inReplyToEmailId',
            'linkRecordType',
            'linkRecordId',
        ]);
        $this->resetErrorBag();
    }

    private function linkRecord(): Company|Opportunity|People|null
    {
        $type = $this->linkRecordType;
        $id = $this->linkRecordId;

        if (! is_string($type) || $id === null || $id === '') {
            return null;
        }

        if (! in_array($type, [Company::class, Opportunity::class, People::class], true)) {
            return null;
        }

        $record = $type::query()
            ->whereKey($id)
            ->where('workspace_id', $this->authUser()->current_workspace_id)
            ->first();

        if ($record instanceof Company || $record instanceof Opportunity || $record instanceof People) {
            return $record;
        }

        return null;
    }

    private function defaultSignatureFor(?string $accountId): ?EmailSignature
    {
        if (blank($accountId)) {
            return null;
        }

        return EmailSignature::query()->defaultFor($accountId)->first();
    }

    /**
     * @return Collection<int, ConnectedAccount>
     */
    private function activeAccounts(): Collection
    {
        return once(fn (): Collection => ConnectedAccount::query()
            ->where('user_id', $this->authUser()->getKey())
            ->where('workspace_id', $this->authUser()->current_workspace_id)
            ->connected()
            ->orderByDesc('is_default')
            ->oldest()
            ->get());
    }

    public function canSendFromSelectedAccount(): bool
    {
        return $this->selectedAccount()?->isSendable() ?? false;
    }

    private function sendableAccount(): ?ConnectedAccount
    {
        return $this->activeAccounts()
            ->first(fn (ConnectedAccount $account): bool => $account->isSendable());
    }

    private function selectedAccount(): ?ConnectedAccount
    {
        if ($this->accountId === null) {
            return null;
        }

        return $this->activeAccounts()
            ->first(fn (ConnectedAccount $account): bool => (string) $account->getKey() === $this->accountId);
    }

    /**
     * `$this->accountId` only ever reaches here as trusted after
     * {@see self::updatedAccountId()} has rejected anything foreign. But that hook
     * firing depends on Livewire's per-property update order, which a hand-crafted
     * payload controls. Re-verify ownership inline so every reader is safe on its
     * own, regardless of hook ordering.
     */
    private function ownedAccountId(): ?string
    {
        if ($this->accountId === null || ! $this->isOwnedAccountId($this->accountId)) {
            return null;
        }

        return $this->accountId;
    }

    private function isOwnedAccountId(string $accountId): bool
    {
        return $this->activeAccounts()
            ->contains(fn (ConnectedAccount $account): bool => (string) $account->getKey() === $accountId);
    }

    private function authUser(): User
    {
        /** @var User */
        return auth()->user();
    }
}
