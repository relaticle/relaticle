<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Relaticle\EmailIntegration\Data\NewAddresses;
use Relaticle\EmailIntegration\Enums\EmailBlocklistType;
use Relaticle\EmailIntegration\Enums\EmailVisibilityEnforcement;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;

/**
 * Protects addresses and domains everywhere in the workspace. An entry the workspace already has keeps its level,
 * its date and the member who added it.
 */
final readonly class AddWorkspaceEmailVisibilityEntries
{
    public function execute(Workspace $workspace, User $actor, NewAddresses $new): void
    {
        abort_unless($actor->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::EmailManage), 403);

        DB::transaction(function () use ($workspace, $actor, $new): void {
            foreach ($new->rows() as ['type' => $type, 'value' => $value]) {
                WorkspaceEmailBlocklist::query()->firstOrCreate(['workspace_id' => $workspace->getKey(), 'type' => $type, 'value' => $value], [
                    'enforcement_level' => EmailVisibilityEnforcement::Protected,
                    'include_subdomains' => $type === EmailBlocklistType::DOMAIN && $new->withSubdomains,
                    'created_by' => $actor->getKey(),
                ]);
            }
        });
    }
}
