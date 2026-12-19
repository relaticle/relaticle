<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Queries;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\CustomAttributeValue;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;

final readonly class RecordFactsQuery
{
    public const int MAX_VALUE_CHARS = 500;

    public const int MAX_RELATED_RECORDS = 10;

    public const string SEPARATOR = ' › ';

    // Addresses, files and linked records are never sent to a model, and a rich editor can carry a pasted note.
    private const array WITHHELD = [
        CustomAttributeType::EMAIL, CustomAttributeType::PHONE, CustomAttributeType::RECORD, CustomAttributeType::RELATIONSHIP,
        CustomAttributeType::FILE_UPLOAD, CustomAttributeType::RICH_EDITOR, CustomAttributeType::COLOR_PICKER,
    ];

    /** @return array<string, string> */
    public function variables(CustomAttribute $attribute): array
    {
        $variables = [];
        foreach ($this->tree($attribute) as $node) {
            $variables[$node['path']] = $node['label'];
            foreach ($node['children'] ?? [] as $child) {
                $variables[$child['path']] = $node['label'].self::SEPARATOR.$child['label'];
            }
        }

        return $variables;
    }

    /** @return list<array{path: string, label: string, icon: string, children?: list<array{path: string, label: string, icon: string}>}> */
    public function tree(CustomAttribute $attribute): array
    {
        $entity = CrmEntity::tryFrom((string) $attribute->entity_type);
        $nodes = [['path' => 'name', 'label' => (string) __('enrichment::enrichment.autofill.variables.name'), 'icon' => $this->icon(CustomAttributeType::TEXT->value)]];

        $related = $entity instanceof CrmEntity ? $this->relation($entity) : null;
        if ($related !== null) {
            $nodes[] = [
                'path' => $related['path'],
                'label' => (string) __("enrichment::enrichment.autofill.variables.{$related['path']}"),
                'icon' => $related['entity']->icon(),
                'children' => array_map(static fn (array $leaf): array => [...$leaf, 'path' => "{$related['path']}.{$leaf['path']}"], $this->leaves((string) $attribute->tenant_id, $related['entity']->value)),
            ];
        }

        $own = $this->leaves((string) $attribute->tenant_id, (string) $attribute->entity_type, $attribute->exists ? (string) $attribute->getKey() : null);

        return [...$nodes, ...$own];
    }

    /**
     * @param  list<string>|null  $only
     * @return array<string, string>
     */
    public function for(Model $record, ?CustomAttribute $except = null, ?array $only = null, bool $every = false): array
    {
        if (! $record instanceof People && ! $record instanceof Company) {
            return [];
        }

        $all = $only === null || $every;
        $wanted = static fn (string $path): bool => $all || in_array($path, $only, true);
        $relationPath = $record instanceof People ? 'company' : 'people';
        $relationLabel = (string) __("enrichment::enrichment.autofill.variables.{$relationPath}");
        // Reading every attribute keeps the person's company it always sent, and a company's people only when named.
        $named = ($only !== null && in_array($relationPath, $only, true)) || ($all && $record instanceof People);

        $facts = array_filter([
            (string) __('enrichment::enrichment.autofill.variables.name') => $wanted('name') ? $record->name : null,
            $relationLabel => $named ? $this->relatedNames($record) : null,
        ], static fn (?string $fact): bool => is_string($fact) && $fact !== '');

        foreach ($this->texts($record, $except, $wanted) as $label => $text) {
            $facts[$label] = $text;
        }

        $codes = $only === null ? [] : array_values(array_filter(array_map(
            static fn (string $path): ?string => str_starts_with($path, $relationPath.'.') ? Str::after($path, '.') : null,
            $only,
        )));

        return $codes === [] ? $facts : $facts + $this->relatedFacts($record, $relationLabel, $codes);
    }

    /** @return array{path: string, entity: CrmEntity}|null */
    private function relation(CrmEntity $entity): ?array
    {
        return match ($entity) {
            CrmEntity::People => ['path' => 'company', 'entity' => CrmEntity::Company],
            CrmEntity::Company => ['path' => 'people', 'entity' => CrmEntity::People],
            default => null,
        };
    }

    /** @return list<array{path: string, label: string, icon: string}> */
    private function leaves(string $tenantId, string $entityType, ?string $except = null): array
    {
        return array_values(CustomAttribute::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)->where('entity_type', $entityType)
            ->when($except !== null, static fn (Builder $query): Builder => $query->whereKeyNot($except))
            ->active()->orderBy('sort_order')->get()
            ->filter($this->readable(...))
            ->map(fn (CustomAttribute $attribute): array => ['path' => (string) $attribute->code, 'label' => (string) $attribute->name, 'icon' => $this->icon((string) $attribute->type)])
            ->all());
    }

    private function icon(string $type): string
    {
        return CustomAttributesType::getFieldType($type)->icon ?? 'lucide-text-align-start';
    }

    private function relatedNames(People|Company $record): ?string
    {
        $names = $record instanceof People
            ? [$record->company()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $record->workspace_id)->value('name')]
            : $record->people()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $record->workspace_id)->orderBy('name')->limit(self::MAX_RELATED_RECORDS)->pluck('name')->all();

        $names = array_filter($names, static fn (mixed $name): bool => is_string($name) && trim($name) !== '');

        return $names === [] ? null : Str::limit(implode(', ', $names), self::MAX_VALUE_CHARS);
    }

    /**
     * @param  list<string>  $codes
     * @return array<string, string>
     */
    private function relatedFacts(People|Company $record, string $relationLabel, array $codes): array
    {
        $related = $record instanceof People
            ? $record->company()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $record->workspace_id)->with('customAttributeValues.customAttribute.options')->get()
            : $record->people()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $record->workspace_id)->with('customAttributeValues.customAttribute.options')->orderBy('name')->limit(self::MAX_RELATED_RECORDS)->get();

        $collected = [];
        foreach ($related as $relatedRecord) {
            foreach ($this->texts($relatedRecord, null, static fn (string $code): bool => in_array($code, $codes, true), related: true) as $label => $text) {
                $collected[$relationLabel.self::SEPARATOR.$label][] = $text;
            }
        }

        return array_map(static fn (array $texts): string => Str::limit(implode(', ', $texts), self::MAX_VALUE_CHARS), $collected);
    }

    /**
     * @param  callable(string): bool  $wanted
     * @return array<string, string>
     */
    private function texts(People|Company $record, ?CustomAttribute $except, callable $wanted, bool $related = false): array
    {
        /** @var Collection<int, CustomAttributeValue> $values */
        $values = $related ? $record->getRelation('customAttributeValues') : $record->customAttributeValues()->with('customAttribute.options')->get();

        $texts = [];
        foreach ($values as $value) {
            $attribute = $value->customAttribute;
            if (! $attribute instanceof CustomAttribute || ! $this->readable($attribute) || $attribute->is($except) || ! $wanted((string) $attribute->code)) {
                continue;
            }

            $text = $this->text($attribute, $value);
            if ($text !== '') {
                $texts[$attribute->name] = Str::limit($text, self::MAX_VALUE_CHARS);
            }
        }

        return $texts;
    }

    private function readable(CustomAttribute $attribute): bool
    {
        $type = CustomAttributeType::tryFrom($attribute->type);

        return $attribute->active && $type instanceof CustomAttributeType && ! in_array($type, self::WITHHELD, true)
            && $attribute->settings->encrypted !== true;
    }

    private function text(CustomAttribute $attribute, CustomAttributeValue $value): string
    {
        $stored = $value->getValue();
        $names = $attribute->options->mapWithKeys(static fn (CustomAttributeOption $option): array => [(string) $option->getKey() => $option->name]);
        $parts = array_map(static fn (mixed $part): string => match (true) {
            is_bool($part) => $part ? 'Yes' : 'No',
            $part instanceof CarbonInterface => $part->toDateString(),
            is_scalar($part) => (string) ($names[(string) $part] ?? $part),
            default => '',
        }, Arr::wrap(is_iterable($stored) ? [...$stored] : $stored));

        return trim(implode(', ', array_filter($parts, static fn (string $part): bool => trim($part) !== '')));
    }
}
