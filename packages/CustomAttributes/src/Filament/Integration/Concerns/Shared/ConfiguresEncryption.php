<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Concerns\Shared;

use Relaticle\CustomAttributes\Models\CustomAttribute;

trait ConfiguresEncryption
{
    /**
     * Check if a field is encrypted.
     */
    protected function isEncrypted(CustomAttribute $customAttribute): bool
    {
        return $customAttribute->settings->encrypted ?? false;
    }

    /**
     * Check if a field is not encrypted.
     */
    protected function isNotEncrypted(CustomAttribute $customAttribute): bool
    {
        return ! $this->isEncrypted($customAttribute);
    }
}
