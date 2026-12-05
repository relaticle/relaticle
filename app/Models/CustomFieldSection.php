<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CustomFieldSectionFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Relaticle\CustomAttributes\Models\CustomFieldSection as BaseCustomFieldSection;
use Relaticle\CustomAttributes\Models\Scopes\SortOrderScope;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;
use Relaticle\CustomAttributes\Observers\CustomFieldSectionObserver;

#[ScopedBy([TenantScope::class, SortOrderScope::class])]
#[ObservedBy(CustomFieldSectionObserver::class)]
final class CustomFieldSection extends BaseCustomFieldSection
{
    /** @use HasFactory<CustomFieldSectionFactory> */
    use HasFactory;

    use HasUlids;
}
