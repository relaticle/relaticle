<?php

declare(strict_types=1);

namespace App\Services\Companies;

use App\Data\TableColumn;
use App\Enums\CellKind;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Filament\Tables\FilterBar\FilterFieldCatalog;
use App\Models\CustomAttribute;
use App\Models\Workspace;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;

final readonly class CompanyColumns
{
    public const string TITLE = 'name';

    public function __construct(private WorkspaceCustomAttributes $attributes) {}

    /**
     * @return array<string, TableColumn>
     */
    public function for(Workspace $workspace): array
    {
        $columns = [
            ...$this->builtIn(),
            ...$this->attributes->forEntity($workspace, CrmEntity::Company->value)
                ->filter(static fn (CustomAttribute $attribute): bool => $attribute->active && $attribute->typeData->tableColumn !== null)
                ->map($this->attributeColumn(...))
                ->all(),
        ];

        return array_column($columns, null, 'name');
    }

    /**
     * @return list<TableColumn>
     */
    private function builtIn(): array
    {
        $column = static fn (string $name, string $label, CellKind $kind, bool $isHidden = false): TableColumn => new TableColumn(
            name: $name,
            label: __("filament/resources/company.fields.{$label}.label"),
            icon: FilterFieldCatalog::columnIcon($name),
            kind: $kind,
            isHideable: $name !== self::TITLE,
            isHidden: $isHidden,
        );

        return [
            $column(self::TITLE, 'name', CellKind::Title),
            $column('accountOwner.name', 'account_owner', CellKind::Member),
            $column('creator.name', 'created_by', CellKind::Text),
            $column('deleted_at', 'deleted_at', CellKind::DateTime, isHidden: true),
            $column('created_at', 'created_at', CellKind::DateTime),
            $column('updated_at', 'updated_at', CellKind::Ago),
        ];
    }

    private function attributeColumn(CustomAttribute $attribute): TableColumn
    {
        $type = CustomAttributeType::from($attribute->type);

        return new TableColumn(
            name: $attribute->getFieldName(),
            label: $attribute->name,
            icon: $attribute->typeIcon(),
            kind: CellKind::forAttribute($type),
            isSortable: CellKind::isSortable($type) && ! $attribute->settings->encrypted,
            width: in_array($type, [CustomAttributeType::EMAIL, CustomAttributeType::RECORD, CustomAttributeType::RELATIONSHIP], true) ? 200 : TableColumn::DEFAULT_WIDTH,
            attribute: $attribute,
        );
    }
}
