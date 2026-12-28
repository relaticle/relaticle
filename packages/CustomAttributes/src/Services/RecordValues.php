<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Services;

use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\ValueChange;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final readonly class RecordValues
{
    public const int MAX_RECORDS = 100;

    /**
     * @return list<array{source: string, actor: string, avatar: string|null, at: string, value: string|null}>
     */
    public function history(string $record, string $attribute): array
    {
        $target = $this->target($record, $attribute);
        $zone = FilamentTimezone::get();
        $format = __('custom-attributes::custom-attributes.history.datetime');

        return array_map(static fn (ValueChange $change): array => [
            'source' => $change->source->value,
            'actor' => $change->actor,
            'avatar' => $change->avatarUrl,
            'at' => $change->at->setTimezone($zone)->isoFormat($format),
            'value' => $change->value,
        ], $target === null ? [] : CustomAttributes::history(...$target));
    }

    /**
     * @return string|null why the value was refused, or null once it is saved
     */
    public function write(string $record, string $attribute, ?string $value): ?string
    {
        $target = $this->target($record, $attribute);

        if ($target === null) {
            return $this->forbidden();
        }

        try {
            CustomAttributes::writeValue($target[0], $target[1], $value);
        } catch (ValidationException $error) {
            return $error->validator->errors()->first();
        } catch (AuthorizationException|HttpExceptionInterface) {
            return $this->forbidden();
        }

        return null;
    }

    /**
     * @param  list<string>  $records
     * @return list<string>|null the records the action started on, or null when the reader may change none of them
     */
    public function act(string $action, array $records, string $attribute): ?array
    {
        $field = CustomAttributes::newCustomAttributeModel()->newQuery()->whereKey($attribute)->first();

        if (! $field instanceof CustomAttribute || $field->requiresRelationship() || $field->settings->read_only) {
            return null;
        }

        $models = $this->updatableRecords($field, $records);

        return $models === [] ? null : CustomAttributes::runValueAction($action, $field, $models);
    }

    public function forbidden(): string
    {
        return __('custom-attributes::custom-attributes.value_menu.forbidden');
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
