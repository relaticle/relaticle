<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Admin\Metrics;

use App\Enums\CreationSource;
use App\Enums\SubscriptionType;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Laravel\Cashier\Subscription;
use Propaganistas\LaravelDisposableEmail\DisposableDomains;
use Relaticle\SystemAdmin\Metrics\ActivityDays;
use Relaticle\SystemAdmin\Metrics\Scopes\ExternalWorkspace;
use Relaticle\SystemAdmin\Metrics\Scopes\InternalWorkspace;
use Relaticle\SystemAdmin\Metrics\Scopes\TrialFarmer;

final readonly class GoodUsersQuery
{
    public const int MANY_RECORDS = 10;

    public const int CAME_BACK_AFTER_DAYS = 7;

    /**
     * @return Builder<User>
     */
    public static function make(?CarbonImmutable $signedUpSince = null): Builder
    {
        return self::qualifying()
            ->when($signedUpSince, fn (Builder $query, CarbonImmutable $since): Builder => $query->where('users.created_at', '>=', $since))
            ->select('users.*')
            ->addSelect(['usage.own_records', 'usage.chat_messages', 'usage.chat_days', 'usage.active_days_30', 'usage.last_active', 'usage.sources', 'usage.used_api', 'usage.came_back'])
            ->selectRaw('payers.user_id is not null as pays')
            ->selectSub(DB::table('ai_credit_balances')->selectRaw('sum(credits_used)')->whereIn('workspace_id', DB::table('workspaces')->whereColumn('workspaces.user_id', 'users.id')->select('workspaces.id')), 'credits_used')
            ->selectSub(DB::query()->fromSub(McpConnectors::query()->addSelect('oauth_access_tokens.user_id'), 'mcp')->selectRaw("string_agg(distinct mcp.client, ', ' order by mcp.client)")->whereColumn('mcp.user_id', 'users.id'), 'mcp_clients')
            ->with('currentWorkspace.subscriptions')
            ->orderBy('users.created_at');
    }

    public static function ids(): QueryBuilder
    {
        return self::qualifying()->toBase()->selectRaw('users.id::text');
    }

    /**
     * @return Builder<User>
     */
    private static function qualifying(): Builder
    {
        return User::query()
            ->leftJoinSub(self::usage(), 'usage', 'usage.user_id', '=', DB::raw('users.id::text'))
            ->leftJoinSub(self::payers(), 'payers', 'payers.user_id', '=', 'users.id')
            ->leftJoinSub(self::farmers(), 'farmers', 'farmers.user_id', '=', 'users.id')
            ->whereNotIn('users.id', InternalWorkspace::ownerIds())
            ->whereNotIn('users.id', self::internalMembers())
            ->whereNotIn(DB::raw("split_part(lower(users.email), '@', 2)"), self::disposableDomains())
            ->where(fn (Builder $good): Builder => $good
                ->whereNotNull('payers.user_id')
                ->orWhere(fn (Builder $active): Builder => $active
                    ->whereNull('farmers.user_id')
                    ->where(fn (Builder $signal): Builder => $signal
                        ->where('usage.own_records', '>=', self::MANY_RECORDS)
                        ->orWhere('usage.used_api', true)
                        ->orWhere('usage.came_back', true))));
    }

    private static function usage(): QueryBuilder
    {
        return ActivityDays::from()
            ->join('users as signups', DB::raw('signups.id::text'), '=', 'activity.user_id')
            ->whereIn('activity.workspace_id', Workspace::query()->withGlobalScope(ExternalWorkspace::class, new ExternalWorkspace)->select('workspaces.id'))
            ->groupBy('activity.user_id')
            ->select('activity.user_id')
            ->selectRaw("count(*) filter (where activity.kind = 'record') as own_records")
            ->selectRaw("count(*) filter (where activity.kind = 'message') as chat_messages")
            ->selectRaw("count(distinct activity.day) filter (where activity.kind = 'message') as chat_days")
            ->selectRaw('count(distinct activity.day) filter (where activity.day >= ?) as active_days_30', [now()->subDays(29)->toDateString()])
            ->selectRaw('max(activity.day) as last_active')
            ->selectRaw("string_agg(distinct activity.source, ',') filter (where activity.kind = 'record') as sources")
            ->selectRaw("bool_or(activity.kind = 'record' and activity.source in (?, ?)) as used_api", [CreationSource::API->value, CreationSource::MCP->value])
            ->selectRaw('bool_or(activity.day >= signups.created_at::date + '.self::CAME_BACK_AFTER_DAYS.') as came_back');
    }

    private static function internalMembers(): QueryBuilder
    {
        return DB::table('workspace_user')
            ->whereIn('workspace_id', DB::table('workspaces')->whereIn('user_id', InternalWorkspace::ownerIds())->select('id'))
            ->select('user_id');
    }

    /**
     * @return array<int, string>
     */
    private static function disposableDomains(): array
    {
        $disposable = resolve(DisposableDomains::class);

        return DB::table('users')
            ->selectRaw("distinct split_part(lower(email), '@', 2) as domain")
            ->pluck('domain')
            ->filter(fn (mixed $domain): bool => is_string($domain) && $disposable->isDisposable("user@{$domain}"))
            ->values()
            ->all();
    }

    private static function payers(): QueryBuilder
    {
        $paying = Subscription::query()
            ->active()
            ->where(fn (Builder $paid): Builder => $paid->notOnTrial())
            ->where('type', '!=', SubscriptionType::ManagedPending->value)
            ->select('workspace_id');

        return DB::table('workspaces')
            ->whereIn('id', $paying)
            ->select('user_id')
            ->union(DB::table('workspace_user')->whereIn('workspace_id', $paying)->select('user_id'));
    }

    private static function farmers(): QueryBuilder
    {
        return Workspace::query()
            ->withGlobalScope(TrialFarmer::class, new TrialFarmer)
            ->toBase()
            ->distinct()
            ->select('workspaces.user_id');
    }
}
