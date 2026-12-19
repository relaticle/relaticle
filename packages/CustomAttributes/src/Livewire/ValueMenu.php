<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Livewire;

use Filament\Notifications\Notification;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\ValueChange;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ValueMenu extends Component
{
    public const int MAX_RECORDS = 100;

    /** @var list<array{source: string, actor: string, avatar: string|null, at: string, value: string|null}> */
    public array $entries = [];

    public function loadHistory(string $record, string $attribute): void
    {
        $target = $this->target($record, $attribute);
        $zone = FilamentTimezone::get();
        $format = __('custom-attributes::custom-attributes.history.datetime');

        $this->entries = array_map(static fn (ValueChange $change): array => [
            'source' => $change->source->value,
            'actor' => $change->actor,
            'avatar' => $change->avatarUrl,
            'at' => $change->at->setTimezone($zone)->isoFormat($format),
            'value' => $change->value,
        ], $target === null ? [] : CustomAttributes::history(...$target));
    }

    public function paste(string $record, string $attribute, string $value): bool
    {
        return $this->write($record, $attribute, $value);
    }

    public function clear(string $record, string $attribute): bool
    {
        return $this->write($record, $attribute, null);
    }

    /** @param list<string> $records */
    public function act(string $action, array $records, string $attribute): bool
    {
        $field = CustomAttributes::newCustomAttributeModel()->newQuery()->whereKey($attribute)->first();

        if (! $field instanceof CustomAttribute || $field->requiresRelationship() || $field->settings->read_only) {
            return $this->refuse(__('custom-attributes::custom-attributes.value_menu.forbidden'));
        }

        $models = $this->updatableRecords($field, $records);

        if ($models === []) {
            return $this->refuse(__('custom-attributes::custom-attributes.value_menu.forbidden'));
        }

        $started = CustomAttributes::runValueAction($action, $field, $models);
        if ($started !== []) {
            $this->dispatch('value-action-started', attribute: (string) $field->getKey(), records: $started);
        }

        return $started !== [];
    }

    public function render(): View
    {
        return view('custom-attributes::livewire.value-menu');
    }

    private function write(string $record, string $attribute, ?string $value): bool
    {
        $target = $this->target($record, $attribute);

        if ($target === null) {
            return $this->refuse(__('custom-attributes::custom-attributes.value_menu.forbidden'));
        }

        try {
            CustomAttributes::writeValue($target[0], $target[1], $value);
        } catch (ValidationException $error) {
            return $this->refuse($error->validator->errors()->first());
        } catch (AuthorizationException|HttpExceptionInterface) {
            return $this->refuse(__('custom-attributes::custom-attributes.value_menu.forbidden'));
        }

        return true;
    }

    private function refuse(string $reason): bool
    {
        Notification::make()->danger()->title(__('custom-attributes::custom-attributes.value_menu.not_saved'))->body($reason)->send();

        return false;
    }

    /**
     * @param  list<string>  $records
     * @return list<Model>
     */
    private function updatableRecords(CustomAttribute $field, array $records): array
    {
        $class = Relation::getMorphedModel($field->entity_type);

        if ($class === null || ! is_subclass_of($class, Model::class) || ! is_subclass_of($class, HasCustomAttributes::class)) {
            return [];
        }

        $prefix = "{$field->entity_type}:";
        $ids = [];

        foreach (array_slice(array_values(array_unique(array_filter($records, is_string(...)))), 0, self::MAX_RECORDS) as $record) {
            if (str_starts_with($record, $prefix)) {
                $key = substr($record, strlen($prefix));
                if ($key !== '') {
                    $ids[] = $key;
                }
            }
        }

        if ($ids === []) {
            return [];
        }

        $models = $class::query()->whereKey($ids)->get()->keyBy(static fn (Model $model): string => (string) $model->getKey());
        $allowed = [];

        foreach ($ids as $id) {
            $model = $models->get($id);
            if ($model instanceof Model && Gate::allows('update', $model)) {
                $allowed[] = $model;
            }
        }

        return $allowed;
    }

    /** @return array{Model, CustomAttribute}|null */
    private function target(string $record, string $attribute): ?array
    {
        [$type, $key] = array_pad(explode(':', $record, 2), 2, '');
        $class = Relation::getMorphedModel($type);
        $model = $class !== null && is_subclass_of($class, Model::class) && is_subclass_of($class, HasCustomAttributes::class)
            ? $class::query()->find($key)
            : null;

        if (! $model instanceof Model || Gate::denies('view', $model)) {
            return null;
        }

        $field = CustomAttributes::newCustomAttributeModel()->newQuery()
            ->whereKey($attribute)
            ->where('entity_type', $model->getMorphClass())
            ->first();

        return $field instanceof CustomAttribute && ! $field->requiresRelationship() ? [$model, $field] : null;
    }
}
