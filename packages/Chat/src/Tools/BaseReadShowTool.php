<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools;

use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Enums\ResponseFormat;
use Relaticle\Chat\Services\Tools\CustomAttributesDisplayFormatter;
use Relaticle\Chat\Services\Tools\DisplayFieldSelector;
use Relaticle\Chat\Support\AttributeIcon;
use Relaticle\Chat\Support\LongTextForModel;
use Relaticle\Chat\Support\RecordReferenceResolver;
use Relaticle\Chat\Tools\Concerns\LocalisesDatetimes;
use stdClass;

abstract class BaseReadShowTool implements Tool
{
    use LocalisesDatetimes;

    /**
     * Recent related records returned per include. Mirrors the limit the
     * old record-summary context builder used, keeping prompt size bounded
     * on accounts with hundreds of notes.
     */
    private const int INCLUDE_LIMIT = 10;

    /**
     * Most business content in this CRM lives in custom attributes (note body,
     * task status, opportunity stage). `FormatsCustomAttributes` serialises an
     * empty object when this chain is not loaded, so included records need
     * it as much as the parent record does.
     */
    private const string CUSTOM_ATTRIBUTE_RELATION = 'customAttributeValues.customAttribute.options';

    /** @var list<string> */
    private const array LINK_RELATIONS = ['outgoingLinks', 'incomingLinks'];

    /**
     * Characters kept per free-text value on the record card.
     */
    private const int FREE_TEXT_LIMIT = 500;

    /**
     * Fields carried by the `record_card` display block. The model still reads
     * the full `attributes`/`included` payload; the card is a summary.
     */
    private const int CARD_FIELD_LIMIT = 8;

    /** @return class-string<Model> */
    abstract protected function modelClass(): string;

    /** @return class-string<JsonResource> */
    abstract protected function resourceClass(): string;

    abstract protected function entityLabel(): string;

    abstract protected function citationType(): string;

    abstract public function description(): string;

    /** @return array<int, string> */
    protected function eagerLoad(): array
    {
        return [self::CUSTOM_ATTRIBUTE_RELATION, ...self::LINK_RELATIONS];
    }

    /**
     * Related collections this tool can return under `included`, keyed by
     * relation name, valued by the resource used to serialise each item.
     *
     * @return array<string, class-string<JsonResource>>
     */
    protected function availableIncludes(): array
    {
        return [];
    }

    public function schema(JsonSchema $schema): array
    {
        $label = strtolower($this->entityLabel());

        $fields = [
            'id' => $schema->string()->description("The {$label} ID to retrieve.")->required(),
        ];

        $fields['lookup'] = $schema->boolean()->description('Set true when you call this only to get ids for another tool call, or to re-read a record already shown in this conversation so you can judge or investigate it: the user then sees no card. Leave unset when the user\'s latest message asks to see the record, even one shown before.');

        $includes = array_keys($this->availableIncludes());

        if ($includes !== []) {
            $valid = implode(', ', $includes);

            $fields['include'] = $schema->array()
                ->items($schema->string())
                ->description(
                    "Related records to return under `included`. Valid values: {$valid}. "
                    .'Request everything you need in ONE call rather than making follow-up list calls. '
                    .'Each collection returns up to '.self::INCLUDE_LIMIT.' most recent items plus a true total.'
                );
        }

        return $fields;
    }

