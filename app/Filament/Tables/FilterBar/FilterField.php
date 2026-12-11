<?php

declare(strict_types=1);

namespace App\Filament\Tables\FilterBar;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Enums\FilterCondition;
use App\Enums\FilterFieldKind;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Queries\Crm\LinkOptionsQuery;
use App\Support\CustomAttributes\CustomAttributeOptionMap;

final readonly class FilterField
{
    /**
     * @param  list<array{id: string, label: string, color: ?string}>  $options
     * @param  list<string>  $operators
     */
    public function __construct(
        public string $key,
        public CrmEntity $entity,
        public string $label,
        public string $icon,
        public FilterFieldKind $kind,
        public ?CrmEntity $related = null,
        public array $options = [],
        public array $operators = [],
        public ?CustomAttributeType $type = null,
        public ?CustomAttribute $definition = null,
    ) {}

    public function labelled(string $label): self
    {
        return new self($this->key, $this->entity, $label, $this->icon, $this->kind, $this->related, $this->options, $this->operators, $this->type, $this->definition);
    }

    public function picksFromOptions(): bool
    {
        return $this->definition instanceof CustomAttribute
            ? (new CustomAttributeOptionMap)->translates($this->definition)
            : $this->kind === FilterFieldKind::Choice && $this->options !== [];
    }

    /** @return list<FilterCondition> */
    public function conditions(): array
    {
        return array_values(array_filter(
            $this->kind->conditions(),
            fn (FilterCondition $condition): bool => array_diff($condition->operators($this->kind), $this->operators) === [],
        ));
    }

    /** @return list<array{id: string, label: string, image: ?string, icon: ?string, circular: bool}> */
    public function searchedOptions(User $user, string $search): array
    {
        if (! $this->kind->holdsRecordIds()) {
            return [];
        }

        if ($this->kind !== FilterFieldKind::Member && ! $this->related instanceof CrmEntity) {
            return [];
        }

        return resolve(LinkOptionsQuery::class)->search($user, $this->related, $search);
    }

    /** @return list<array{id: string, label: string, color: ?string, image?: ?string, icon?: ?string, circular?: bool}> */
    public function offeredOptions(User $user): array
    {
        return match ($this->kind) {
            FilterFieldKind::Choice => $this->options,
            FilterFieldKind::MultiChoice => $this->type === CustomAttributeType::TAGS_INPUT ? FilterFieldCatalog::offeredTagOptions($this) : $this->options,
            FilterFieldKind::Member => [[...FilterRuleDisplay::viewer($user)->toArray(), 'color' => null]],
            FilterFieldKind::Text, FilterFieldKind::Number, FilterFieldKind::Date, FilterFieldKind::Checkbox,
            FilterFieldKind::MultiText, FilterFieldKind::Relation, FilterFieldKind::Record, FilterFieldKind::Inactivity => [],
        };
    }
}
