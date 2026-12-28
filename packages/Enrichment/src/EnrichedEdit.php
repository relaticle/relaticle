<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use App\Models\Company;
use App\Models\People;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Relaticle\Enrichment\Models\Enrichment;

final readonly class EnrichedEdit
{
    private const array FORM_KEYS = [
        'linkedin' => 'custom_attributes.linkedin',
        'job_title' => 'custom_attributes.job_title',
        'name' => 'name',
        'company' => 'company_id',
    ];

    /**
     * What the record held when the form opened, as one fingerprint per form key.
     *
     * @param  array<array-key, mixed>  $draft
     * @return array<string, string>
     */
    public function originals(People|Company $record, array $draft): array
    {
        $originals = [];

        foreach (self::FORM_KEYS as $key) {
            if (Arr::has($draft, $key)) {
                $originals[$key] = $this->fingerprint($record, $key, Arr::get($draft, $key));
            }
        }

        // A mapped attribute may be filled while the form is open. Its stored value is fingerprinted,
        // because the raw draft holds a date as "Y-m-d H:i:s" while the save sees "Y-m-d".
        foreach (array_keys(is_array($draft['custom_attributes'] ?? null) ? $draft['custom_attributes'] : []) as $code) {
            $originals["custom_attributes.{$code}"] ??= $this->fingerprint($record, "custom_attributes.{$code}", $this->current($record, "custom_attributes.{$code}"));
        }

        return $originals;
    }

    /**
     * Keeps a value enrichment wrote while the form was open, unless the member edited the same one.
     * Runs inside the transaction that saves the form.
     *
     * @param  array<string, mixed>  $data
     * @param  array<array-key, mixed>  $originals
     * @return array<string, mixed>
     */
    public function resolve(People|Company $record, array $data, array $originals, string $errorPrefix = ''): array
    {
        if (EnrichmentGate::allowance($record->workspace_id) === 0 && ! Enrichment::query()->forRecord($record)->exists()) {
            return $data;
        }

        // The transaction holds the record lock even when there is no value row yet.
        $locked = $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
        $locked->setRelation('customAttributeValues', $locked->customAttributeValues()->with('customAttribute')->lockForUpdate()->get());

        foreach ($this->guarded($locked) as $key) {
            if (! Arr::has($data, $key) || ! isset($originals[$key])) {
                continue;
            }

            $draft = Arr::get($data, $key);
            $current = $this->current($locked, $key);
            $draftFingerprint = $this->fingerprint($locked, $key, $draft);
            $currentFingerprint = $this->fingerprint($locked, $key, $current);

            if ($originals[$key] === $draftFingerprint) {
                Arr::set($data, $key, $current);
            } elseif ($draftFingerprint !== $currentFingerprint && $originals[$key] !== $currentFingerprint) {
                throw ValidationException::withMessages([$errorPrefix.$key => __('enrichment::enrichment.edit_conflict')]);
            }
        }

        return $data;
    }

    /** @return list<string> */
    private function guarded(People|Company $record): array
    {
        $rows = Enrichment::query()->forRecord($record)->whereNotNull('written')->get();
        $written = $rows->flatMap(static fn (Enrichment $row): array => array_column($row->written ?? [], 'target'))->all();
        $mapped = $rows->flatMap(static fn (Enrichment $row): array => array_map(
            static fn (array $entry): string => "custom_attributes.{$entry['target']}",
            array_filter($row->written ?? [], static fn (array $entry): bool => in_array($entry['rule'] ?? null, ['mapped', 'ai'], true)),
        ))->all();

        return array_values(array_unique([...array_intersect_key(self::FORM_KEYS, array_flip(['linkedin', ...$written])), ...$mapped]));
    }

    private function current(People|Company $record, string $key): mixed
    {
        if (! str_starts_with($key, 'custom_attributes.')) {
            return $record->getAttribute($key);
        }

        $code = substr($key, strlen('custom_attributes.'));
        $field = $record->customAttributes()->active()->where('code', $code)->first();
        $value = $field ? $record->getCustomAttributeValue($field) : null;

        if ($value instanceof CarbonInterface) {
            return $value->toDateString();
        }

        return $code === 'linkedin' ? $value ?? [] : $value;
    }

    private function fingerprint(People|Company $record, string $key, mixed $value): string
    {
        $secret = hash_hkdf('sha256', Crypt::getKey(), 32, 'relaticle.enrichment.edit.v1');

        return hash_hmac('sha256', json_encode([$record->getKey(), $key, is_array($value) ? array_values($value) : $value], JSON_THROW_ON_ERROR), $secret);
    }
}
