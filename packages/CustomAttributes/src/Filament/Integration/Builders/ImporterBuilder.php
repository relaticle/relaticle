<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Builders;

use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Filament\Integration\Support\Imports\ImportDataStorage;
use Relaticle\CustomAttributes\Models\CustomField;

final class ImporterBuilder extends BaseBuilder
{
    /**
     * Persist only the fields the imported row actually carried.
     *
     * saveCustomFields() nulls every field missing from its payload, which is right for a form
     * (it renders all fields, so absent means cleared) and destructive for an import, where a CSV
     * legitimately maps a subset of columns and absent means "not in this file".
     */
    public function saveValues(?Model $tenant = null): void
    {
        $customFieldsData = ImportDataStorage::pull($this->model);

        if ($customFieldsData === []) {
            return;
        }

        $this->getFields()
            ->filter(fn (CustomField $field): bool => array_key_exists($field->code, $customFieldsData))
            ->each(function (CustomField $field) use ($customFieldsData, $tenant): void {
                $this->model->saveCustomFieldValue($field, $customFieldsData[$field->code], $tenant);
            });
    }
}
