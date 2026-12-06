<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Email;

use App\Enums\EmailGrant;
use App\Mcp\Tools\Concerns\ChecksTokenAbility;
use App\Mcp\Tools\Concerns\HasExplicitToolAnnotations;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Relaticle\EmailIntegration\Actions\PrepareAgentEmailDraft;
use Relaticle\EmailIntegration\Actions\SaveAgentEmailDraft;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Exceptions\EmptyDraft;
use Relaticle\EmailIntegration\Models\Email;

#[Title('Create Email Draft')]
#[Description('Save an email draft in one of the current user\'s mailboxes. Nothing is sent: the user reviews and sends it from Drafts in Relaticle. Write `body` as plain text or markdown. The mailbox signature is added unless `include_signature` is false.')]
final class CreateEmailDraftTool extends Tool
{
    use ChecksTokenAbility;
    use HasExplicitToolAnnotations;

    public function shouldRegister(): bool
    {
        return $this->holdsAnyEmailGrant(EmailGrant::Draft);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'connected_account_id' => $schema->string()->description('The mailbox to draft in, from the list email accounts tool.')->required(),
            'to' => $schema->array()->items($schema->string())->description('Recipient email addresses.'),
            'cc' => $schema->array()->items($schema->string())->description('CC email addresses.'),
            'bcc' => $schema->array()->items($schema->string())->description('BCC email addresses.'),
            'subject' => $schema->string()->description('Subject line, up to '.Email::SUBJECT_MAX_LENGTH.' characters.'),
            'body' => $schema->string()->description('The message as plain text or markdown. Raw HTML is escaped.'),
            'include_signature' => $schema->boolean()->description('Add the mailbox default signature.')->default(true),
            'in_reply_to_email_id' => $schema->string()->description('ID of the email this draft replies to.'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->required(),
            'status' => $schema->string()->required(),
            'mailbox' => $schema->string()->required(),
        ];
    }

    public function handle(Request $request, SaveAgentEmailDraft $saveDraft): Response|ResponseFactory
    {
        if (($denied = $this->denyIfTokenLacks(EmailGrant::Draft)) instanceof Response) {
            return $denied;
        }

        /** @var User $user */
        $user = auth()->user();

        /** @var array{connected_account_id: string, to?: list<string>, cc?: list<string>, bcc?: list<string>, subject?: ?string, body?: ?string, include_signature?: bool, in_reply_to_email_id?: string} $validated */
        $validated = $request->validate(PrepareAgentEmailDraft::RULES);

        try {
            $draft = $saveDraft->execute($user, $validated, EmailCreationSource::MCP);
        } catch (EmptyDraft $exception) {
            return Response::error($exception->getMessage());
        }

        return Response::structured([
            'id' => (string) $draft->getKey(),
            'status' => $draft->status->value,
            'mailbox' => (string) $draft->connectedAccount->email_address,
        ]);
    }

    protected function destructiveHint(): bool
    {
        return false;
    }
}
