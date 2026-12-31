<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Enums\CrmEntity;
use App\Models\User;
use App\Services\AvatarService;
use App\Support\Media\UploadAllowlist;
use App\Support\Words;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Data\ComposerDraft;
use Relaticle\EmailIntegration\Data\ComposerResult;
use Relaticle\EmailIntegration\Filament\Pages\EmailInboxPage;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailSignature;
use Relaticle\EmailIntegration\Support\MailboxOAuthWorkspace;

/**
 * What the React composer is told. The Livewire one reads the same services itself.
 */
final readonly class ComposerClient
{
    public function __construct(
        private ComposerMailboxes $mailboxes,
        private ComposerRecipients $recipients,
        private ComposerChoices $choices,
        private ComposerContent $content,
        private RecipientSuggestionService $suggestions,
        private AvatarService $avatars,
    ) {}

    /**
     * Read once, when the member opens the first email of the visit.
     *
     * @return array<string, mixed>
     */
    public function forUser(User $user): array
    {
        return [
            'people' => $this->recipients->options($user),
            'suggestions' => $this->suggestions->addressesFor($user),
            'personIcon' => CrmEntity::People->iconPath(),
            'variables' => EmailTemplateRenderService::MERGE_TAGS,
            'files' => [
                'accept' => UploadAllowlist::emailAccept(),
                'maxBytes' => ForwardAttachmentCopyService::MAX_ATTACHMENT_BYTES,
                'maxTotalBytes' => ForwardAttachmentCopyService::MAX_ATTACHMENTS_TOTAL_BYTES,
                'downloadUrl' => route('email-attachments.download', ['attachment' => ':id']),
            ],
            'outboxUrl' => EmailInboxPage::getUrl(['tab' => 'outbox']),
            'form' => $this->textWords(),
        ];
    }

    /**
     * What the box an email or a template is written in says.
     *
     * @return array<string, mixed>
     */
    public function textWords(): array
    {
        return [
            'link_url' => __('filament-forms::components.rich_editor.actions.link.modal.form.url.label'),
            'link_new_tab' => __('filament-forms::components.rich_editor.actions.link.modal.form.should_open_in_new_tab.label'),
            'uploading' => __('filament-forms::components.rich_editor.uploading_file_message'),
            'tools' => trans('filament-forms::components.rich_editor.tools'),
            'discard_title' => __('filament/panel.phone.discard_title'),
            'discard_body' => __('filament/panel.phone.discard_body'),
            'discard' => __('filament/panel.phone.discard'),
            'discard_keep' => __('filament/panel.phone.discard_keep'),
        ];
    }

    /**
     * What stands beside the text: where it can be sent from, and what can be put in it.
     *
     * @return array<string, mixed>
     */
    public function choices(User $user): array
    {
        $mailboxes = $this->mailboxes->all($user);

        return [
            'mailboxes' => $mailboxes->map(fn (ConnectedAccount $mailbox): array => [
                'id' => (string) $mailbox->getKey(),
                'label' => $mailbox->label,
                'email' => $mailbox->email_address,
                'image' => $this->avatars->generate($mailbox->display_name ?? $mailbox->email_address),
                'signatureId' => $this->mailboxes->defaultSignature($mailbox)?->getKey(),
                'grantUrl' => $mailbox->isSendable() ? null : MailboxOAuthWorkspace::redirectUrl($mailbox->provider->value, $user->currentWorkspace),
            ])->all(),
            'signatures' => EmailSignature::query()
                ->whereIn('connected_account_id', $mailboxes->pluck('id'))
                ->get()
                ->map(static fn (EmailSignature $signature): array => [
                    'id' => (string) $signature->getKey(),
                    'mailboxId' => (string) $signature->connected_account_id,
                    'name' => $signature->name,
                    'html' => Str::sanitizeHtml($signature->content_html),
                ])->all(),
            'templates' => $this->options($this->choices->templateNames($user)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function opened(User $user, ?ComposerResult $result): array
    {
        return $result instanceof ComposerResult
            ? ['draft' => $this->draft($user, $result->draft), 'notices' => $result->notices, 'choices' => $this->choices($user)]
            : ['draft' => null, 'notices' => [], 'choices' => null];
    }

    /**
     * @return array<string, mixed>
     */
    public function draft(User $user, ComposerDraft $draft): array
    {
        return [...$draft->toArray(), 'bodyHtml' => $this->content->forEditor($user, $draft->bodyHtml)];
    }

    /**
     * @return array<string, mixed>
     */
    public function words(): array
    {
        $counted = static fn (string $key): array => array_map(static fn (int $number): string => trans_choice($key, $number, $number > 1 ? ['count' => ':count'] : []), [0, 1, 2]);

        return [
            ...Words::of('filament/emails/composer'),
            'counts' => [
                'summary' => $counted('filament/emails/composer.mass_send.summary'),
                'recipients' => $counted('filament/emails/composer.mass_send.recipients'),
            ],
            'template_form' => Words::of('filament/resources/email-template.fields'),
            'undo' => __('filament/concerns/email-compose.actions.undo.label'),
            'back' => __('filament/panel.tables.views.back'),
        ];
    }

    /**
     * @param  array<string, string>  $names
     * @return list<array{id: string, name: string}>
     */
    private function options(array $names): array
    {
        return array_map(static fn (int|string $id, string $name): array => ['id' => (string) $id, 'name' => $name], array_keys($names), $names);
    }
}
