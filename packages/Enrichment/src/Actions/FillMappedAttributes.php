<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Enums\CreationSource;
use App\Enums\CustomAttributeType;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\People;
use App\Models\User;
use App\Queries\CustomAttributes\OpenValueQuery;
use App\Rules\ValidCustomAttributes;
use App\Support\CurrentSource;
use App\Support\CurrentWorkspace;
use App\Support\CustomAttributeMerger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\Enrichment\Enums\EnrichedAttribute;
use Relaticle\Enrichment\Models\Enrichment;

final readonly class FillMappedAttributes
{
    public function __construct(private OpenValueQuery $openValues) {}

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
        $replaced = $locked instanceof Enrichment ? $this->replaced($locked) : [];
        $open = $locked instanceof Enrichment ? array_diff_key($this->mapped($record), array_diff_key($locked->lastWritten(), $replaced)) : [];
        $fresh = $open === [] || ! is_array($profile) ? null : $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->first();
        if (! $locked instanceof Enrichment || ! is_array($profile) || ! $fresh instanceof Model) {
            return;
        }

        $fresh->setRelation('customAttributeValues', $fresh->customAttributeValues()->lockForUpdate()->with('customAttribute')->get());
        $values = [];
        foreach ($open as $code => [$attribute, $enriched]) {
            $writable = array_key_exists($code, $replaced)
                ? $this->openValues->holds($fresh, $attribute, $replaced[$code], WriteSource::Enrichment)
                : $this->openValues->open($fresh, $attribute);
            $value = $writable ? $this->value($attribute, $enriched, $enriched->field()->read($profile)) : null;
            if ($value !== null && ! $this->openValues->holds($fresh, $attribute, $value)) {
                $values[$code] = $value;
            }
        }

        $values = $this->valid($fresh, $values);
        if ($values === []) {
            return;
        }

        $actor = $locked->requested_by === null ? null : User::query()->find($locked->requested_by);
        CurrentSource::during(CreationSource::ENRICHMENT, static fn (): bool => CustomAttributes::writing(
            WriteSource::Enrichment,
            static fn (): bool => $fresh->update(CustomAttributeMerger::merge($fresh, ['custom_attributes' => $values])),
            $actor,
        ));
        $at = now()->toIso8601ZuluString();
        $locked->update(['written' => [...$locked->writtenEntries(), ...array_map(static fn (string $code): array => [
            'target' => $code, 'before' => $replaced[$code] ?? null, 'after' => $values[$code], 'rule' => 'mapped', 'at' => $at, 'candidate' => null,
        ], array_keys($values))]]);
    }

    // A value written before the last lookup came from an older profile, so a refresh may replace it while it is untouched.
    /** @return array<string, mixed> */
    private function replaced(Enrichment $row): array
    {
        $stale = array_filter($row->lastWritten(), static fn (array $entry): bool => $row->looked_up_at?->isAfter(Date::parse($entry['at'])) === true);

        return array_map(static fn (array $entry): mixed => $entry['after'], $stale);
    }

    /** @return array<string, array{CustomAttribute, EnrichedAttribute}> */
    private function mapped(People|Company $record): array
    {
        $set = [];
        foreach (EnrichedAttribute::of($record->getMorphClass()) as $enriched) {
            $set[$enriched->code()] = $enriched;
        }

        $mapped = [];
        $attributes = CustomAttribute::query()->where('tenant_id', $record->workspace_id)->where('entity_type', $record->getMorphClass())
            ->where('system_defined', true)->whereIn('code', array_keys($set))->active()->with('options')->get();
        foreach ($attributes as $attribute) {
            $enriched = $set[$attribute->code];
            if ($attribute->type === $enriched->type()->value) {
                $mapped[$attribute->code] = [$attribute, $enriched];
            }
        }

        return $mapped;
    }

    private function value(CustomAttribute $attribute, EnrichedAttribute $enriched, mixed $stored): mixed
    {
        return match ($enriched->type()) {
            CustomAttributeType::NUMBER => is_int($stored) ? $stored : null,
            CustomAttributeType::SELECT => is_string($stored) && $stored !== '' ? $this->option($attribute, $enriched, $stored) : null,
            default => is_string($stored) && $stored !== '' ? $stored : null,
        };
    }

    private function option(CustomAttribute $attribute, EnrichedAttribute $enriched, string $stored): ?string
    {
        $option = $attribute->options->first(static fn (CustomAttributeOption $option): bool => mb_strtolower($option->name) === mb_strtolower($stored));
        if (! $option instanceof CustomAttributeOption && $enriched->addsOptions()) {
            $option = $this->addOption($attribute, $stored);
        }

        return $option instanceof CustomAttributeOption ? (string) $option->getKey() : null;
    }

    private function addOption(CustomAttribute $attribute, string $name): ?CustomAttributeOption
    {
        $tenantKey = config('custom-attributes.database.column_names.tenant_foreign_key');

        try {
            // A savepoint, so a fill that names the same new range at the same moment loses only this insert.
            return DB::transaction(static fn (): CustomAttributeOption => activity()->withoutLogging(static fn (): CustomAttributeOption => CustomAttributeOption::query()->create([
                'custom_attribute_id' => $attribute->getKey(), $tenantKey => $attribute->{$tenantKey}, 'name' => $name, 'sort_order' => (int) $attribute->options->max('sort_order') + 1,
            ])));
        } catch (UniqueConstraintViolationException) {
            return CustomAttributeOption::query()->withoutGlobalScopes()->where('custom_attribute_id', $attribute->getKey())->where('name', $name)->first();
        }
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
