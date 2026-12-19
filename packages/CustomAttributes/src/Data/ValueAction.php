<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Data;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class ValueAction
{
    /**
     * @param  Closure(): string  $label
     * @param  Closure(): string  $hoverLabel
     * @param  Closure(): string  $settingsLabel
     * @param  Closure(): string  $pendingLabel
     * @param  Closure(CustomAttribute): bool  $applies
     * @param  Closure(): bool  $authorized
     * @param  Closure(): bool  $configurable
     * @param  Closure(CustomAttribute, list<Model>): list<string>  $run
     * @param  Closure(CustomAttribute, list<string>): list<string>  $pending
     */
    public function __construct(
        public string $name,
        public string $icon,
        public Closure $label,
        public Closure $hoverLabel,
        public Closure $settingsLabel,
        public Closure $pendingLabel,
        public Closure $applies,
        public Closure $authorized,
        public Closure $configurable,
        public Closure $run,
        public Closure $pending,
        public string $columnAction,
        public string $settingsAction,
    ) {}
}
