<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools\Email;

use App\Enums\WorkspaceCapability;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Number;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Tools\BaseWriteCreateTool;
use Relaticle\Chat\Tools\Concerns\ReadsSendTime;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Support\EmailForAgent;

abstract class BaseComposedEmailTool extends BaseWriteCreateTool
{
    use ReadsSendTime;

    abstract protected function idKey(): string;

    abstract protected function composedEmail(User $user, string $id): ?Email;

    abstract protected function notFoundError(): string;

    protected function takesSendTime(): bool
    {
        return false;
    }

    /** @param  array<string, mixed>  $record */
    protected function refusal(User $user, Email $email, array $record): ?string
    {
        return null;
    }

    protected function nameAttribute(): string
    {
        return $this->idKey();
    }

    protected function ownedForeignKeys(): array
    {
        return [];
    }

    protected function requiredCapability(): ?WorkspaceCapability
    {
        return WorkspaceCapability::EmailAgentSend;
    }

    public function schema(JsonSchema $schema): array
    {
        $properties = parent::schema($schema);

        $properties['records']->description('The email to act on. Pass exactly one item and make one call per email: each gets its own approval.');

        return $properties;
    }

    public function handle(Request $request): string
    {
        $records = $request['records'] ?? null;

        if (is_array($records) && count($records) > 1) {
            return (string) json_encode(['error' => 'Pass exactly one email per call. Make one call per email: each gets its own approval. Nothing was proposed.'], JSON_UNESCAPED_SLASHES);
        }

        return parent::handle($request);
    }

    protected function entitySchema(JsonSchema $schema): array
    {
        $properties = [
            $this->idKey() => $schema->string()->description('The ID, as listed by the list emails tool or returned when the email was proposed.')->required(),
        ];

        if ($this->takesSendTime()) {
            $properties['scheduled_for'] = $schema->string()->description($this->sendTimeDescription());
        }

        return $properties;
    }

    protected function validateRecord(array $record, User $user): ?string
    {
        if ($this->takesSendTime() && ($error = $this->sendTimeError($record['scheduled_for'] ?? null, $user)) !== null) {
            return $error;
        }

        $email = $this->recordEmail($record);

        return $email instanceof Email ? $this->refusal($user, $email, $record) : $this->notFoundError();
    }

    protected function extractRecordData(array $record): array
    {
        $data = [
            $this->idKey() => (string) $record[$this->idKey()],
            'subject' => $this->subjectOf($this->recordEmail($record)),
        ];

        $sendAt = $this->takesSendTime() ? $this->sendTime($record['scheduled_for'] ?? null, $this->user()) : null;

        if ($sendAt !== null) {
            $data['scheduled_for'] = $sendAt;
        }

        return $data;
    }

    protected function buildRecordDisplay(array $record): array
    {
        $email = $this->recordEmail($record);
        $data = $this->extractRecordData($record);
        $entity = $this->proposalEntity();

        $rows = [['label' => __('Subject'), 'value' => $data['subject']]];

        if ($email instanceof Email) {
            $rows[] = ['label' => __('From'), 'value' => (string) $email->connectedAccount?->email_address];

            foreach (['To' => EmailParticipantRole::TO, 'CC' => EmailParticipantRole::CC, 'BCC' => EmailParticipantRole::BCC] as $label => $role) {
                $rows[] = ['label' => __($label), 'value' => $this->recipients($email, $role)];
            }

            $rows[] = ['label' => __('Attachments'), 'value' => $email->downloadAttachments()->pluck('filename')->implode(', ')];
        }

        if ($email?->status === EmailStatus::QUEUED && $email->scheduled_for !== null) {
            $rows[] = ['label' => __('Scheduled for'), 'value' => $this->sendTimeLabel($email->scheduled_for->toIso8601String(), $this->user())];
        }

        if (isset($data['scheduled_for'])) {
            $rows[] = ['label' => __('Send at'), 'value' => $this->sendTimeLabel($data['scheduled_for'], $this->user())];
        }

        if ($email instanceof Email) {
            array_push($rows, ...$this->contentRows($email));
        }

        return [
            'title' => $entity->createTitle(),
            'summary' => $entity->action(PendingActionOperation::Create).": {$data['subject']}",
            'fields' => array_values(array_filter($rows, fn (array $row): bool => $row['value'] !== '')),
        ];
    }

    /** @return list<array{label: string, value: string}> */
    protected function contentRows(Email $email): array
    {
        return [['label' => __('Message'), 'value' => $this->shortened((string) $email->body?->body_text)]];
    }

    protected function shortened(string $text): string
    {
        $hidden = mb_strlen($text) - EmailForAgent::BODY_LIMIT;

        return $hidden > 0
            ? mb_substr($text, 0, EmailForAgent::BODY_LIMIT)."\n\n".__('(:count more characters)', ['count' => Number::format($hidden)])
            : $text;
    }

    /** @param  array<string, mixed>  $record */
    private function recordEmail(array $record): ?Email
    {
        $id = $record[$this->idKey()] ?? null;

        return is_string($id) && $id !== '' ? $this->composedEmail($this->user(), $id) : null;
    }

    private function subjectOf(?Email $email): string
    {
        return filled($email?->subject) ? (string) $email->subject : '(no subject)';
    }

    private function recipients(Email $email, EmailParticipantRole $role): string
    {
        return $email->participants
            ->filter(fn (EmailParticipant $participant): bool => $participant->role === $role)
            ->pluck('email_address')
            ->implode(', ');
    }

    protected function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
