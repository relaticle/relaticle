<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Queries;

use App\Domain\Records\Queries\RecordsQuery;
use App\Enums\CrmEntity;
use App\Models\User;
use App\Models\Workspace;
use Relaticle\EmailIntegration\Models\Email;

/**
 * The email a reader opens: one of a record, or one the Inbox names, which may belong to no record.
 * What the member may do with it is the caller's question.
 */
final readonly class OpenedEmailQuery
{
    public function __construct(private RecordsQuery $records, private RecordEmailsQuery $recordEmails) {}

    public function find(User $user, Workspace $workspace, ?CrmEntity $entity, ?string $record, string $id): Email
    {
        abort_unless($user->can('viewAny', Email::class), 403);

        $email = $entity instanceof CrmEntity && $record !== null
            ? $this->recordEmails->find($user, $this->records->find($workspace, $entity, $record), $id)
            : Email::query()->forWorkspace($workspace->getKey())->with(['body', 'participants', 'labels', 'attachments', 'from'])->whereKey($id)->first();
        abort_unless($email instanceof Email, 404);

        return $email;
    }
}
