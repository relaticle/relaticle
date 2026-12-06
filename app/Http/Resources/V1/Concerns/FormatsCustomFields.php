<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Concerns;

use App\Enums\CustomFieldType;
use App\Support\CustomFields\IncludedCustomFields;
use App\Support\CustomFields\RecordNameResolver;
use App\Support\Media\MediaLookup;
use App\Support\Media\RichContentAttachments;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\JsonApi\JsonApiRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\Models\CustomFieldValue;

trait FormatsCustomFields
{
    public static function collection(mixed $resource): AnonymousResourceCollection
    {
        $records = $resource instanceof Paginator ? $resource->items() : $resource;

        resolve(RecordNameResolver::class)->prime($records);
        resolve(MediaLookup::class)->prime($records);

        return parent::collection($resource);
    }

    protected function compileResourceRelationships(JsonApiRequest $request): void
    {
        parent::compileResourceRelationships($request);

        if ($this->resource instanceof Model) {
            IncludedCustomFields::load($this->resource, array_keys($this->toRelationships($request)));
        }
    }

    /**
     * @param  Collection<int, Model>  $relatedModels
     * @param  list<string>  $requestedRelationships
     */
    protected function loadMissingRequestedRelationships(
        JsonApiRequest $request,
        Collection $relatedModels,
        ?string $resourceClass,
        array $requestedRelationships,
    ): void {
        parent::loadMissingRequestedRelationships($request, $relatedModels, $resourceClass, $requestedRelationships);

        $relations = array_map(static fn (string $relationship): string => Str::before($relationship, '.'), $requestedRelationships);

        $relatedModels
            ->groupBy(static fn (Model $model): string => $model::class)
            ->each(static function (Collection $models) use ($relations): void {
                IncludedCustomFields::load(new EloquentCollection($models->all()), $relations);
            });
    }

    protected function formatCustomFields(Model $record): \stdClass
    {
        if (! $record->relationLoaded('customFieldValues')) {
            return new \stdClass;
        }

        $result = $record->getRelation('customFieldValues')
            // Skip orphaned values whose custom field was deleted: the eager-loaded relation is null.
            ->filter(fn (CustomFieldValue $fieldValue): bool => isset($fieldValue->getRelations()['customField']))
            ->mapWithKeys(fn (CustomFieldValue $fieldValue): array => [
                $fieldValue->customField->code => $this->resolveFieldValue($fieldValue),
            ])
            ->all();

        return (object) $result;
    }

    private function resolveFieldValue(CustomFieldValue $fieldValue): mixed
    {
        $customField = $fieldValue->customField;
        $rawValue = $fieldValue->getValue();

        if ($customField->type === CustomFieldType::RECORD->value) {
            return $this->resolveRecordValue($customField, $rawValue);
        }

        if ($customField->type === CustomFieldType::RICH_EDITOR->value && is_string($rawValue)) {
            return RichContentAttachments::forWorkspace((string) $fieldValue->getAttribute('tenant_id'))->rewriteAttachmentUrls($rawValue);
        }

        if (! $customField->typeData->dataType->isChoiceField()) {
            return $rawValue;
        }

        if ($customField->typeData->dataType->isMultiChoiceField()) {
            return $this->resolveMultiChoiceValue($customField, $rawValue);
        }

        return $this->resolveSingleChoiceValue($customField, $rawValue);
    }

    /**
     * @return array{id: string, label: string}|null
     */
    private function resolveSingleChoiceValue(CustomField $customField, mixed $rawValue): ?array
    {
        if ($rawValue === null) {
            return null;
        }

        $option = $customField->options->firstWhere('id', $rawValue);

        return [
            'id' => (string) $rawValue,
            'label' => $option->name ?? (string) $rawValue,
        ];
    }

    /**
     * @return array<int, array{id: string, label: string}>
     */
    private function resolveMultiChoiceValue(CustomField $customField, mixed $rawValue): array
    {
        $values = $rawValue instanceof Collection ? $rawValue->all() : (array) ($rawValue ?? []);

        return collect($values)
            ->filter(fn (mixed $value): bool => is_string($value) || is_numeric($value))
            ->map(function (mixed $optionId) use ($customField): array {
                $stringId = (string) $optionId;
                $option = $customField->options->firstWhere('id', $optionId);

                return [
                    'id' => $stringId,
                    'label' => $option->name ?? $stringId,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: ?string}>|null
     */
    private function resolveRecordValue(CustomField $customField, mixed $rawValue): ?array
    {
        if ($rawValue === null) {
            return null;
        }

        return resolve(RecordNameResolver::class)->resolve((string) $customField->lookup_type, $rawValue);
    }
}