    public function handle(Request $request): string
    {
        /** @var User $user */
        $user = auth()->user();

        $id = $request->string('id');
        $modelClass = $this->modelClass();
        $model = $modelClass::query()
            ->whereBelongsTo($user->currentWorkspace)
            ->whereKey($id)
            ->first();

        if (! $model instanceof Model) {
            return (string) json_encode(['error' => "{$this->entityLabel()} with ID [{$id}] not found."], JSON_UNESCAPED_SLASHES);
        }

        if ($user->cannot('view', $model)) {
            return (string) json_encode(['error' => "You do not have permission to view this {$this->entityLabel()}."], JSON_UNESCAPED_SLASHES);
        }

        $model->loadMissing($this->eagerLoad());

        $requestedIncludes = $this->normalizeIncludes($request['include'] ?? null);

        $unknown = array_diff($requestedIncludes, array_keys($this->availableIncludes()));

        if ($unknown !== []) {
            $valid = implode(', ', array_keys($this->availableIncludes()));

            return (string) json_encode([
                'error' => 'Unknown include(s): '.implode(', ', $unknown).'. Valid values for this tool: '.($valid === '' ? '(none)' : $valid).'.',
            ], JSON_UNESCAPED_SLASHES);
        }

        $payload = $this->recordPayload($model);

        $id = (string) $model->getKey();
        $resolver = resolve(RecordReferenceResolver::class);
        $ref = $resolver->resolve($this->citationType(), $id);
        $url = $ref !== null ? $resolver->referenceUrl($this->citationType(), $id) : null;

        return (string) json_encode(
            $this->localiseDatetimes(
                array_merge(
                    $payload,
                    $this->extraPayload($model),
                    ['url' => $url],
                    $this->buildIncluded($model, $requestedIncludes, $user),
                    filter_var($request['lookup'] ?? false, FILTER_VALIDATE_BOOL)
                        ? []
                        : ['display_block' => $this->buildDisplayBlock($user, $model, $url)],
                ),
                $user,
            ),
            JSON_UNESCAPED_SLASHES,
        );
    }

    /**
     * The presentation envelope the chat UI renders as a record card, with the
     * same fields the record page shows. Presentation only:
     * SupersededAwareConversationStore strips it from the replayed history.
     *
     * @return array<string, mixed>
     */
    private function buildDisplayBlock(User $user, Model $model, ?string $url): array
    {
        $rows = resolve(CustomAttributesDisplayFormatter::class)->formatStored(
            $model,
            resolve(DisplayFieldSelector::class)->fields($user->currentWorkspace, $this->citationType()),
            self::FREE_TEXT_LIMIT,
            $user->effectiveTimezone(),
        );

        $limited = array_slice($rows, 0, self::CARD_FIELD_LIMIT);
        $proposalEntity = ProposalEntity::tryFrom($this->citationType());
        $annotated = $proposalEntity instanceof ProposalEntity
            ? resolve(AttributeIcon::class)->rows($proposalEntity, (string) $user->currentWorkspace->getKey(), $limited)
            : $limited;

        return [
            'block' => 'record_card',
            'title' => $this->cardTitle($model),
            'type' => $this->citationType(),
            'url' => $url,
            'fields' => array_map(
                static function (array $row): array {
                    $field = [
                        'label' => $row['label'],
                        'value' => $row['value'],
                        'type' => $row['type'],
                    ];

                    if (isset($row[AttributeIcon::KEY])) {
                        $field[AttributeIcon::KEY] = $row[AttributeIcon::KEY];
                    }

                    // Choice and link fields carry their members as a list so the
                    // card paints real chips and real hrefs rather than splitting
                    // the joined string back apart in the browser.
                    if (isset($row['values'])) {
                        $field['values'] = $row['values'];
                    }

                    return $field;
                },
                $annotated,
            ),
        ];
    }

