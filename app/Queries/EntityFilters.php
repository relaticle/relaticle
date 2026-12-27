<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\CreationSource;
use App\Enums\CrmEntity;
use App\Enums\FilterKind;
use App\Models\User;
use App\Queries\Filters\AssignedToMeFilter;
use App\Queries\Filters\CompanyHistoryFilter;
use App\Queries\Filters\CustomAttributeFilter;
use App\Queries\Filters\IsOpenFilter;
use App\Queries\Filters\LogicFilter;
use App\Queries\Filters\NativeFilter;
use App\Queries\Filters\RelationFilter;
use App\Queries\Filters\StaleDaysFilter;
use Illuminate\Support\Str;
use Spatie\QueryBuilder\AllowedFilter;

final readonly class EntityFilters
{
    public const string CUSTOM_ATTRIBUTES_RULE = 'custom_attributes takes an object keyed by custom attribute code, each value an operator object.';

    public function __construct(private User $user, private ?ViewerZone $viewerZone = null) {}

    public static function grammar(CrmEntity $entity): string
    {
        return self::rules().' '.self::names($entity);
    }

    public static function rules(): string
    {
        return implode(' ', [
            'An object of conditions. Keys starting with $ are keywords: operators ('.implode(', ', CustomAttributeFilterSchema::operatorNames()).') and logic ($and and $or take a list of condition objects, $not takes one and also returns records where the inner fields are empty). Other keys are names.',
            self::limits(),
            CustomAttributeFilterSchema::valueRules(),
        ]);
    }

    public static function names(CrmEntity $entity): string
    {
        $definitions = self::definitions($entity);
        $named = static fn (FilterKind ...$kinds): array => array_keys(array_filter(
            $definitions,
            static fn (FilterDefinition $definition): bool => in_array($definition->kind, $kinds, true),
        ));
        $relations = array_map(
            static fn (string $name): string => self::namesItsRecord($name, $definitions[$name]->related) ? $name : "{$name} (a {$definitions[$name]->related?->urlType()})",
            $named(FilterKind::Relation),
        );

        $sentences = ['Native fields: '.implode(', ', $named(FilterKind::Text, FilterKind::DateTime, FilterKind::Enum)).'.'];

        if ($relations !== []) {
            $sentences[] = 'Relations: '.implode(', ', $relations).'. Each takes '.FilterDefinition::RELATION_OPERAND.'.';
        }

        if ($named(FilterKind::Members) !== []) {
            $sentences[] = 'Member relations: '.implode(', ', $named(FilterKind::Members)).'. Each takes '.FilterDefinition::MEMBER_OPERAND.'.';
        }

        foreach ($named(FilterKind::Computed) as $name) {
            $sentences[] = "{$name} takes {$definitions[$name]->operand()}, for example ".CustomAttributeFilterSchema::json([$name => $definitions[$name]->example()]).'.';
        }

        $sentences[] = self::CUSTOM_ATTRIBUTES_RULE;

        return implode(' ', $sentences);
    }

    public static function limits(): string
    {
        return 'A filter holds at most '.FilterTree::MAX_CONDITIONS.' conditions, '.FilterTree::MAX_LOGIC_DEPTH.' levels of $and, $or and $not, and '.FilterTree::MAX_HOPS.' levels of relations. A list holds at most '.CustomAttributeFilterSchema::MAX_LIST_VALUES.' values.';
    }

    /**
     * @return array<string, mixed>
     */
    public static function example(CrmEntity $entity): array
    {
        $definitions = self::definitions($entity);
        $title = $entity->titleColumn();

        return [
            $title => $definitions[$title]->example(),
            '$or' => [
                ['creation_source' => ['$eq' => CreationSource::API->value]],
                ['created_at' => $definitions['created_at']->example()],
            ],
        ];
    }

    /**
     * @return array<string, FilterDefinition>
     */
    public static function definitions(CrmEntity $entity): array
    {
        $common = [
            $entity->titleColumn() => FilterDefinition::text(),
            'created_at' => FilterDefinition::dateTime(),
            'updated_at' => FilterDefinition::dateTime(),
            'creation_source' => FilterDefinition::enum(CreationSource::class, CreationSource::recordSources()),
            'creator' => FilterDefinition::members(),
        ];

        return $common + match ($entity) {
            CrmEntity::Company => [
                'accountOwner' => FilterDefinition::members(),
                'people' => FilterDefinition::relation(CrmEntity::People),
                'opportunities' => FilterDefinition::relation(CrmEntity::Opportunity),
            ],
            CrmEntity::People => [
                'company' => FilterDefinition::relation(CrmEntity::Company),
            ],
            CrmEntity::Opportunity => [
                'company' => FilterDefinition::relation(CrmEntity::Company),
                'contact' => FilterDefinition::relation(CrmEntity::People),
                'tasks' => FilterDefinition::relation(CrmEntity::Task),
                'notes' => FilterDefinition::relation(CrmEntity::Note),
                'is_open' => FilterDefinition::computed(IsOpenFilter::class),
                'stale_days' => FilterDefinition::computed(StaleDaysFilter::class),
            ],
            CrmEntity::Task => [
                'is_open' => FilterDefinition::computed(IsOpenFilter::class),
                'company_history' => FilterDefinition::computed(CompanyHistoryFilter::class),
                'assignees' => FilterDefinition::members(),
                'companies' => FilterDefinition::relation(CrmEntity::Company),
                'people' => FilterDefinition::relation(CrmEntity::People),
                'opportunities' => FilterDefinition::relation(CrmEntity::Opportunity),
                'assigned_to_me' => FilterDefinition::computed(AssignedToMeFilter::class),
            ],
            CrmEntity::Note => [
                'company_history' => FilterDefinition::computed(CompanyHistoryFilter::class),
                'companies' => FilterDefinition::relation(CrmEntity::Company),
                'people' => FilterDefinition::relation(CrmEntity::People),
                'opportunities' => FilterDefinition::relation(CrmEntity::Opportunity),
            ],
        };
    }

    /**
     * @return list<AllowedFilter>
     */
    public function for(CrmEntity $entity): array
    {
        $filters = [];

        foreach (self::definitions($entity) as $name => $definition) {
            $filters[] = TreeAllowedFilter::custom($name, match ($definition->kind) {
                FilterKind::Text, FilterKind::DateTime, FilterKind::Enum => new NativeFilter($definition, $this->viewerZone),
                FilterKind::Members, FilterKind::Relation => new RelationFilter($definition, $this, $this->user),
                FilterKind::Computed => new ($definition->filterClass)($this->user),
            });
        }

        $filters[] = TreeAllowedFilter::custom('custom_attributes', new CustomAttributeFilter($entity->value, $this->user, $this->viewerZone));

        $logic = new LogicFilter($entity, $this, $this->user);

        foreach (LogicFilter::KEYWORDS as $keyword) {
            $filters[] = TreeAllowedFilter::custom($keyword, $logic);
        }

        return $filters;
    }

    private static function namesItsRecord(string $name, ?CrmEntity $related): bool
    {
        return ! $related instanceof CrmEntity || in_array($name, [$related->value, Str::plural($related->value)], true);
    }
}
