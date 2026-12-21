<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Enums\CustomAttributes\CompanyField;
use App\Enums\CustomAttributes\PeopleField;
use App\Models\CustomAttribute;
use Relaticle\Enrichment\EnrichmentGate;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Jobs\EnrichNewRecord;
use Relaticle\Enrichment\Queries\UnseenRecordsQuery;
use Relaticle\ImportWizard\Events\CustomAttributeValuesImported;

final readonly class EnrichImportedRecords
{
    private const array INPUTS = [
        PeopleField::EMAILS->value, PeopleField::LINKEDIN->value, CompanyField::DOMAINS->value, CompanyField::LINKEDIN->value,
    ];

    public function __construct(private UnseenRecordsQuery $unseen) {}

    public function execute(CustomAttributeValuesImported $event): void
    {
        if (! EnrichmentGate::configured()) {
            return;
        }

        $written = [];
        foreach ($event->values as $value) {
            $written[$value['tenant_id']][$value['custom_attribute_id']][] = $value['entity_id'];
        }

        foreach ($written as $workspaceId => $byAttribute) {
            if (EnrichmentGate::allowance($workspaceId) > 0) {
                $this->queue($workspaceId, $byAttribute);
            }
        }
    }

    /** @param  array<string, list<string>>  $byAttribute */
    private function queue(string $workspaceId, array $byAttribute): void
    {
        $inputs = CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $workspaceId)
            ->whereKey(array_keys($byAttribute))->whereIn('code', self::INPUTS)
            ->pluck('entity_type', 'id');

        foreach (EnrichmentKind::lookups() as $kind) {
            $ids = array_values(array_unique(array_merge(...array_values(array_intersect_key(
                $byAttribute,
                $inputs->filter(static fn (mixed $entity): bool => $entity === $kind->entityType())->all(),
            )))));
            if ($ids === []) {
                continue;
            }

            // A record that already has a row was looked up, so a second import of it spends nothing.
            $unseen = $this->unseen->for($workspaceId, $kind)->whereIn(new ($kind->model())()->qualifyColumn('id'), $ids)->pluck('id')->map(strval(...))->all();
            foreach (array_chunk($unseen, RequestEnrichments::MAX_ITEMS) as $chunk) {
                dispatch(new EnrichNewRecord($kind, $chunk, $workspaceId))->afterCommit();
            }
        }
    }
}
