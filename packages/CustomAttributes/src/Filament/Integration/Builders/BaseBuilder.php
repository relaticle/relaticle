<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Builders;

use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Traits\Conditionable;
use Illuminate\Support\Traits\Tappable;
use InvalidArgumentException;
use Relaticle\CustomAttributes\CustomFields;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomFields;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\QueryBuilders\CustomFieldQueryBuilder;

abstract class BaseBuilder
{
    use Conditionable;
    use Tappable;

    protected Model&HasCustomFields $model;

    protected Model|string|null $explicitModel = null;

    protected array $except = [];

    protected array $only = [];

    /** @var Collection<int, CustomField>|null */
    private ?Collection $loadedFields = null;

    /** @return class-string<Model&HasCustomFields>|null */
    public function getModel(): ?string
    {
        return isset($this->model) ? $this->model::class : null;
    }

    public function getRecord(): ?Model
    {
        return isset($this->model) && $this->model->exists ? $this->model : null;
    }

    public function forSchema(Schema $schema): static
    {
        /** @var Model & HasCustomFields $model */
        $model = $schema->getRecord() ?? $schema->getModel();

        return $this->forModel($model);
    }

    public function forModel(Model|string $model): static
    {
        if (is_string($model)) {
            $model = resolve($model);
        }

        throw_unless($model instanceof HasCustomFields, InvalidArgumentException::class, 'Model must implement HasCustomFields interface.');

        throw_unless($model instanceof Model, InvalidArgumentException::class, 'Model must be an Eloquent Model.');

        if (! $this instanceof TableBuilder) {
            $model->loadMissing('customFieldValues.customField.options');
        }

        $this->model = $model;
        $this->explicitModel = $model;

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
     * @return Collection<int, CustomField>
     */
    public function getFields(): Collection
    {
        if (! isset($this->model)) {
            return collect();
        }

        return $this->loadedFields ??= CustomFields::newCustomFieldModel()::forMorphEntity($this->model::class)
            ->when($this->only !== [], fn (CustomFieldQueryBuilder $q): CustomFieldQueryBuilder => $q->whereIn('code', $this->only))
            ->when($this->except !== [], fn (CustomFieldQueryBuilder $q): CustomFieldQueryBuilder => $q->whereNotIn('code', $this->except))
            ->with('options')
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (CustomField $field): bool => $field->typeData !== null)
            ->values();
    }
}
