<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Data\EnrichmentSettings;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Locales;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\EnrichmentGate;
use Relaticle\Enrichment\Enums\EnrichmentField;
use Relaticle\Enrichment\Enums\EnrichmentKind;

final readonly class AddDefaultEnrichedAttributes
{
    public function __construct(private AddEnrichedAttribute $add) {}

    /** @param list<EnrichmentKind> $kinds */
    public function execute(string $workspaceId, array $kinds): void
    {
        if ($kinds === [] || $this->recorded($workspaceId, $kinds) || EnrichmentGate::allowance($workspaceId) <= 0) {
            return;
        }

        DB::transaction(function () use ($workspaceId, $kinds): void {
            $workspace = Workspace::query()->whereKey($workspaceId)->lockForUpdate()->first();
            $owner = $workspace?->owner;
            if (! $workspace instanceof Workspace || ! $owner instanceof User) {
                return;
            }

            // The owner may manage attributes, so a member who cannot still gets the defaults, named in the owner's language.
            $owner->setRelation('currentWorkspace', $workspace);
            $added = $workspace->enrichment_settings->addedFields;
            $considered = Locales::within($owner->effectiveLocale(), fn (): array => array_merge(...array_map(
                fn (EnrichmentKind $kind): array => $this->addMissing($owner, $kind, $added),
                $kinds,
            )));

            if ($considered !== []) {
                $workspace->update(['enrichment_settings' => EnrichmentSettings::from([
                    ...$workspace->enrichment_settings->toArray(), 'added_fields' => [...$added, ...$considered],
                ])]);
            }
        });
    }

    /** @param list<EnrichmentKind> $kinds */
    private function recorded(string $workspaceId, array $kinds): bool
    {
        $settings = Workspace::query()->whereKey($workspaceId)->value('enrichment_settings');
        $added = $settings instanceof EnrichmentSettings ? $settings->addedFields : [];
        foreach ($kinds as $kind) {
            foreach (EnrichmentField::defaults($kind) as $field) {
                if (! in_array($this->key($kind, $field), $added, true)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function key(EnrichmentKind $kind, EnrichmentField $field): string
    {
        return "{$kind->value}:{$field->value}";
    }

    /**
     * @param  list<string>  $added
     * @return list<string>
     */
    private function addMissing(User $owner, EnrichmentKind $kind, array $added): array
    {
        $attributes = CustomAttribute::query()->withoutGlobalScopes()
            ->where('tenant_id', $owner->currentWorkspace?->getKey())->where('entity_type', $kind->entityType())->get();
        $mapped = $attributes->map(static fn (CustomAttribute $attribute): ?EnrichmentField => AutofillSetting::fromAdditional($attribute->settings->additional)->enrichedFrom());
        $names = $attributes->map(static fn (CustomAttribute $attribute): string => mb_strtolower((string) $attribute->name));

        $considered = [];
        foreach (EnrichmentField::defaults($kind) as $field) {
            $key = $this->key($kind, $field);
            if (in_array($key, $added, true)) {
                continue;
            }

            $labels = [mb_strtolower($field->label()), mb_strtolower($field->label((string) config('app.fallback_locale')))];
            if ($mapped->containsStrict($field) || $names->intersect($labels)->isNotEmpty()) {
                $considered[] = $key;

                continue;
            }

            try {
                // A savepoint, so a refused insert leaves the lock and the other defaults standing.
                DB::transaction(fn (): CustomAttribute => $this->add->execute($owner, $kind, $field));
                $considered[] = $key;
            } catch (ValidationException|UniqueConstraintViolationException) {
                // The attribute cap, or a member adding the same attribute this moment, leaves the field to a later run.
            }
        }

        return $considered;
    }
}
