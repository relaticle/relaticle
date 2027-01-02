<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Builders;

use Closure;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Illuminate\Database\Eloquent\Model;

final class FormContainer extends Grid
{
    private Model|string|null $explicitModel = null;

    private array $except = [];

    private array $only = [];

    private ?Closure $configureFieldsUsing = null;

    public static function make(array|int|null $columns = 1): static
    {
        $container = new self($columns);

        // Defer schema generation until component is in container. Resolve the
        // component Filament is evaluating instead of capturing `$container`:
        // cloning a component copies this closure by reference, so a captured
        // `$container` would keep generating the clone's schema from the
        // original, which Filament never assigns a container to.
        $container->schema(static fn (self $component): array => $component->generateSchema());

        return $container;
    }

    public function forModel(Model|string|null $model): static
    {
        $this->explicitModel = $model;

        return $this;
    }

    public function except(array $fieldCodes): static
    {
        $this->except = $fieldCodes;

        return $this;
    }

    public function only(array $fieldCodes): static
    {
        $this->only = $fieldCodes;

        return $this;
    }

    public function configureFieldsUsing(?Closure $callback): static
    {
        $this->configureFieldsUsing = $callback;

        return $this;
    }

    private function generateSchema(): array
    {
        // Inline priority: explicit ?? record ?? model class
        $model = $this->explicitModel ?? $this->getRecord() ?? $this->getModel();

        if ($model === null) {
            return []; // Graceful fallback
        }

        return resolve(FormBuilder::class)
            ->forModel($model)
            ->only($this->only)
            ->except($this->except)
            ->values()
            ->map(fn (Component $field): Component => $this->configureFieldsUsing instanceof Closure ? ($this->configureFieldsUsing)($field) : $field)
            ->toArray();
    }
}
