<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Queries;

use App\Enums\CustomAttributeType;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\CustomAttributeValue;
use App\Models\People;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

final readonly class RecordFactsQuery
{
    public const int MAX_VALUE_CHARS = 500;

    // Addresses, files and linked records are never sent to a model, and a rich editor can carry a pasted note.
    private const array WITHHELD = [
        CustomAttributeType::EMAIL, CustomAttributeType::PHONE, CustomAttributeType::RECORD, CustomAttributeType::RELATIONSHIP,
        CustomAttributeType::FILE_UPLOAD, CustomAttributeType::RICH_EDITOR, CustomAttributeType::COLOR_PICKER,
    ];

    /** @return array<string, string> */
    public function variables(CustomAttribute $attribute): array
    {
        $builtIn = ['name' => __('enrichment::enrichment.autofill.variables.name')];
        if ($attribute->entity_type === new People()->getMorphClass()) {
            $builtIn['company'] = __('enrichment::enrichment.autofill.variables.company');
        }

        $attributes = CustomAttribute::query()->withoutGlobalScopes()
            ->where('tenant_id', $attribute->tenant_id)->where('entity_type', $attribute->entity_type)
            ->when($attribute->exists, static fn (Builder $query): Builder => $query->whereKeyNot($attribute->getKey()))
            ->active()->orderBy('sort_order')->get()
            ->filter($this->readable(...));

        return $builtIn + $attributes->pluck('name', 'code')->all();
    }

    /**
     * @param  list<string>|null  $only
     * @return array<string, string>
     */
    public function for(Model $record, ?CustomAttribute $except = null, ?array $only = null): array
    {
        if (! $record instanceof People && ! $record instanceof Company) {
            return [];
        }

        $wanted = static fn (string $code): bool => $only === null || in_array($code, $only, true);
        $facts = array_filter([
            __('enrichment::enrichment.autofill.variables.name') => $wanted('name') ? $record->name : null,
            __('enrichment::enrichment.autofill.variables.company') => $record instanceof People && $wanted('company') ? $record->company()->value('name') : null,
        ], is_string(...));

        $values = $record->customAttributeValues()->with('customAttribute.options')->get();
        foreach ($values as $value) {
            $attribute = $value->customAttribute;
            if (! $attribute instanceof CustomAttribute || ! $this->readable($attribute) || $attribute->is($except) || ! $wanted((string) $attribute->code)) {
                continue;
            }

            $text = $this->text($attribute, $value);
            if ($text !== '') {
                $facts[$attribute->name] = Str::limit($text, self::MAX_VALUE_CHARS);
            }
        }

        return $facts;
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