    /**
     * The card heading. Every CRM entity labels itself with `name` or `title`;
     * the entity label is the last resort for a record with neither set.
     */
    private function cardTitle(Model $model): string
    {
        foreach (['name', 'title'] as $attribute) {
            $value = $model->getAttribute($attribute);

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return $this->entityLabel();
    }

    /**
     * Fields the JSON:API resource omits on this non-HTTP path (it only
     * renders relationships requested via an `include` query param, which the
     * chat tools never send). Merged on top of the resource payload.
     *
     * @return array<string, mixed>
     */
    protected function extraPayload(Model $model): array
    {
        return [];
    }

    /**
     * `JsonApiResource::resolve()` nests the resource object under a `data`
     * key. Flatten it so `id`, `type`, and `attributes` sit alongside the
     * tool's own `url` and `included` keys, giving the whole payload one
     * shape. Resources that do not wrap are returned untouched.
     *
     * @return array<string, mixed>
     */
    private function flattenResource(JsonResource $resource): array
    {
        /** @var array<string, mixed> $resolved */
        $resolved = $resource->resolve();

        $data = $resolved['data'] ?? null;

        if (! is_array($data)) {
            return $resolved;
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    /** @return array<string, mixed> */
    private function recordPayload(Model $model): array
    {
        /** @var class-string<JsonResource> $resourceClass */
        $resourceClass = $this->resourceClass();

        $payload = $this->flattenResource(new $resourceClass($model));
        $customAttributes = $this->customAttributesOf($payload);

        foreach (LongTextForModel::freeTextFields($model) as $code => $type) {
            if ($customAttributes instanceof stdClass && is_string($customAttributes->{$code} ?? null)) {
                $customAttributes->{$code} = LongTextForModel::full($customAttributes->{$code}, $type);
            }
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function shortenedIncluded(array $payload, Model $model): array
    {
        $customAttributes = $this->customAttributesOf($payload);

        if (! $customAttributes instanceof stdClass) {
            return $payload;
        }

        $shortened = LongTextForModel::forListRow($model, (array) $customAttributes, ResponseFormat::Concise);

        foreach ($shortened['values'] as $code => $value) {
            $customAttributes->{$code} = $value;
        }

        return $shortened['truncated'] === [] ? $payload : [...$payload, 'truncated_fields' => $shortened['truncated']];
    }

    /** @param  array<string, mixed>  $payload */
    private function customAttributesOf(array $payload): ?stdClass
    {
        $attributes = $payload['attributes'] ?? null;
        $customAttributes = $attributes instanceof stdClass ? ($attributes->custom_attributes ?? null) : null;

        return $customAttributes instanceof stdClass ? $customAttributes : null;
    }

    /**
     * @return list<string>
     */
    private function normalizeIncludes(mixed $include): array
    {
        if (! is_array($include)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $value): string => is_string($value) ? $value : '', $include),
            static fn (string $value): bool => $value !== '',
        )));
    }

    /**
     * @param  list<string>  $includes
     * @return array<string, array<string, array{total: int, showing: int, items: list<mixed>}>>
     */
    private function buildIncluded(Model $model, array $includes, User $user): array
    {
        if ($includes === []) {
            return [];
        }

        $available = $this->availableIncludes();
        $included = [];

        foreach ($includes as $relationName) {
            // Scoped like the load below it: an unscoped count would report a
            // cross-workspace related record the items list then omits, so the same
            // relation would show two different totals here and in a list row.
            $model->loadCount([$relationName => function (Builder $query) use ($user): void {
                $query->whereBelongsTo($user->currentWorkspace);
            }]);
            $model->load([$relationName => function (Relation $query) use ($user): void {
                $orderColumn = $query->getRelated()->getQualifiedCreatedAtColumn();

                $query->whereBelongsTo($user->currentWorkspace)
                    ->with(self::CUSTOM_ATTRIBUTE_RELATION)
                    ->latest($orderColumn)
                    ->limit(self::INCLUDE_LIMIT);
            }]);

            /** @var class-string<JsonResource> $resourceClass */
            $resourceClass = $available[$relationName];

            /** @var iterable<int, Model> $related */
            $related = $model->getRelation($relationName);

            $items = [];

            foreach ($related as $item) {
                $items[] = $this->shortenedIncluded($this->flattenResource(new $resourceClass($item)), $item);
            }

            $totalAttribute = $model->getAttribute(Str::snake($relationName).'_count');

            $included[$relationName] = [
                'total' => is_numeric($totalAttribute) ? (int) $totalAttribute : count($items),
                'showing' => count($items),
                'items' => $items,
            ];
        }

        return ['included' => $included];
    }
}
