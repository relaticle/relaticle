<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Data;

use Relaticle\CustomAttributes\Enums\DescriptionPosition;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapName(SnakeCaseMapper::class)]
final class CustomFieldSettingsData extends Data
{
    public function __construct(
        public bool $visible_in_list = true,
        public bool $list_toggleable_hidden = false,
        public bool $visible_in_view = true,
        public bool $searchable = false,
        public bool $encrypted = false,
        public bool $enable_option_colors = false,
        public bool $allow_multiple = false,
        public int $max_values = 1,
        public bool $unique_per_entity_type = false,
        public ?string $description = null,
        public ?DescriptionPosition $descriptionPosition = null,
        public array $additional = [],
    ) {}
}
