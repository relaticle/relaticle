<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Actions;

use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

final readonly class ClaimTrialCredits
{
    public function execute(Workspace $workspace): void
    {
        DB::table('trial_credit_grants')->insertOrIgnore([
            'user_id' => $workspace->user_id,
            'workspace_id' => $workspace->getKey(),
        ]);
    }
}
