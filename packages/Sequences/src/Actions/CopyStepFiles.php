<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\EmailIntegration\Services\ForwardAttachmentCopyService;
use Relaticle\Sequences\Data\AutomationHold;
use Relaticle\Sequences\Data\PreparedStep;
use Relaticle\Sequences\Exceptions\ExecutionRefused;

final readonly class CopyStepFiles
{
    public function __construct(private ForwardAttachmentCopyService $files) {}

    // An email owns its files and deletes them with itself, so each one gets copies and the step keeps its own.
    /** @return array{attachments: list<string>, attachment_file_names: array<string, string>} */
    public function execute(User $owner, PreparedStep $prepared): array
    {
        [$paths, $names, , $gone] = $this->files->copyRecords($owner, array_map(
            static fn (array $file): EmailAttachment => new EmailAttachment(['filename' => $file['name'], 'storage_path' => $file['path'], 'is_inline' => false]),
            $prepared->attachments,
        ));
        if ($gone !== []) {
            $this->files->deleteCopiedFiles($paths);

            throw new ExecutionRefused(AutomationHold::FILES);
        }

        return ['attachments' => $paths, 'attachment_file_names' => $names];
    }
}
