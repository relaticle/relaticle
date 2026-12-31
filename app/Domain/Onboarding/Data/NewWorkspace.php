<?php

declare(strict_types=1);

namespace App\Domain\Onboarding\Data;

use Symfony\Component\HttpFoundation\File\File;

final readonly class NewWorkspace
{
    /**
     * @param  array<string, mixed>  $attributes  the name, and how its owner heard of us
     * @param  bool  $isHandleDerived  whether the handle still follows the name
     * @param  bool  $isFirstRun  whether its owner had no workspace when the form was opened
     */
    public function __construct(
        public array $attributes,
        public string $handle,
        public bool $isHandleDerived,
        public bool $isFirstRun,
        public ?string $userName = null,
        public ?File $logo = null,
    ) {}
}
