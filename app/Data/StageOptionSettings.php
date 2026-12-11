<?php

declare(strict_types=1);

namespace App\Data;

use Relaticle\CustomAttributes\Data\CustomAttributeOptionSettingsData;
use Relaticle\CustomAttributes\Enums\OptionCategory;

final class StageOptionSettings extends CustomAttributeOptionSettingsData
{
    public function __construct(
        ?string $color = null,
        public ?bool $celebrate = null,
        ?OptionCategory $category = null,
    ) {
        parent::__construct($color, $category);
    }
}
