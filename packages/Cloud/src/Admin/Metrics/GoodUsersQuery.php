<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Admin\Metrics;

use App\Enums\CreationSource;
use App\Enums\CustomAttributes\PeopleField;
use App\Enums\StripeSubscriptionStatus;
use App\Enums\SubscriptionType;
use App\Models\CustomAttributeValue;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Laravel\Cashier\Subscription;
use Propaganistas\LaravelDisposableEmail\DisposableDomains;
use Relaticle\Cloud\Billing\SubscriptionPayment;
use Relaticle\SystemAdmin\Metrics\ActivityDays;
use Relaticle\SystemAdmin\Metrics\Scopes\ExternalWorkspace;
use Relaticle\SystemAdmin\Metrics\Scopes\InternalWorkspace;
use Relaticle\SystemAdmin\Metrics\Scopes\TrialFarmer;

final readonly class GoodUsersQuery
{
    public const int MANY_RECORDS = 10;

    public const int CAME_BACK_AFTER_DAYS = 7;

    private const array EDIT_EVENTS = ['updated', 'deleted', 'custom_attribute_changes'];

    /**
     * @return Builder<User>
     */
    public static function make(Workspace $hq, CarbonImmutable $signedUpSince): Builder
    {
        return self::qualifying($hq)
            ->where('users.created_at', '>=', $signedUpSince)
            ->select('users.*')
            ->addSelect(['usage.own_records', 'usage.chat_messages', 'usage.sources', 'usage.entities'])
            ->selectRaw('payers.user_id is not null as pays')
            ->selectSub(DB::query()->fromSub(self::useDays(), 'used')->selectRaw("string_agg(distinct used.day::text, ',')")->whereRaw('used.user_id = users.id::text'), 'use_days')
            ->selectSub(DB::table('personal_access_tokens')->selectRaw('max(last_used_at)')->where('tokenable_type', (new User)->getMorphClass())->whereColumn('tokenable_id', 'users.id'), 'api_token_used_at')
            ->selectSub(DB::table('oauth_access_tokens')->selectRaw('count(*) > 0')->whereColumn('oauth_access_tokens.user_id', 'users.id'), 'has_mcp_token')
            ->selectSub(self::teammates(), 'teammates')
            ->with('currentWorkspace.subscriptions')
            ->orderBy('users.created_at');
    }

    /**
     * @return Builder<User>
     */
    private static function qualifying(Workspace $hq): Builder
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
                ->orWhereIn('users.email', self::syncedEmails($hq))
                ->orWhere(fn (Builder $active): Builder => $active
                    ->whereNull('farmers.user_id')
                    ->where(fn (Builder $signal): Builder => $signal
                        ->where('usage.own_records', '>=', self::MANY_RECORDS)
                        ->orWhere('usage.used_api', true)
                        ->orWhere('usage.came_back', true))));
    }

    private static function syncedEmails(Workspace $hq): QueryBuilder
    {
        $synced = $hq->people()->whereHas('customAttributeValues', fn (Builder $value): Builder => $value
            ->whereRelation('customAttribute', 'code', GoodUserFacts::SIGNED_UP)
            ->whereNotNull('date_value'))->select('people.id');

        return CustomAttributeValue::query()->withoutGlobalScopes()
            ->where('tenant_id', $hq->getKey())
            ->where('entity_type', (new People)->getMorphClass())
            ->whereRelation('customAttribute', 'code', PeopleField::EMAILS->value)
            ->whereIn('entity_id', $synced)
            ->selectRaw('lower('.CustomAttributeValue::LIST_ELEMENTS.')')->toBase();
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
            ->selectRaw("string_agg(distinct activity.source, ',') filter (where activity.kind = 'record') as sources")
            ->selectRaw("string_agg(distinct activity.entity, ',') filter (where activity.kind = 'record') as entities")
            ->selectRaw("bool_or(activity.kind = 'record' and activity.source in (?, ?)) as used_api", [CreationSource::API->value, CreationSource::MCP->value])
            ->selectRaw('bool_or(activity.day >= signups.created_at::date + '.self::CAME_BACK_AFTER_DAYS.') as came_back');
    }

    private static function useDays(): QueryBuilder
    {
        $external = Workspace::query()->withGlobalScope(ExternalWorkspace::class, new ExternalWorkspace)->select('workspaces.id');

        return ActivityDays::from()
            ->whereIn('activity.workspace_id', $external)
            ->select('activity.user_id', 'activity.day')
            ->unionAll(DB::table('activity_log')
                ->where('causer_type', (new User)->getMorphClass())
                ->whereIn('event', self::EDIT_EVENTS)
                ->whereIn('workspace_id', $external)
                ->selectRaw('causer_id::text as user_id, created_at::date as day'))
            ->unionAll(DB::table('oauth_access_tokens')
                ->whereIn('workspace_id', $external)
                ->selectRaw('user_id::text as user_id, created_at::date as day'));
    }

    private static function teammates(): QueryBuilder
    {
        $workspaces = DB::table('workspaces')->whereColumn('workspaces.user_id', 'users.id')->select('workspaces.id')
            ->union(DB::table('workspace_user')->whereColumn('workspace_user.user_id', 'users.id')->select('workspace_user.workspace_id'));

        $people = DB::table('workspaces as owned')->whereIn('owned.id', $workspaces)->select('owned.user_id')
            ->union(DB::table('workspace_user as members')->whereIn('members.workspace_id', $workspaces)->select('members.user_id'));

        return DB::query()->fromSub($people, 'people')->selectRaw('count(*)')->whereColumn('people.user_id', '!=', 'users.id');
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
            ->where('stripe_status', StripeSubscriptionStatus::Active->value)
            ->whereIn('stripe_id', resolve(SubscriptionPayment::class)->paidIds())
            ->where(fn (Builder $paid): Builder => $paid->notOnTrial())
            ->whereIn('type', [SubscriptionType::Default->value, SubscriptionType::Managed->value])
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
