<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Contracts;

use Illuminate\Validation\ValidationException;
use Relaticle\CustomAttributes\Models\CustomField;

// The host application binds this, so the management page writes through its rules.
// A ValidationException is keyed by the page form's own state paths.
interface FieldWriter
{
    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function create(string $entityType, array $data): void;

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function update(CustomField $field, array $data): void;

    /**
     * @throws ValidationException
     */
    public function setActive(CustomField $field, bool $active): void;

    /**
     * @throws ValidationException
     */
    public function delete(CustomField $field): void;
}
