<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use App\Models\User;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Queries\PersonByEmailQuery;
use Relaticle\EmailIntegration\Services\EmailTemplateRenderService;
use Relaticle\EmailIntegration\Services\PreferredEmailCopyService;

final readonly class ComposeAgentDraft
{
    public function __construct(
        private EmailTemplateRenderService $renderer,
        private PersonByEmailQuery $people,
        private PreferredEmailCopyService $preferredCopies,
    ) {}

    /** @return array{subject: string, message_html: string, body_html: string, reply_to: ?Email, quoted: ?Email, version: string} */
    public function execute(User $user, Email $draft): array
    {
        $firstRecipient = $draft->participants->firstWhere('role', EmailParticipantRole::TO);
        $person = $this->people->first((string) $firstRecipient?->email_address, (string) $user->current_workspace_id);
        $person?->loadMissing('company');

        $messageHtml = $this->renderer->renderForSending($draft->body?->body_html ?: '<p></p>', $person);
        $original = $this->original($user, $draft);
        $isForward = $draft->creation_source === EmailCreationSource::FORWARD;
        $quotes = $original instanceof Email
            && $user->can('viewBody', $original)
            && ($isForward || $this->everyRecipientWasOn($original, $draft));

        return [
            'subject' => $this->renderer->renderPlainText((string) $draft->subject, $person),
            'message_html' => $messageHtml,
            'body_html' => $quotes ? $original->quotedBelow($messageHtml, $isForward) : $messageHtml,
            'reply_to' => $isForward ? null : $original,
            'quoted' => $quotes ? $original : null,
            'version' => $this->version($draft, $quotes ? $original : null),
        ];
    }

    private function version(Email $draft, ?Email $quoted): string
    {
        return hash('sha256', serialize([
            $draft->connected_account_id,
            $draft->subject,
            $draft->in_reply_to,
            $draft->creation_source->value,
            $draft->body?->body_html,
            $draft->participants->map(fn (EmailParticipant $participant): string => "{$participant->role->value}:{$participant->email_address}")->sort()->values()->all(),
            $draft->attachments->pluck('id')->sort()->values()->all(),
            $quoted?->getKey(),
        ]));
    }

    private function original(User $user, Email $draft): ?Email
    {
        if (blank($draft->in_reply_to)) {
            return null;
        }

        $original = $this->preferredCopies
            ->restrictToVisiblePreferredCopies(
                Email::query()
                    ->with(['body', 'participants'])
                    ->where('workspace_id', $user->current_workspace_id)
                    ->where('rfc_message_id', $draft->in_reply_to)
                    ->whereIn('status', [EmailStatus::SYNCED, EmailStatus::SENT]),
                $user,
            )
            ->first();

        return $original instanceof Email && $user->can('view', $original) ? $original : null;
    }

    private function everyRecipientWasOn(Email $original, Email $draft): bool
    {
        $address = fn (EmailParticipant $participant): string => Str::lower($participant->email_address);

        // A teammate may not see who was in BCC, so a BCC never counts as having been on it.
        $wereOnIt = $original->participants
            ->reject(fn (EmailParticipant $participant): bool => $participant->role === EmailParticipantRole::BCC)
            ->map($address);

        return $draft->participants->map($address)->diff($wereOnIt)->isEmpty();
    }
}
