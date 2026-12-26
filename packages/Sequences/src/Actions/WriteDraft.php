<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Relaticle\EmailIntegration\Actions\SaveEmailDraftAction;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\Sequences\Data\PreparedStep;
use Relaticle\Sequences\Data\StepFiles;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceMessage;

final readonly class WriteDraft
{
    public function __construct(private SaveEmailDraftAction $save, private RemoveDraft $remove, private CopyStepFiles $files) {}

    // The sender finds the waiting message in their Drafts. It is a copy: what is queued is rendered and checked again.
    public function execute(User $owner, Enrollment $enrollment, SequenceMessage $message, PreparedStep $prepared, string $mailboxId): void
    {
        $this->remove->execute($message);
        $draft = $this->save->execute($owner, [
            'connected_account_id' => $mailboxId, 'subject' => $prepared->subject, 'body_html' => StepFiles::ofRun($enrollment->id)->shown($prepared->body), ...$this->files->execute($owner, $prepared),
            'to' => [(string) $enrollment->address], 'cc' => [], 'bcc' => [], 'source_email_id' => $prepared->replyTo, 'creation_source' => EmailCreationSource::SEQUENCE,
        ]);
        $message->update(['draft_id' => $draft->id]);
    }
}
