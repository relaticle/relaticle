<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Admin\Metrics;

use App\Enums\CreationSource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Relaticle\Cloud\Admin\Enums\UserPlan;

final readonly class GoodUserFacts
{
    public const string SIGNED_UP = 'signed_up';

    public const string LAST_USED = 'last_active';

    public const string DAYS_USED = 'days_used';

    public const string PLAN = 'plan';

    public const string USES_VIA = 'uses_via';

    public const string BUILT = 'built';

    public const string TEAMMATES = 'teammates';

    public const array CODES = [self::SIGNED_UP, self::LAST_USED, self::DAYS_USED, self::PLAN, self::USES_VIA, self::BUILT, self::TEAMMATES];

    private const array CHANNELS = [
        'App' => [CreationSource::WEB->value],
        'Rela' => [CreationSource::CHAT->value],
        'Import' => [CreationSource::IMPORT->value],
        'API' => [CreationSource::API->value],
        'MCP' => [CreationSource::MCP->value],
    ];

    private const array ENTITIES = ['Companies' => 'company', 'People' => 'people', 'Opportunities' => 'opportunity', 'Tasks' => 'task', 'Notes' => 'note'];

    /** @return array<string, list<string>> */
    public static function options(): array
    {
        return [
            self::PLAN => array_map(fn (UserPlan $plan): string => $plan->getLabel(), UserPlan::cases()),
            self::USES_VIA => array_keys(self::CHANNELS),
            self::BUILT => array_keys(self::ENTITIES),
        ];
    }

    /**
     * @param  Collection<int, User>  $accounts
     * @return array<string, mixed>
     */
    public static function of(Collection $accounts): array
    {
        $days = $accounts->flatMap(fn (User $account): array => self::list($account, 'use_days'))->unique();

        return [
            self::SIGNED_UP => $accounts->map(fn (User $account): ?string => $account->created_at?->toDateString())->filter()->min(),
            self::LAST_USED => $accounts->map(self::lastUsed(...))->filter()->max(),
            self::DAYS_USED => $days->count(),
            self::PLAN => $accounts->map(UserPlan::of(...))->sortBy(fn (UserPlan $plan): int => $plan->rank())->first()?->getLabel(),
            self::USES_VIA => array_values(array_filter(array_keys(self::CHANNELS), fn (string $channel): bool => $accounts->contains(fn (User $account): bool => in_array($channel, self::channels($account), true)))),
            self::BUILT => array_keys(array_filter(self::ENTITIES, fn (string $entity): bool => $accounts->contains(fn (User $account): bool => in_array($entity, self::list($account, 'entities'), true)))),
            self::TEAMMATES => (int) $accounts->max(fn (User $account): int => (int) $account->getAttribute('teammates')),
        ];
    }

    private static function lastUsed(User $account): ?string
    {
        return collect([
            ...self::list($account, 'use_days'),
            $account->last_login_at?->toDateString(),
            self::date($account->getAttribute('api_token_used_at')),
        ])->filter()->max();
    }

    /**
     * @return list<string>
     */
    private static function channels(User $account): array
    {
        $sources = self::list($account, 'sources');
        $channels = array_keys(array_filter(self::CHANNELS, fn (array $values): bool => array_intersect($values, $sources) !== []));

        return array_values(array_unique([
            ...$channels,
            ...((int) $account->getAttribute('chat_messages') > 0 ? ['Rela'] : []),
            ...($account->getAttribute('api_token_used_at') !== null ? ['API'] : []),
            ...((bool) $account->getAttribute('has_mcp_token') ? ['MCP'] : []),
        ]));
    }

    /**
     * @return list<string>
     */
    private static function list(User $account, string $column): array
    {
        return array_values(array_filter(explode(',', (string) $account->getAttribute($column))));
    }

    private static function date(mixed $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse((string) $value)->toDateString();
    }
}
