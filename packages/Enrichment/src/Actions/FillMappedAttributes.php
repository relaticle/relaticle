<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Enums\CustomAttributeType;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\People;
use App\Models\User;
use App\Rules\ValidCustomAttributes;
use App\Support\CurrentWorkspace;
use App\Support\CustomAttributeMerger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\Enums\EnrichmentField;
use Relaticle\Enrichment\Models\Enrichment;

final readonly class FillMappedAttributes
{
    public function execute(Enrichment $row, Model $record): void
    {
        if (! $record instanceof People && ! $record instanceof Company
            || $record->workspace_id !== $row->workspace_id || $record->getMorphClass() !== $row->record_type || $record->getKey() !== $row->record_id) {
            return;
        }

        resolve(CurrentWorkspace::class)->within($row->workspace_id, function () use ($row, $record): void {
            try {
                DB::transaction(function () use ($row, $record): void {
                    $this->fill($row, $record);
                });
            } catch (UniqueConstraintViolationException) {
                // Another writer saved the same value row first, so the slot stays as it left it and the caller's own write survives.
            }
        });
    }

    private function fill(Enrichment $row, People|Company $record): void
    {
        // Rows before the record, in the order the lookup job, apply and removal take them.
        $locked = Enrichment::query()->forRecord($record)->whereKey($row->getKey())->lockForUpdate()->first();
        $profile = $locked?->profile;
        $open = $locked instanceof Enrichment ? array_diff_key($this->mapped($record), array_flip($locked->writtenTargets())) : [];
        $fresh = $open === [] || ! is_array($profile) ? null : $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->first();
        if (! $locked instanceof Enrichment || ! is_array($profile) || ! $fresh instanceof Model) {
            return;
        }

        $fresh->setRelation('customAttributeValues', $fresh->customAttributeValues()->lockForUpdate()->with('customAttribute')->get());
        $values = [];
        foreach ($open as $code => [$attribute, $field]) {
            $value = blank($fresh->getCustomAttributeValue($attribute)) ? $this->value($attribute, $field, $profile[$field->value] ?? null) : null;
            if ($value !== null) {
                $values[$code] = $value;
            }
        }

        $values = $this->valid($fresh, $values);
        if ($values === []) {
            return;
        }

        $actor = $locked->requested_by === null ? null : User::query()->find($locked->requested_by);
        CustomAttributes::writing(WriteSource::Enrichment, static fn (): bool => $fresh->update(CustomAttributeMerger::merge($fresh, ['custom_attributes' => $values])), $actor);
        $at = now()->toIso8601ZuluString();
        $locked->update(['written' => [...$locked->writtenEntries(), ...array_map(static fn (string $code): array => [
            'target' => $code, 'before' => null, 'after' => $values[$code], 'rule' => 'mapped', 'at' => $at, 'candidate' => null,
        ], array_keys($values))]]);
    }

    /** @return array<string, array{CustomAttribute, EnrichmentField}> */
    private function mapped(People|Company $record): array
    {
        $mapped = [];
        $attributes = CustomAttribute::query()->where('tenant_id', $record->workspace_id)->where('entity_type', $record->getMorphClass())
            ->active()->with('options')->get();
        foreach ($attributes as $attribute) {
            $field = AutofillSetting::fromAdditional($attribute->settings->additional)->enrichedFrom();
            if ($field instanceof EnrichmentField && in_array($field, AutofillSetting::fieldsFor($attribute->entity_type, $attribute->type, $attribute->code), true)) {
                $mapped[$attribute->code] = [$attribute, $field];
            }
        }

        return $mapped;
    }

    private function value(CustomAttribute $attribute, EnrichmentField $field, mixed $stored): mixed
    {
        $type = CustomAttributeType::tryFrom($attribute->type);
        $strings = array_values(array_filter(is_array($stored) ? $stored : [$stored], static fn (mixed $value): bool => is_string($value) && $value !== ''));

        return match (true) {
            $field === EnrichmentField::JobStartDate => is_string($stored) && preg_match('/^\d{4}-\d{2}(-\d{2})?$/', $stored) === 1
                ? (strlen($stored) === 7 ? "{$stored}-01" : $stored)
                : null,
            $type === CustomAttributeType::NUMBER => is_int($stored) ? $stored : null,
            $type === CustomAttributeType::SELECT => $attribute->options->first(
                static fn (CustomAttributeOption $option): bool => is_string($stored) && mb_strtolower($option->name) === mb_strtolower($stored),
            )?->getKey(),
            $type === CustomAttributeType::LINK, $type === CustomAttributeType::TAGS_INPUT => $strings === [] ? null : $strings,
            default => is_string($stored) && $stored !== '' ? $stored : null,
        };
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function valid(People|Company $record, array $values): array
    {
        $rules = new ValidCustomAttributes($record->workspace_id, $record->getMorphClass(), $record->getKey())->toRules($values);
        $failed = validator(['custom_attributes' => $values], $rules)->errors()->keys();

        return array_diff_key($values, array_flip(array_map(static fn (string $key): string => explode('.', $key)[1] ?? '', $failed)));
    }
}
