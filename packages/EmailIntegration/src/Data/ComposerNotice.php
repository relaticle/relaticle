<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Data;

use Illuminate\Support\Number;
use Relaticle\EmailIntegration\Exceptions\AttachmentsUnavailable;
use Relaticle\EmailIntegration\Exceptions\OutboxFull;
use Relaticle\EmailIntegration\Services\ForwardAttachmentCopyService;

/**
 * What the composer tells the member. The Filament page and the React one each show it their own way.
 */
final readonly class ComposerNotice
{
    /**
     * @param  'success'|'warning'|'danger'  $status
     */
    public function __construct(public string $status, public string $title, public ?string $body = null) {}

    public static function draftSaved(): self
    {
        return new self('success', __('filament/emails/composer.notifications.draft_saved.title'));
    }

    public static function queued(): self
    {
        return new self('success', __('filament/concerns/email-compose.notifications.queued.title'), __('filament/concerns/email-compose.notifications.queued.body'));
    }

    public static function sendCancelled(): self
    {
        return new self('success', __('filament/concerns/email-compose.notifications.cancelled.title'));
    }

    public static function tooLateToCancel(): self
    {
        return new self('danger', __('filament/concerns/email-compose.notifications.too_late.title'));
    }

    public static function emailNotFound(): self
    {
        return new self('danger', __('filament/concerns/email-compose.notifications.not_found.title'));
    }

    public static function templateCreated(): self
    {
        return new self('success', __('filament/emails/composer.notifications.template_created.title'));
    }

    public static function signatureCreated(): self
    {
        return new self('success', __('filament/emails/composer.notifications.signature_created.title'));
    }

    public static function massQueued(int $recipients): self
    {
        return new self('success', __('filament/emails/composer.notifications.mass_queued.title'), trans_choice('filament/emails/composer.notifications.mass_queued.body', $recipients));
    }

    public static function accountDisconnected(): self
    {
        return new self('warning', __('filament/emails/composer.notifications.draft_account_disconnected.title'), __('filament/emails/composer.notifications.draft_account_disconnected.body'));
    }

    /**
     * @param  'attachment_too_large'|'attachment_empty'|'attachment_type_not_allowed'|'attachment_unavailable'  $reason
     * @param  list<string>  $files
     */
    public static function filesLeftOut(string $reason, array $files): self
    {
        return new self('warning', __("filament/emails/composer.notifications.{$reason}.title"), __("filament/emails/composer.notifications.{$reason}.body", [
            'files' => implode(', ', $files),
            'max' => Number::fileSize(ForwardAttachmentCopyService::MAX_ATTACHMENT_BYTES),
            'total' => Number::fileSize(ForwardAttachmentCopyService::MAX_ATTACHMENTS_TOTAL_BYTES),
        ]));
    }

    public static function notSent(OutboxFull|AttachmentsUnavailable $reason): self
    {
        return $reason instanceof OutboxFull
            ? new self('danger', __('filament/emails/composer.notifications.outbox_full.title'), $reason->getMessage())
            : new self('danger', __('filament/emails/composer.notifications.send_attachment_unavailable.title'), __('filament/emails/composer.notifications.send_attachment_unavailable.body', ['files' => implode(', ', $reason->files)]));
    }
}
