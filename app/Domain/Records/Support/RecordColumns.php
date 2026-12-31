<?php

declare(strict_types=1);

namespace App\Domain\Records\Support;

use App\Domain\Records\Data\TableColumn;
use App\Domain\Records\Enums\CellKind;
use App\Enums\CrmEntity;
use App\Models\CustomAttribute;
use App\Models\Workspace;
use App\Services\FilterBar\FilterFieldCatalog;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;

final readonly class RecordColumns
{
    public function __construct(private WorkspaceCustomAttributes $attributes) {}

    /**
     * @return array<string, TableColumn>
     */
    public function for(CrmEntity $entity, Workspace $workspace): array
    {
        $columns = [
            ...$this->builtIn($entity),
            ...$this->attributes->forEntity($workspace, $entity->value)
                ->filter(static fn (CustomAttribute $attribute): bool => $attribute->active && $attribute->typeData->tableColumn !== null)
                ->map(TableColumn::forAttribute(...))
                ->all(),
        ];

        return array_column($columns, null, 'name');
    }

    /**
     * @return list<TableColumn>
     */
    private function builtIn(CrmEntity $entity): array
    {
        $column = static fn (string $name, string $label, CellKind $kind, bool $isHideable = true, bool $isHidden = false, bool $isSortable = true): TableColumn => new TableColumn(
            name: $name,
            label: __(str_contains($label, '/') ? $label : "{$entity->words()}.fields.{$label}.label"),
            icon: FilterFieldCatalog::columnIcon($name),
            kind: $kind,
            isSortable: $isSortable,
            isHideable: $isHideable,
            isHidden: $isHidden,
        );

        return match ($entity) {
            CrmEntity::Company => [
                $column('name', 'name', CellKind::Title, isHideable: false),
                $column('accountOwner.name', 'account_owner', CellKind::Member),
                $column('creator.name', 'created_by', CellKind::Text),
                $column('deleted_at', 'deleted_at', CellKind::DateTime, isHidden: true),
                $column('created_at', 'created_at', CellKind::DateTime),
                $column('updated_at', 'updated_at', CellKind::Ago),
            ],
            CrmEntity::People => [
                $column('name', 'name', CellKind::Title, isHideable: false),
                $column('company.name', 'company', CellKind::Records, isHideable: false),
                $column('creator.name', 'creator', CellKind::Text),
                $column('created_at', 'created_at', CellKind::DateTime, isHidden: true),
                $column('updated_at', 'updated_at', CellKind::DateTime, isHidden: true),
                $column('deleted_at', 'deleted_at', CellKind::DateTime, isHidden: true),
            ],
            CrmEntity::Opportunity => [
                $column('name', 'filament/panel.tables.views.name', CellKind::Title, isHideable: false),
                $column('creator.name', 'creator', CellKind::Text),
                $column('deleted_at', 'deleted_at', CellKind::DateTime, isHidden: true),
                $column('created_at', 'created_at', CellKind::DateTime, isHidden: true),
                $column('updated_at', 'updated_at', CellKind::DateTime, isHidden: true),
            ],
            CrmEntity::Task => [
                $column('title', 'title', CellKind::Title, isHideable: false),
                $column('relations', 'filament/components/linked-records.label', CellKind::Linked, isSortable: false),
                $column('assignees.name', 'assignees', CellKind::Linked, isHidden: true, isSortable: false),
                $column('creator.name', 'creator', CellKind::Text),
                $column('created_at', 'created_at', CellKind::DateTime, isHidden: true),
                $column('updated_at', 'updated_at', CellKind::DateTime, isHidden: true),
                $column('deleted_at', 'deleted_at', CellKind::DateTime, isHidden: true),
            ],
            CrmEntity::Note => [
                $column('title', 'title', CellKind::Title, isHideable: false),
                $column('relations', 'filament/components/linked-records.label', CellKind::Linked, isSortable: false),
                $column('creator.name', 'creator', CellKind::Text),
                $column('deleted_at', 'deleted_at', CellKind::DateTime, isHidden: true),
                $column('created_at', 'created_at', CellKind::DateTime),
                $column('updated_at', 'updated_at', CellKind::DateTime, isHidden: true),
            ],
        };
    }
}
