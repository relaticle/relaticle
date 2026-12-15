<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Relaticle\CustomAttributes\Models\CustomAttributeRelationship as BaseCustomAttributeRelationship;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;

/**
 * @property string $tenant_id
 */
#[ScopedBy([TenantScope::class])]
final class CustomAttributeRelationship extends BaseCustomAttributeRelationship
{
    use HasUlids;
}
