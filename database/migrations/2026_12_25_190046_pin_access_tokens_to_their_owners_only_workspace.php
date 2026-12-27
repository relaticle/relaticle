<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('personal_access_tokens')
            ->select(['id', 'tokenable_id'])
            ->whereNull('workspace_id')
            ->whereIn('tokenable_type', ['user', User::class])
            ->eachById(function (stdClass $token): void {
                $workspaceIds = DB::table('workspaces')
                    ->select('id')
                    ->where('user_id', $token->tokenable_id)
                    ->union(DB::table('workspace_user')->select('workspace_id')->where('user_id', $token->tokenable_id))
                    ->pluck('id');

                // With several workspaces any pick is a guess, so the token stays without one and the API refuses it.
                if ($workspaceIds->count() !== 1) {
                    return;
                }

                DB::table('personal_access_tokens')
                    ->where('id', $token->id)
                    ->update(['workspace_id' => $workspaceIds->first(), 'updated_at' => now()]);
            });
    }
};
