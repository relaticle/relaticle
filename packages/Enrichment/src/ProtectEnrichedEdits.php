<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use App\Enums\CrmEntity;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Models\Enrichment;

final class ProtectEnrichedEdits
{
    private const array FORM_KEYS = [
        'linkedin' => 'custom_attributes.linkedin',
        'job_title' => 'custom_attributes.job_title',
        'name' => 'name',
        'company' => 'company_id',
    ];

    public static function register(): void
    {
        EditAction::configureUsing(static function (EditAction $action): void {
            $action
                ->afterFormFilled(static function (EditAction $action, HasActions $livewire, mixed $record): void {
                    if (! $record instanceof People || $record->workspace_id !== Filament::getTenant()?->getKey()) {
                        return;
                    }

                    $draft = $action->getRawData();
                    $originals = [];
                    foreach (self::FORM_KEYS as $key) {
                        if (Arr::has($draft, $key)) {
                            $originals[$key] = self::fingerprint($record, $key, Arr::get($draft, $key));
                        }
                    }

                    $livewire->mergeMountedActionArguments(['enrichedOriginals' => $originals]);
                })
                ->mutateDataUsing(self::resolveConflicts(...));
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function resolveConflicts(EditAction $action, mixed $record, array $data): array
    {
        // Removal stays offered while enrichment is off, so a record with a row keeps its guard then too.
        if (! $record instanceof People
            || (EnrichmentGate::allowance($record->workspace_id) === 0 && ! Enrichment::query()->forRecord($record)->exists())) {
            return $data;
        }

        // The panel's edit transaction holds the person lock even when there is no value row yet.
        $person = People::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
        $person->setRelation('customAttributeValues', $person->customAttributeValues()->with('customAttribute')->lockForUpdate()->get());
        $originals = $action->getArguments()['enrichedOriginals'] ?? [];

        foreach (self::guarded($person) as $key) {
            if (! Arr::has($data, $key) || ! is_array($originals) || ! isset($originals[$key])) {
                continue;
            }

            $draft = Arr::get($data, $key);
            $current = self::current($person, $key);
            if ($originals[$key] === self::fingerprint($person, $key, $draft)) {
                Arr::set($data, $key, $current);
            } elseif ($draft !== $current && $originals[$key] !== self::fingerprint($person, $key, $current)) {
                throw ValidationException::withMessages([
                    "mountedActions.{$action->getNestingIndex()}.data.{$key}" => __('enrichment::enrichment.edit_conflict'),
                ]);
            }
        }

        return $data;
    }

    /** @return list<string> */
    private static function guarded(People $person): array
    {
        $written = Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $person->workspace_id)
            ->where('record_type', CrmEntity::People->value)
            ->where('record_id', $person->getKey())
            ->where(static fn (Builder $held): Builder => $held->whereNotNull('written')->orWhere('status', EnrichmentStatus::Restricted))
            ->get()
            // Removal clears the written list, so a restricted row guards every field an open form could write back.
            ->flatMap(static fn (Enrichment $row): array => $row->status === EnrichmentStatus::Restricted
                ? array_keys(self::FORM_KEYS)
                : array_column($row->written ?? [], 'target'))
            ->all();

        return array_values(array_intersect_key(self::FORM_KEYS, array_flip(['linkedin', ...$written])));
    }

    private static function current(People $person, string $key): mixed
    {
        if (! str_starts_with($key, 'custom_attributes.')) {
            return $person->getAttribute($key);
        }

        $code = substr($key, strlen('custom_attributes.'));
        $field = $person->customAttributes()->active()->where('code', $code)->first();
        $value = $field ? $person->getCustomAttributeValue($field) : null;

        return $code === 'linkedin' ? $value ?? [] : $value;
    }

    private static function fingerprint(People $person, string $key, mixed $value): string
    {
        $secret = hash_hkdf('sha256', Crypt::getKey(), 32, 'relaticle.enrichment.edit.v1');

        return hash_hmac('sha256', json_encode([$person->getKey(), $key, is_array($value) ? array_values($value) : $value], JSON_THROW_ON_ERROR), $secret);
    }
}
