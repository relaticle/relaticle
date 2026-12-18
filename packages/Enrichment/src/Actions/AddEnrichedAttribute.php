<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Enums\WorkspaceCapability;
use App\Models\CustomAttribute;
use App\Models\User;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\EnrichmentGate;
use Relaticle\Enrichment\Enums\AutofillMode;
use Relaticle\Enrichment\Enums\EnrichmentField;
use Relaticle\Enrichment\Enums\EnrichmentKind;

final readonly class AddEnrichedAttribute
{
    public function __construct(private CreateCustomAttribute $create) {}

    public function execute(User $user, EnrichmentKind $kind, EnrichmentField $field): CustomAttribute
    {
        $workspace = $user->currentWorkspace?->getKey();
        abort_unless(
            is_string($workspace) && $user->hasWorkspaceCapability($workspace, WorkspaceCapability::FieldsManage) && EnrichmentGate::allowance($workspace, $user) > 0,
            403,
        );
        abort_unless(in_array($field, EnrichmentField::of($kind), true), 422);

        $options = array_map(static fn (string $name): array => ['name' => $name], $field->options());

        return $this->create->execute($user, [
            'entity_type' => $kind->entityType(),
            'type' => $field->attributeTypes()[0]->value,
            'name' => $field->label(),
            ...($options === [] ? [] : ['options' => $options]),
            'settings' => [AutofillSetting::KEY => new AutofillSetting(AutofillMode::Enrichment, $field)->stored()],
        ]);
    }
}
