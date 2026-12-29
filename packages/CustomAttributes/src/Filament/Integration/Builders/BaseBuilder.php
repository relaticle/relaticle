<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Builders;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Traits\Conditionable;
use Illuminate\Support\Traits\Tappable;
use InvalidArgumentException;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\QueryBuilders\CustomAttributeQueryBuilder;

abstract class BaseBuilder
{
    use Conditionable;
    use Tappable;

    protected Model&HasCustomAttributes $model;

    protected array $except = [];

    protected array $only = [];

    /** @var Collection<int, CustomAttribute>|null */
    private ?Collection $loadedFields = null;

    /** @return class-string<Model&HasCustomAttributes>|null */
    public function getModel(): ?string
    {
        return isset($this->model) ? $this->model::class : null;
    }

    public function getRecord(): ?Model
    {
        return isset($this->model) && $this->model->exists ? $this->model : null;
    }

    public function forModel(Model|string $model): static
    {
        if (is_string($model)) {
            $model = resolve($model);
        }

        throw_unless($model instanceof HasCustomAttributes, InvalidArgumentException::class, 'Model must implement HasCustomAttributes interface.');

        throw_unless($model instanceof Model, InvalidArgumentException::class, 'Model must be an Eloquent Model.');

        if ($model->exists && ! $this instanceof TableBuilder) {
            $model->loadMissing('customAttributeValues.customAttribute.options');
        }

        $this->model = $model;

        $this->loadedFields = null;

        return $this;
    }

    public function except(array $fieldCodes): static
    {
        $this->except = $fieldCodes;

        $this->loadedFields = null;

        return $this;
    }

    public function only(array $fieldCodes): static
    {
        $this->only = $fieldCodes;

        $this->loadedFields = null;

        return $this;
    }

    /**
     * @return Collection<int, CustomAttribute>
     */
    public function getFields(): Collection
    {
        if (! isset($this->model)) {
            return collect();
        }

        return $this->loadedFields ??= CustomAttributes::newCustomAttributeModel()::forMorphEntity($this->model::class)
            ->when($this->only !== [], fn (CustomAttributeQueryBuilder $q): CustomAttributeQueryBuilder => $q->whereIn('code', $this->only))
            ->when($this->except !== [], fn (CustomAttributeQueryBuilder $q): CustomAttributeQueryBuilder => $q->whereNotIn('code', $this->except))
            ->with('options')
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (CustomAttribute $field): bool => $field->typeData !== null)
            ->values();
    }
}
