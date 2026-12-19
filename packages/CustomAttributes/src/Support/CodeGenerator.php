<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Support;

use Illuminate\Support\Str;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Enums\CustomAttributesFeature;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Services\TenantContextService;

final class CodeGenerator
{
    public static function generateFromName(string $name): string
    {
        return Str::of($name)->slug('_')->toString();
    }

    /**
     * Generate a code unique within the entity type, appending a counter when taken.
     */
    public static function generateUniqueFieldCode(string $name, string $entityType): string
    {
        $baseCode = self::generateFromName($name);
        $code = $baseCode;
        $counter = 1;

        while (self::codeExists($code, $entityType)) {
            $code = sprintf('%s_%d', $baseCode, $counter);
            $counter++;
        }

        return $code;
    }

    public static function generateUniqueRelationshipCode(string $baseCode): string
    {
        $code = $baseCode;
        $counter = 1;

        while (CustomAttributes::newRelationshipModel()->newQuery()->where('code', $code)->exists()) {
            $code = sprintf('%s_%d', $baseCode, $counter);
            $counter++;
        }

        return $code;
    }

    private static function codeExists(string $code, string $entityType): bool
    {
        $query = CustomAttributes::newCustomAttributeModel()->newQuery()
            ->withDeactivated()
            ->where('code', $code)
            ->where('entity_type', $entityType);

        if (FeatureManager::isEnabled(CustomAttributesFeature::SYSTEM_MULTI_TENANCY)) {
            $query->where(
                config('custom-attributes.database.column_names.tenant_foreign_key'),
                TenantContextService::getCurrentTenantId()
            );
        }

        return $query->exists();
    }
}
