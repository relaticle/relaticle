<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Data;

use Relaticle\EmailIntegration\Models\EmailAttachment;

/**
 * Files on the attachment disk that belong to one email that is saved or sent, and the ones that could not be read.
 */
final readonly class ComposerAttachments
{
    /**
     * @param  list<string>  $paths
     * @param  array<string, string>  $names
     * @param  array<string, array{is_inline: bool, content_id: ?string}>  $attributes
     * @param  list<EmailAttachment>  $unavailable
     */
    public function __construct(public array $paths = [], public array $names = [], public array $attributes = [], public array $unavailable = []) {}

    public function plus(self $more): self
    {
        return new self(
            [...$this->paths, ...$more->paths],
            [...$this->names, ...$more->names],
            [...$this->attributes, ...$more->attributes],
            [...$this->unavailable, ...$more->unavailable],
        );
    }

    /**
     * @return list<string>
     */
    public function unavailableNames(): array
    {
        return array_map(static fn (EmailAttachment $attachment): string => (string) $attachment->filename, $this->unavailable);
    }

    /**
     * @return array{attachments: list<string>, attachment_file_names: array<string, string>, attachment_attributes: array<string, array{is_inline: bool, content_id: ?string}>}
     */
    public function payload(): array
    {
        return ['attachments' => $this->paths, 'attachment_file_names' => $this->names, 'attachment_attributes' => $this->attributes];
    }
}
