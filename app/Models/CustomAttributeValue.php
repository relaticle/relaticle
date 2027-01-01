<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\WorkspaceScope;
use App\Observers\CustomAttributeValueObserver;
use App\Support\LikePattern;
use Database\Factories\CustomAttributeValueFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttributeValue as BaseCustomAttributeValue;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;

#[ObservedBy(CustomAttributeValueObserver::class)]
#[ScopedBy([TenantScope::class])]
final class CustomAttributeValue extends BaseCustomAttributeValue
{
    public const string LIST_ELEMENTS = "jsonb_array_elements_text(case when jsonb_typeof(json_value::jsonb) = 'array' then json_value::jsonb else '[]'::jsonb end)";

    /** @use HasFactory<CustomAttributeValueFactory> */
    use HasFactory;

    use HasUlids;

    public function ownRecord(): ?Model
    {
        // The value names its own record, so the workspace scope must not hide it where none is bound.
        if (! $this->relationLoaded('entity') || ! $this->getRelation('entity') instanceof Model) {
            $this->setRelation('entity', $this->entity()->withoutGlobalScope(WorkspaceScope::class)->getResults());
        }

        $record = $this->getRelation('entity');

        return $record instanceof Model ? $record : null;
    }

    /** @param array<string, mixed> $options */
    public function save(array $options = []): bool
    {
        if ($this->exists && ! $this->isDirty()) {
            return parent::save($options);
        }

        return $this->getConnection()->transaction(function () use ($options): bool {
            $entity = $this->ownRecord();

            if ($entity instanceof HasCustomAttributes) {
                $entity->lockForCustomAttributeWrite();
            }

            return parent::save($options);
        });
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function holdingAValue(Builder $query, CustomAttribute $field): void
    {
        $column = $field->getValueColumn();

        $query->where('custom_attribute_id', $field->getKey())->whereNotNull($column);

        if ($column === 'json_value') {
            $query->whereRaw("json_value::text not in ('[]', 'null')");
        }

        if (in_array($column, ['string_value', 'text_value'], true)) {
            $query->where($column, '!=', '');
        }
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function holdingOption(Builder $query, CustomAttribute $field, string $optionId): void
    {
        $query->where('custom_attribute_id', $field->getKey());

        $column = $field->getValueColumn();

        if ($column === 'json_value') {
            $query->whereJsonContains($column, $optionId);

            return;
        }

        $query->where($column, $optionId);
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function holdingOptionOnLiveRecord(Builder $query, CustomAttribute $field, string $optionId): void
    {
        $query->holdingOption($field, $optionId)
            ->whereHasMorph('entity', [$field->entity_type], fn (Builder $entity): Builder => $entity->withoutGlobalScope(WorkspaceScope::class));
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function containingText(Builder $query, CustomAttribute $field, string $search): void
    {
        $query->where('custom_attribute_id', $field->getKey());

        $pattern = '%'.LikePattern::escape($search).'%';
        $column = $field->getValueColumn();

        if ($column === 'json_value') {
            $query->holdingListElementLike($pattern, $search);

            return;
        }

        $query->where($column, 'ilike', $pattern);
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function holdingListElementLike(Builder $query, string $pattern, string $text): void
    {
        // The trigram index answers only this expression, and a pattern under three characters would read all of it.
        if (mb_strlen($text) >= 3) {
            $printed = substr((string) json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS | JSON_INVALID_UTF8_SUBSTITUTE), 1, -1);

            $query->whereRaw('json_value::jsonb::text ilike ?', ['%'.LikePattern::escape($printed).'%']);
        }

        $query->whereRaw('exists (select 1 from '.self::LIST_ELEMENTS.' as element where element ilike ?)', [$pattern]);
    }
}
