<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Data;

final readonly class ChangedValue
{
    public function __construct(public ?string $error, public ValidationState $state) {}
}
