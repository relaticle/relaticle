<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools\Email;

use App\Models\User;
use App\Support\PlainText;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\EmailIntegration\Actions\CheckAgentDraftSend;
use Relaticle\EmailIntegration\Actions\ComposeAgentDraft;
use Relaticle\EmailIntegration\Actions\SendAssistantEmailDraft;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Queries\ComposedEmailsQuery;
use Relaticle\EmailIntegration\Support\EmailForAgent;

final class SendEmailDraftTool extends BaseComposedEmailTool
{
    public function description(): string
    {
        return 'Propose sending one of the user\'s saved drafts exactly as it stands, including changes the user made in Relaticle. Returns a proposal the user approves; nothing is sent until they do.'
            .' The email reaches people outside the workspace, so propose it only when the user asked for it.'
            .' When you also propose rewriting the draft, propose sending it only after the user approved the rewrite.'
            .' Once sent, the draft leaves Drafts. Pass `scheduled_for` to send it later instead of now.';
    }

    protected function actionClass(): string
    {
        return SendAssistantEmailDraft::class;
    }

    protected function entityType(): string
    {
        return ProposalEntity::EmailDraftSend->value;
    }

    protected function idKey(): string
    {
        return 'draft_id';
    }

    protected function composedEmail(User $user, string $id): ?Email
    {
        return resolve(ComposedEmailsQuery::class)->draft($user, $id);
    }

    protected function notFoundError(): string
    {
        return 'No draft of yours has that ID. List emails with status draft to find it.';
    }

    protected function takesSendTime(): bool
    {
        return true;
    }

    protected function refusal(User $user, Email $email, array $record): ?string
    {
        try {
            resolve(CheckAgentDraftSend::class)->execute($user, $email);
        } catch (ValidationException $exception) {
            return Arr::first(Arr::flatten($exception->errors()));
        }

        return null;
    }

    protected function extractRecordData(array $record): array
    {
        $data = parent::extractRecordData($record);
        $draft = $this->composedEmail($this->user(), $data['draft_id']);

        return $draft instanceof Email
            ? [...$data, 'draft_version' => resolve(ComposeAgentDraft::class)->execute($this->user(), $draft)['version']]
            : $data;
    }

    protected function contentRows(Email $email): array
    {
        ['message_html' => $messageHtml, 'reply_to' => $replyTo, 'quoted' => $quoted] = resolve(ComposeAgentDraft::class)->execute($this->user(), $email);
        $reader = resolve(EmailForAgent::class);

        return [
            ['label' => __('In reply to'), 'value' => $replyTo instanceof Email ? (string) $reader->title($replyTo, $this->user()) : ''],
            ['label' => __('Message'), 'value' => $this->shortened(PlainText::paragraphsFromHtml($messageHtml))],
            ['label' => __('Quoted email'), 'value' => $this->shortened($reader->textFromHtml((string) $quoted?->quotedBodyHtml()))],
        ];
    }
}
