<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Observers;

use Relaticle\CustomAttributes\Models\CustomFieldSection;

final class CustomFieldSectionObserver
{
    public function deleted(CustomFieldSection $customFieldSection): void
    {
        $customFieldSection->fields()->withDeactivated()->delete();
    }
}
