<?php

declare(strict_types=1);

namespace App\Domain\Account\Queries;

use App\Domain\Account\Data\BrowserSession;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Laravel\Jetstream\Agent;
use stdClass;

/**
 * The browsers a member is signed in with. Only the database driver can list them.
 */
final readonly class BrowserSessionsQuery
{
    /**
     * @return Collection<int, BrowserSession>
     */
    public function of(User $user, string $currentSessionId): Collection
    {
        if (config('session.driver') !== 'database') {
            return collect();
        }

        return DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', $user->getAuthIdentifier())
            ->latest('last_activity')
            ->get()
            ->map(static function (stdClass $session) use ($currentSessionId): BrowserSession {
                $agent = new Agent;
                $agent->setUserAgent($session->user_agent ?? '');

                return new BrowserSession(
                    platform: $agent->platform() ?: null,
                    browser: $agent->browser() ?: null,
                    isDesktop: $agent->isDesktop(),
                    ipAddress: $session->ip_address,
                    isCurrent: $session->id === $currentSessionId,
                    lastActiveAt: Date::createFromTimestamp($session->last_activity),
                );
            });
    }
}
