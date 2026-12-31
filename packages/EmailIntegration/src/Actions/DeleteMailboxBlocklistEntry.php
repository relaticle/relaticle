<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use App\Models\User;
use Relaticle\EmailIntegration\Models\EmailBlocklist;

final readonly class DeleteMailboxBlocklistEntry
{
    public function execute(User $actor, EmailBlocklist $entry): void
    {
        abort_unless($entry->user_id === $actor->getKey(), 403);

        $entry->delete();
    }
}
