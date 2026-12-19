<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Models;

use Database\Factories\EmailAttachmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string|null $storage_path
 * @property string|null $provider_attachment_id Gmail attachment ID (can exceed 255 chars, stored as text)
 * @property bool $is_inline
 */
#[WithoutTimestamps]
#[Fillable([
    'email_id',
    'filename',
    'mime_type',
    'size',
    'storage_path',
    'content_id',
    'is_inline',
    'provider_attachment_id',
])]
final class EmailAttachment extends Model
{
    /**
     * @use HasFactory<EmailAttachmentFactory>
     */
    use HasFactory, HasUlids;

    /**
     * Filesystem disk that holds outbound attachment bytes between compose and send.
     * Shared by the compose FileUpload, SendEmailAction (write) and EmailSendingService (read).
     */
    public static function disk(): string
    {
        return config()->string('email-integration.attachments_disk');
    }

    /**
     * Directory on {@see disk()} for RichEditor inline images. Tenant-scoped so
     * composer HTML cannot name another workspace's files.
     */
    public static function composeImagesDirectory(string $workspaceId): string
    {
        return 'email-attachments/'.$workspaceId;
    }

    protected static function newFactory(): EmailAttachmentFactory
    {
        return EmailAttachmentFactory::new();
    }

    /**
     * @return BelongsTo<Email, $this>
     */
    public function email(): BelongsTo
    {
        return $this->belongsTo(Email::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'is_inline' => 'boolean',
        ];
    }
}
