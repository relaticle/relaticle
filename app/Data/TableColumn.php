<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\CellKind;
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
}
