<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use App\Onboarding\FieldOptionRows;
use App\Support\CustomAttributes\CustomAttributeSchemaCache;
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
        if (! EnrichmentGate::configured()) {
            return 0;
        }

        $attributes = $this->attributes($workspace);
        if (($this->pending($attributes, $workspace) === [] && $this->unlocked($attributes) === []) || EnrichmentGate::allowance($workspace->getKey()) <= 0) {
            return 0;
        }

        $changed = DB::transaction(function () use ($workspace): int {
            Workspace::query()->whereKey($workspace->getKey())->lockForUpdate()->first();
            $attributes = $this->attributes($workspace);
            $changed = 0;
            foreach ($this->pending($attributes, $workspace) as [$enriched, $adoptable, $locale]) {
                if ($adoptable instanceof CustomAttribute) {
                    $changed += $this->adopt($adoptable, $enriched) ? 1 : 0;

                    continue;
                }

                $this->insert($workspace, $enriched, $locale);
                $changed++;
            }

            // The attributes a lookup writes, such as LinkedIn, are locked with the set.
            foreach ($this->unlocked($attributes) as $attribute) {
                $changed += $attribute->forceFill(['system_defined' => true])->saveQuietly() ? 1 : 0;
            }

            if ($changed > 0) {
                $this->reorder($workspace);
            }

            return $changed;
        });

        if ($changed > 0) {
            DB::afterCommit(static function () use ($workspace): void {
                CustomAttributeSchemaCache::forgetTenant($workspace->getKey());
            });
        }

        if ($changed > 0 && Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->getKey())->whereNotNull('profile')->exists()) {
            dispatch(new FillEnrichedAttributes($workspace->getKey()))->afterCommit();
        }

        return $changed;
    }

    /** @return Collection<int, CustomAttribute> */
    private function attributes(Workspace $workspace): Collection
    {
        // The owner's locale rides along, so a settled workspace costs this one query.
        return CustomAttribute::query()->withoutGlobalScopes()
            ->where('tenant_id', $workspace->getKey())
            ->whereIn('entity_type', array_unique(array_map(static fn (EnrichedAttribute $enriched): string => $enriched->entityType(), EnrichedAttribute::cases())))
            ->addSelect(['owner_locale' => User::query()->select('locale')->whereKey($workspace->user_id)])
            ->orderBy('sort_order')->get()->toBase();
    }

    /**
     * @param  Collection<int, CustomAttribute>  $attributes
     * @return list<array{EnrichedAttribute, CustomAttribute|null, string}>
     */
    private function pending(Collection $attributes, Workspace $workspace): array
    {
        $locale = $this->locale($attributes, $workspace);
        $pending = [];
        foreach (EnrichedAttribute::cases() as $enriched) {
            $own = $attributes->where('entity_type', $enriched->entityType());
            $adoptable = $this->adoptable($own, $enriched);
            // A member's attribute holding the code or the name settles it as skipped.
            if ($adoptable instanceof CustomAttribute || $this->free($own, $enriched, $locale)) {
                $pending[] = [$enriched, $adoptable, $locale];
            }
        }

        return $pending;
    }

    /** @param Collection<int, CustomAttribute> $attributes */
    private function locale(Collection $attributes, Workspace $workspace): string
    {
        $first = $attributes->first();
        $owner = $first instanceof CustomAttribute ? new User()->forceFill(['locale' => $first->getAttribute('owner_locale')]) : $workspace->owner()->first();

        return $owner instanceof User ? $owner->effectiveLocale() : (string) config('app.default_locale');
    }

    /**
     * @param  Collection<int, CustomAttribute>  $attributes
     * @return list<CustomAttribute>
     */
    private function unlocked(Collection $attributes): array
    {
        return array_values($attributes->filter(static fn (CustomAttribute $attribute): bool => ! $attribute->isSystemDefined() && EnrichedAttribute::written($attribute))->all());
    }

    // Built-in system attributes first, then the enriched set in its own order, then the members' attributes as they had them.
    private function reorder(Workspace $workspace): void
    {
        $all = CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $workspace->getKey())
            ->whereIn('entity_type', array_unique(array_map(static fn (EnrichedAttribute $enriched): string => $enriched->entityType(), EnrichedAttribute::cases())))
            ->orderBy('sort_order')->orderBy('code')
            ->get(['id', 'entity_type', 'code', 'system_defined', 'sort_order']);
        foreach ($all->groupBy('entity_type') as $entityType => $current) {
            $set = array_map(static fn (EnrichedAttribute $enriched): string => $enriched->code(), EnrichedAttribute::of((string) $entityType));
            $inSet = static fn (CustomAttribute $attribute): bool => $attribute->isSystemDefined() && in_array($attribute->code, $set, true);
            $ordered = [
                ...$current->filter(static fn (CustomAttribute $attribute): bool => $attribute->isSystemDefined() && ! $inSet($attribute)),
                ...array_filter(array_map(static fn (string $code): ?CustomAttribute => $current->first(static fn (CustomAttribute $attribute): bool => $inSet($attribute) && $attribute->code === $code), $set)),
                ...$current->reject(static fn (CustomAttribute $attribute): bool => $attribute->isSystemDefined()),
            ];
            foreach ($ordered as $index => $attribute) {
                if ($attribute->sort_order !== $index) {
                    CustomAttribute::query()->withoutGlobalScopes()->whereKey($attribute->getKey())->update(['sort_order' => $index]);
                }
            }
        }
    }

    /** @param Collection<int, CustomAttribute> $own */
    private function adoptable(Collection $own, EnrichedAttribute $enriched): ?CustomAttribute
    {
        $candidate = $own->firstWhere('code', $enriched->code())
            ?? $own->first(fn (CustomAttribute $attribute): bool => $attribute->type === $enriched->type()->value && $this->mapsTo($attribute, $enriched));

        return $candidate instanceof CustomAttribute && ! $candidate->isSystemDefined()
            && $candidate->type === $enriched->type()->value && $this->mapsTo($candidate, $enriched) ? $candidate : null;
    }

    /** @param Collection<int, CustomAttribute> $own */
    private function free(Collection $own, EnrichedAttribute $enriched, string $locale): bool
    {
        $name = mb_strtolower($enriched->label($locale));

        return $own->doesntContain(static fn (CustomAttribute $attribute): bool => $attribute->code === $enriched->code() || mb_strtolower((string) $attribute->name) === $name);
    }

    private function mapsTo(CustomAttribute $attribute, EnrichedAttribute $enriched): bool
    {
        $mapping = $attribute->settings->additional[self::MAPPING] ?? null;

        return is_array($mapping) && ($mapping['mode'] ?? null) === 'enrichment' && ($mapping['field'] ?? null) === $enriched->field()->value;
    }

    private function adopt(CustomAttribute $attribute, EnrichedAttribute $enriched): bool
    {
        $settings = $attribute->settings->toArray();

        // Quietly, as the workspace's other system attributes were seeded: nobody edited the attribute.
        return $attribute->forceFill([
            'code' => $enriched->code(),
            'system_defined' => true,
            'settings' => CustomAttributeSettingsData::from([...$settings, 'additional' => Arr::except($settings['additional'], self::MAPPING)]),
        ])->saveQuietly();
    }

    private function insert(Workspace $workspace, EnrichedAttribute $enriched, string $locale): void
    {
        $now = now();
        $attribute = new CustomAttribute;
        $row = $attribute->forceFill([
            'id' => $attribute->newUniqueId(),
            'tenant_id' => $workspace->getKey(),
            'entity_type' => $enriched->entityType(),
            'code' => $enriched->code(),
            'name' => $enriched->label($locale),
            'type' => $enriched->type()->value,
            'sort_order' => 0,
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
    }
}
