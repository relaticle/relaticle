<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use App\Models\User;
use Relaticle\EmailIntegration\Enums\EmailBlocklistType;
use Relaticle\EmailIntegration\Models\EmailBlocklist;

final readonly class UpdateMailboxBlocklistEntry
{
    public function execute(User $actor, EmailBlocklist $entry, bool $withSubdomains): void
    {
        abort_unless($entry->user_id === $actor->getKey(), 403);

        if ($entry->type === EmailBlocklistType::DOMAIN) {
            $entry->update(['include_subdomains' => $withSubdomains]);
        }
    }
}
