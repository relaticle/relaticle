<?php

declare(strict_types=1);

namespace App\Domain\Records\Data;

use App\Domain\Records\Enums\CellKind;
use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;

final readonly class TableColumn
{
    public const int DEFAULT_WIDTH = 180;

    public function __construct(
        public string $name,
        public string $label,
        public string $icon,
        public CellKind $kind,
        public bool $isSortable = true,
        public bool $isHideable = true,
        public bool $isHidden = false,
        public int $width = self::DEFAULT_WIDTH,
        public ?CustomAttribute $attribute = null,
    ) {}

    public static function forAttribute(CustomAttribute $attribute): self
    {
        $type = CustomAttributeType::from($attribute->type);

        return new self(
            name: $attribute->getFieldName(),
            label: $attribute->name,
            icon: $attribute->typeIcon(),
            kind: CellKind::forAttribute($type),
            isSortable: CellKind::isSortable($type) && ! $attribute->settings->encrypted,
            width: in_array($type, [CustomAttributeType::EMAIL, CustomAttributeType::RECORD, CustomAttributeType::RELATIONSHIP], true) ? 200 : self::DEFAULT_WIDTH,
            attribute: $attribute,
        );
    }
}
