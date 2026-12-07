<?php

declare(strict_types=1);

namespace App\Data;

use Relaticle\CustomAttributes\Data\CustomFieldOptionSettingsData;
use Relaticle\CustomAttributes\Enums\OptionCategory;

final class StageOptionSettings extends CustomFieldOptionSettingsData
{
    public function __construct(
        ?string $color = null,
        public ?bool $celebrate = null,
        ?OptionCategory $category = null,
    ) {
        parent::__construct($color, $category);
    }
}
