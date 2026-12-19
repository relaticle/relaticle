<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use App\Onboarding\FieldOptionRows;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\Enrichment\EnrichmentGate;
use Relaticle\Enrichment\Enums\EnrichedAttribute;
use Relaticle\Enrichment\Jobs\FillEnrichedAttributes;
use Relaticle\Enrichment\Models\Enrichment;

final readonly class CreateEnrichedAttributes
{
    // The settings key the retired "From enrichment" choice stored, read only to adopt what it mapped.
    private const string MAPPING = 'autofill';

    public function execute(Workspace $workspace): int
    {
        if (EnrichmentGate::allowance($workspace->getKey()) <= 0 || $this->complete($workspace)) {
            return 0;
        }

        $changed = DB::transaction(function () use ($workspace): int {
            Workspace::query()->whereKey($workspace->getKey())->lockForUpdate()->first();
            $owner = $workspace->owner()->first();
            $locale = $owner instanceof User ? $owner->effectiveLocale() : (string) config('app.default_locale');

            return Locales::within($locale, fn (): int => array_sum(array_map(
                fn (EnrichedAttribute $enriched): int => $this->ensure($workspace, $enriched) ? 1 : 0,
                EnrichedAttribute::cases(),
            )));
        });

        if ($changed > 0 && Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->getKey())->whereNotNull('profile')->exists()) {
            dispatch(new FillEnrichedAttributes($workspace->getKey()))->afterCommit();
        }

        return $changed;
    }

    private function complete(Workspace $workspace): bool
    {
        $present = CustomAttribute::query()->withoutGlobalScopes()
            ->where('tenant_id', $workspace->getKey())->where('system_defined', true)
            ->where(static function (Builder $query): void {
                foreach (EnrichedAttribute::cases() as $enriched) {
                    $query->orWhere(static fn (Builder $pair): Builder => $pair->where('entity_type', $enriched->entityType())->where('code', $enriched->code()));
                }
            })
            ->count();

        return $present === count(EnrichedAttribute::cases());
    }

    private function ensure(Workspace $workspace, EnrichedAttribute $enriched): bool
    {
        $existing = $this->existing($workspace, $enriched->entityType());
        $taken = $existing->firstWhere('code', $enriched->code());
        if ($taken instanceof CustomAttribute) {
            return ! $taken->isSystemDefined() && $taken->type === $enriched->type()->value && $this->adopt($taken, $enriched);
        }

        $mapped = $existing->first(fn (CustomAttribute $attribute): bool => $attribute->type === $enriched->type()->value && $this->mapsTo($attribute, $enriched));

        return $mapped instanceof CustomAttribute ? $this->adopt($mapped, $enriched) : $this->insert($workspace, $enriched, $existing);
    }

    /** @return Collection<int, CustomAttribute> */
    private function existing(Workspace $workspace, string $entityType): Collection
    {
        return CustomAttribute::query()->withoutGlobalScopes()
            ->where('tenant_id', $workspace->getKey())->where('entity_type', $entityType)
            ->orderBy('sort_order')->get()->toBase();
    }

    private function mapsTo(CustomAttribute $attribute, EnrichedAttribute $enriched): bool
    {
        $mapping = $attribute->settings->additional[self::MAPPING] ?? null;

        return is_array($mapping) && ($mapping['mode'] ?? null) === 'enrichment' && ($mapping['field'] ?? null) === $enriched->field()->value;
    }

    private function adopt(CustomAttribute $attribute, EnrichedAttribute $enriched): bool
    {
        $settings = $attribute->settings->toArray();
        $additional = $this->mapsTo($attribute, $enriched) ? Arr::except($settings['additional'], self::MAPPING) : $settings['additional'];

        // Quietly, as the workspace's other system attributes were seeded: nobody edited the attribute.
        return $attribute->forceFill([
            'code' => $enriched->code(),
            'system_defined' => true,
            'active' => true,
            'settings' => CustomAttributeSettingsData::from([...$settings, 'additional' => $additional]),
        ])->saveQuietly();
    }

    /** @param Collection<int, CustomAttribute> $existing */
    private function insert(Workspace $workspace, EnrichedAttribute $enriched, Collection $existing): bool
    {
        // A member's own attribute already holds the name, and names stay unique per record type.
        if ($existing->contains(static fn (CustomAttribute $attribute): bool => mb_strtolower((string) $attribute->name) === mb_strtolower($enriched->label()))) {
            return false;
        }

        $now = now();
        $attribute = new CustomAttribute;
        $row = $attribute->forceFill([
            'id' => $attribute->newUniqueId(),
            'tenant_id' => $workspace->getKey(),
            'entity_type' => $enriched->entityType(),
            'code' => $enriched->code(),
            'name' => $enriched->label(),
            'type' => $enriched->type()->value,
            'sort_order' => (int) $existing->max('sort_order') + 1,
            'active' => true,
            'system_defined' => true,
            'settings' => new CustomAttributeSettingsData,
            'created_at' => $now,
            'updated_at' => $now,
        ])->getAttributes();

        CustomAttribute::query()->insert($row);
        CustomAttributeOption::query()->insert(FieldOptionRows::build(
            (string) $workspace->getKey(), $row['id'], $enriched->type()->value, $enriched->options(), [], [], $now,
        ));

        return true;
    }
}
