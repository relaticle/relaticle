<?php

declare(strict_types=1);

namespace App\Domain\Account\Queries;

use App\Models\User;
use App\Models\Workspace;
use App\Queries\Tokens\LiveAgentCredentialsQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;

/**
 * The OAuth clients (Claude, ChatGPT, any MCP client) a member has let in.
 */
final readonly class ConnectedAppsQuery
{
    public function __construct(private LiveAgentCredentialsQuery $credentials) {}

    /**
     * @return Builder<Client>
     */
    public function of(User $user): Builder
    {
        $userId = (string) $user->getKey();

        return Passport::client()->newQuery()
            ->whereIn('id', $this->credentials->oauthClientIds($userId))
            ->addSelect(['bound_workspace' => Workspace::query()
                ->select('name')
                ->where('id', DB::table('oauth_access_tokens')
                    ->select('workspace_id')
                    ->whereColumn('client_id', 'oauth_clients.id')
                    ->where('user_id', $userId)
                    ->where('revoked', false)
                    ->latest('created_at')
                    ->limit(1)),
            ])
            ->withCount([
                'tokens as active_tokens_count' => fn (Builder $query): Builder => $query->whereIn('id', $this->credentials->accessTokenIds($userId)),
            ]);
    }
}
