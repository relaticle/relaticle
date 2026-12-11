<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Relaticle\CustomAttributes\Models\CustomAttributeLink as BaseCustomAttributeLink;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;

/**
 * @property string $tenant_id
 */
#[ScopedBy([TenantScope::class])]
final class CustomAttributeLink extends BaseCustomAttributeLink
{
    use HasUlids;
}
