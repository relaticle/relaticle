<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Data\EnrichmentSettings;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Locales;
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
        if ($kinds === [] || EnrichmentGate::allowance($workspaceId) <= 0) {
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
            $key = "{$kind->value}:{$field->value}";
            if (in_array($key, $added, true)) {
                continue;
            }

            if ($mapped->containsStrict($field) || $names->containsStrict(mb_strtolower($field->label()))) {
                $considered[] = $key;

                continue;
            }

            try {
                $this->add->execute($owner, $kind, $field);
                $considered[] = $key;
            } catch (ValidationException) {
                // A refusal such as the attribute cap leaves the field to try on a later run.
            }
        }

        return $considered;
    }
}
