<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Domain\Records\Queries\RecordsQuery;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Web\Inbox\Presenters\Inbox;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Support\Facades\Gate;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Queries\RecordEmailsQuery;

/**
 * The email a React page asks for: one of a record, or one the Inbox names, which may belong to no record.
 * What the member may do with it is the caller's question.
 */
final readonly class EmailFinder
{
    public function __construct(private RecordsQuery $records, private RecordEmailsQuery $recordEmails, private CurrentWorkspace $current) {}

    public function find(User $user, ?RecordPage $records, ?string $record, string $id): Email
    {
        Gate::authorize('viewAny', Email::class);

        $workspace = $this->current->get();
        abort_unless($workspace instanceof Workspace, 404);

        $email = $records instanceof RecordPage && $record !== null
            ? $this->recordEmails->find($user, $this->records->find($workspace, $records->entity(), $record), $id)
            : Email::query()->forWorkspace($workspace->getKey())->with(['body', 'participants', 'labels', 'attachments', 'from'])->whereKey($id)->first();
        abort_unless($email instanceof Email, 404);

        return $email;
    }
}
