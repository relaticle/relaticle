<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Models\User;
use Relaticle\EmailIntegration\Data\ComposerDraft;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Queries\VisibleEmailsQuery;

/**
 * The message a draft answers or forwards.
 */
final readonly class ComposerSource
{
    public function __construct(private VisibleEmailsQuery $emails, private PreferredEmailCopyService $copies) {}

    public function find(User $user, ?string $emailId): ?Email
    {
        return $this->emails->replyableEmail($user, (string) $user->current_workspace_id, $emailId, ['participants', 'shares', 'body', 'attachments']);
    }

    public function readable(User $user, ComposerDraft $draft): ?Email
    {
        $source = $draft->replyMode === null ? null : $this->find($user, $draft->sourceEmailId);

        return $source instanceof Email && $user->can('viewBody', $source) ? $source : null;
    }

    /**
     * A saved draft only knows the message id of what it answers, and several mailboxes can hold a copy of that message.
     */
    public function ofSavedDraft(User $user, Email $saved): ?Email
    {
        if (blank($saved->in_reply_to)) {
            return null;
        }

        $source = $this->copies->restrictToVisiblePreferredCopies(
            Email::query()
                ->with(['body', 'participants', 'from', 'shares'])
                ->where('workspace_id', $user->current_workspace_id)
                ->where('rfc_message_id', $saved->in_reply_to),
            $user,
        )->first();

        return $source instanceof Email && $user->can('view', $source) ? $source : null;
    }
}
