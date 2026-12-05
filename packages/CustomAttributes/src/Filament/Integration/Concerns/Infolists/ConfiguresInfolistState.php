<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Concerns\Infolists;

use Filament\Infolists\Components\Entry;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomFields;
use Relaticle\CustomAttributes\Models\CustomField;

/**
 * ABOUTME: Trait providing state retrieval configuration for infolist entries.
 * ABOUTME: Standardizes how entries retrieve custom field values from records.
 */
trait ConfiguresInfolistState
{
    /**
     * Configure state retrieval for an entry.
     */
    protected function configureState(Entry $entry, CustomField $customField): Entry
    {
        return $entry->getStateUsing(
            fn (HasCustomFields $record): mixed => $record->getCustomFieldValue($customField)
        );
    }
}
