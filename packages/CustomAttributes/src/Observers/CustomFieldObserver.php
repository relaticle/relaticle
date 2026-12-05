<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Observers;

use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\Services\Visibility\BackendVisibilityService;
use RuntimeException;

final class CustomFieldObserver
{
    /**
     * Prevent modification of protected attributes on system-defined fields.
     */
    public function updating(CustomField $customField): void
    {
        if (! $customField->getOriginal('system_defined')) {
            return;
        }

        throw_if($customField->isDirty(['name', 'code', 'type']), RuntimeException::class, 'Cannot modify name, code, or type of system-defined fields.');
    }

    /**
     * Clear field cache after create or update.
     */
    public function saved(CustomField $customField): void
    {
        BackendVisibilityService::clearCache($customField->entity_type);
    }

    public function deleted(CustomField $customField): void
    {
        BackendVisibilityService::clearCache($customField->entity_type);

        // Delete the custom field options
        $customField->options()->delete();

        // Delete the custom field values
        $customField->values()->delete();
    }
}
