<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\Concerns;

use App\Enums\CustomAttributeType;
use App\Support\CustomAttributes\IncludedCustomAttributes;
use App\Support\CustomAttributes\RecordNameResolver;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Support\Media\MediaLookup;
use App\Support\Media\RichContentAttachments;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\JsonApi\JsonApiRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeValue;
use Relaticle\CustomAttributes\Services\Relationships\LinkReader;

trait FormatsCustomAttributes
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
            IncludedCustomAttributes::load($this->resource, array_keys($this->toRelationships($request)));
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
                IncludedCustomAttributes::load(new EloquentCollection($models->all()), $relations);
            });
    }

    protected function formatCustomAttributes(Model $record): \stdClass
    {
        if (! $record->relationLoaded('customAttributeValues')) {
            return new \stdClass;
        }

        $result = $this->formatLinkFields($record);

        $result += $record->getRelation('customAttributeValues')
            // Skip orphaned values whose custom attribute was deleted: the eager-loaded relation is null.
            ->filter(fn (CustomAttributeValue $fieldValue): bool => isset($fieldValue->getRelations()['customAttribute']))
            ->mapWithKeys(fn (CustomAttributeValue $fieldValue): array => [
                $fieldValue->customAttribute->code => $this->resolveFieldValue($fieldValue),
            ])
            ->all();

        return (object) $result;
    }

    /**
     * @return array<string, array<int, array{id: string, name: string|null}>|null>
     */
    private function formatLinkFields(Model $record): array
    {
        $tenantId = $record->getAttribute('workspace_id');

        if (! is_string($tenantId)) {
            return [];
        }

        $fields = resolve(WorkspaceCustomAttributes::class)->linkFields($tenantId, $record->getMorphClass());

        if ($fields->isEmpty()) {
            return [];
        }

        $record->loadMissing(['outgoingLinks', 'incomingLinks']);

        $reader = resolve(LinkReader::class);
        $formatted = [];

        foreach ($fields as $field) {
            // The ledger holds ids; a reader wants the record's name beside each, in the
            // same id/name shape a record field has always been serialised in.
            $ids = $reader->orderedIdsFor($record, $field);

            $formatted[$field->code] = $ids === []
                ? null
                : $this->resolveRecordValue($field, $ids);
        }

        return $formatted;
    }

    private function resolveFieldValue(CustomAttributeValue $fieldValue): mixed
    {
        $customAttribute = $fieldValue->customAttribute;
        $rawValue = $fieldValue->getValue();

        if ($customAttribute->type === CustomAttributeType::RECORD->value) {
            return $this->resolveRecordValue($customAttribute, $rawValue);
        }

        if ($customAttribute->type === CustomAttributeType::RICH_EDITOR->value && is_string($rawValue)) {
            return RichContentAttachments::forWorkspace((string) $fieldValue->getAttribute('tenant_id'))->rewriteAttachmentUrls($rawValue);
        }

        if (! $customAttribute->typeData->dataType->isChoiceField()) {
            return $rawValue;
        }

        if ($customAttribute->typeData->dataType->isMultiChoiceField()) {
            return $this->resolveMultiChoiceValue($customAttribute, $rawValue);
        }

        return $this->resolveSingleChoiceValue($customAttribute, $rawValue);
    }

    /**
     * @return array{id: string, label: string}|null
     */
    private function resolveSingleChoiceValue(CustomAttribute $customAttribute, mixed $rawValue): ?array
    {
        if ($rawValue === null) {
            return null;
        }

        $option = $customAttribute->options->firstWhere('id', $rawValue);

        return [
            'id' => (string) $rawValue,
            'label' => $option->name ?? (string) $rawValue,
        ];
    }

    /**
     * @return array<int, array{id: string, label: string}>
     */
    private function resolveMultiChoiceValue(CustomAttribute $customAttribute, mixed $rawValue): array
    {
        $values = $rawValue instanceof Collection ? $rawValue->all() : (array) ($rawValue ?? []);

        return collect($values)
            ->filter(fn (mixed $value): bool => is_string($value) || is_numeric($value))
            ->map(function (mixed $optionId) use ($customAttribute): array {
                $stringId = (string) $optionId;
                $option = $customAttribute->options->firstWhere('id', $optionId);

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
    private function resolveRecordValue(CustomAttribute $customAttribute, mixed $rawValue): ?array
    {
        if ($rawValue === null) {
            return null;
        }

        return resolve(RecordNameResolver::class)->resolve((string) $customAttribute->targetEntityType(), $rawValue);
    }
}
