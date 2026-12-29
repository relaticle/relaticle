<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Models\User;
use App\Models\Workspace;
use App\Services\Companies\CompaniesTable;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\Gate;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Queries\RecordEmailsQuery;

/**
 * The email a React page asks for: one of a company, or one the Inbox names, which may belong to no record.
 * What the member may do with it is the caller's question.
 */
final readonly class EmailFinder
{
    public function __construct(private CompaniesTable $table, private RecordEmailsQuery $recordEmails, private CurrentWorkspace $current) {}

    public function find(User $user, ?string $company, string $id): Email
    {
        Gate::authorize('viewAny', Email::class);

        $email = $company === null ? $this->inWorkspace($id) : $this->recordEmails->find($user, $this->table->company($company), $id);
        abort_unless($email instanceof Email, 404);

        return $email;
    }

    private function inWorkspace(string $id): ?Email
    {
        $workspace = $this->current->get();

        return $workspace instanceof Workspace
            ? Email::query()->forWorkspace($workspace->getKey())->with(['body', 'participants', 'labels', 'attachments', 'from'])->whereKey($id)->first()
            : null;
    }
}
