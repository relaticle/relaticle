<?php

declare(strict_types=1);

namespace App\Data;

use App\Support\IconPath;
use Spatie\LaravelData\Data;

final class QuickActionData extends Data
{
    public readonly string $icon;

    /**
     * @param  array<string, mixed>  $run
     * @param  list<string>  $keys
     * @param  'view'|'page'|null  $scope
     */
    public function __construct(
        public readonly string $id,
        public readonly string $group,
        public readonly string $label,
        string $icon,
        public readonly array $run,
        public readonly array $keys = [],
        public readonly ?string $scope = null,
    ) {
        $this->icon = IconPath::for($icon);
    }
}
