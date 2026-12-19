<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services\Tools;

use App\Enums\CrmEntity;
use App\Models\User;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Support\AttributeIcon;
use Relaticle\Chat\Support\WorkspaceMembersContext;

/**
 * Rebuilds a proposal item's display_data from a clean action_data record.
 *
 * Produces core rows (name/title + optional Account Owner for company),
 * carries forward read-only core rows the builder doesn't own from
 * existingFields, then appends custom-attribute rows via CustomAttributesDisplayFormatter.
 */
final readonly class ProposalDisplayBuilder
{
    public function __construct(
        private CustomAttributesDisplayFormatter $formatter,
        private AttributeIcon $icons,
    ) {}

    /**
     * @param  array<string, mixed>  $record  clean action_data (core keys + optional custom_attributes map)
     * @param  list<array<string, mixed>>  $existingFields  current display fields, to carry forward read-only core rows
     * @return array{title: string, summary: string, fields: list<array<string, mixed>>}
     */
    public function build(User $user, ProposalEntity $entity, array $record, array $existingFields): array
    {
        $nameValue = (string) ($record[$entity->titleKey()] ?? '');

        $coreRows = $this->buildCoreRows($entity, $nameValue, $record);
        $ownedLabels = [...array_map(fn (array $row): string => $row['label'], $coreRows), ...$entity->titleLabels()];
        $ownedCodes = array_map(fn (array $row): string => $row['code'], $coreRows);

        $customAttributes = is_array($record['custom_attributes'] ?? null) ? $record['custom_attributes'] : [];
        /** @var array<string, mixed> $customAttributes */
        $customRows = $this->formatter->format($user, $entity->value, $customAttributes, null);
        $customLabels = array_map(fn (array $row): string => (string) $row['label'], $customRows);

        // The builder owns core rows AND re-derives every custom-attribute row fresh, so a
        // carried row whose label matches either would duplicate it. Stored display rows
        // built by Create*Tool::buildRecordDisplay carry no `type` key, so label matching
        // (not the `type` heuristic) is what prevents the double-render.
        $carried = $this->carryForwardRows($existingFields, array_merge($ownedLabels, $customLabels), $ownedCodes, CrmEntity::tryFrom($entity->value) instanceof CrmEntity);

        return [
            'title' => $entity->createTitle(),
            'summary' => $entity->createSummary($nameValue),
            'fields' => array_values($this->icons->rows($entity, (string) $user->currentWorkspace->getKey(), array_merge($coreRows, $carried, $customRows))),
        ];
    }

    /**
     * @param  array<string, mixed>  $record
     * @return list<array{label: string, code: string, value: string}>
     */
    private function buildCoreRows(ProposalEntity $entity, string $nameValue, array $record): array
    {
        $rows = [
            ['label' => $entity->titleLabel(), 'code' => $entity->titleKey(), 'value' => $nameValue],
        ];

        if ($entity === ProposalEntity::Company) {
            $ownerId = $record['account_owner_id'] ?? null;

            if (is_string($ownerId) && $ownerId !== '') {
                $rows[] = [
                    'label' => __('Account Owner'),
                    'code' => 'account_owner_id',
                    'value' => WorkspaceMembersContext::nameOf($ownerId) ?? $ownerId,
                ];
            }
        }

        return $rows;
    }

    /**
     * Keep rows from existingFields that:
     * - have a 'label' key
     * - whose label is not already produced by the builder, i.e. not a core row and not
     *   a re-derived custom-attribute row (not in $reservedLabels)
     * - do NOT have a 'type' key when the entity carries custom attributes (defensive: a custom-attribute
     *   row always carries type; a saved view or custom attribute card keeps its typed rows)
     *
     * @param  list<array<string, mixed>>  $existingFields
     * @param  list<string>  $reservedLabels
     * @param  list<string>  $reservedCodes
     * @return list<array<string, mixed>>
     */
    private function carryForwardRows(array $existingFields, array $reservedLabels, array $reservedCodes, bool $derivesTypedRows): array
    {
        $carried = [];

        foreach ($existingFields as $row) {
            if (! isset($row['label'])) {
                continue;
            }

            if (in_array($row['label'], $reservedLabels, true) || in_array($row['code'] ?? null, $reservedCodes, true)) {
                continue;
            }

            if ($derivesTypedRows && array_key_exists('type', $row)) {
                continue;
            }

            $carried[] = $row;
        }

        return $carried;
    }
}
