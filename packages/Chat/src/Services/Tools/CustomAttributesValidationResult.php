<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services\Tools;

final readonly class CustomAttributesValidationResult
{
    /**
     * @param  array<string, mixed>  $cleanFields
     */
    public function __construct(
        public array $cleanFields,
        public ?string $error,
    ) {}
}
