<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Builders;

use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Filament\Integration\Support\Imports\ImportDataStorage;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class ImporterBuilder extends BaseBuilder
{
    /**
     * Persist only the fields the imported row actually carried.
     *
     * saveCustomAttributes() nulls every field missing from its payload, which is right for a form
     * (it renders all fields, so absent means cleared) and destructive for an import, where a CSV
     * legitimately maps a subset of columns and absent means "not in this file".
     */
    public function saveValues(?Model $tenant = null): void
    {
        $customAttributesData = ImportDataStorage::pull($this->model);

        if ($customAttributesData === []) {
            return;
        }

        $this->getFields()
            ->filter(fn (CustomAttribute $field): bool => array_key_exists($field->code, $customAttributesData))
            ->each(function (CustomAttribute $field) use ($customAttributesData, $tenant): void {
                $this->model->saveCustomAttributeValue($field, $customAttributesData[$field->code], $tenant);
            });
    }
}
