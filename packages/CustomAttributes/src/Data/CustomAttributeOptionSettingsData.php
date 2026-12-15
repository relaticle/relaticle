<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Data;

use Spatie\LaravelData\Attributes\MapName;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapName(SnakeCaseMapper::class)]
class CustomAttributeOptionSettingsData extends Data
{
    public function __construct(
        public ?string $color = null,
        public ?OptionCategory $category = null,
    ) {}
}
