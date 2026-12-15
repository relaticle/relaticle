<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Services;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Context;

final class TenantContextService
{
    private const string TENANT_ID_KEY = 'custom_attributes_tenant_id';

    /**
     * Custom tenant resolver callback.
     *
     * @var Closure(): (int|string|null)|null
     */
    private static ?Closure $tenantResolver = null;

    /** @var Closure(): bool|null */
    private static ?Closure $readsAcrossTenants = null;

    /** @var Closure(Model): (int|string|null)|null */
    private static ?Closure $entityTenantResolver = null;

    /**
     * Set the tenant ID in the context.
     * This will persist across queue jobs and other async operations.
     */
    public static function setTenantId(null|int|string $tenantId): void
    {
        if ($tenantId !== null) {
            Context::addHidden(self::TENANT_ID_KEY, $tenantId);
        } else {
            Context::forgetHidden(self::TENANT_ID_KEY);
        }
    }

    /**
     * Register a custom tenant resolver.
     *
     * @param  Closure(): (int|string|null)  $callback
     */
    public static function setTenantResolver(Closure $callback): void
    {
        self::$tenantResolver = $callback;
    }

    /**
     * Declare when an unbound query reads every tenant. Without it, TenantScope returns no rows.
     *
     * @param  Closure(): bool  $callback
     */
    public static function readAcrossTenantsWhen(Closure $callback): void
    {
        self::$readsAcrossTenants = $callback;
    }

    public static function readsAcrossTenants(): bool
    {
        return self::$readsAcrossTenants instanceof Closure && (self::$readsAcrossTenants)();
    }

    /**
     * @param  Closure(Model): (int|string|null)  $callback
     */
    public static function resolveEntityTenantUsing(Closure $callback): void
    {
        self::$entityTenantResolver = $callback;
    }

    /**
     * The tenant a record with custom attributes belongs to, whatever tenant is bound.
     */
    public static function entityTenantId(Model $entity): null|int|string
    {
        return self::$entityTenantResolver instanceof Closure ? (self::$entityTenantResolver)($entity) : null;
    }

    /**
     * The tenant set through setTenantId(), without the resolver or Filament fallbacks. Save and restore this one.
     */
    public static function explicitTenantId(): null|int|string
    {
        return Context::getHidden(self::TENANT_ID_KEY);
    }

    /**
     * Resolution order: an explicit tenant in Laravel Context (which queued jobs carry),
     * then the custom resolver, then the Filament tenant.
     */
    public static function getCurrentTenantId(): null|int|string
    {
        $explicitTenantId = self::explicitTenantId();

        if ($explicitTenantId !== null) {
            return $explicitTenantId;
        }

        if (self::$tenantResolver instanceof Closure) {
            $resolvedTenantId = (self::$tenantResolver)();

            if ($resolvedTenantId !== null) {
                return $resolvedTenantId;
            }
        }

        return Filament::getTenant()?->getKey();
    }

    /**
     * Set tenant context from Filament tenant.
     * This is useful for ensuring context is set from web requests.
     */
    public static function setFromFilamentTenant(): void
    {
        $tenant = Filament::getTenant();
        if ($tenant !== null) {
            self::setTenantId($tenant->getKey());
        }
    }

    /**
     * Execute a callback with a specific tenant context.
     */
    public static function withTenant(null|int|string $tenantId, callable $callback): mixed
    {
        $originalTenantId = self::explicitTenantId();

        try {
            self::setTenantId($tenantId);

            return $callback();
        } finally {
            self::setTenantId($originalTenantId);
        }
    }

    /**
     * Check if tenant context is available.
     */
    public static function hasTenantContext(): bool
    {
        return self::getCurrentTenantId() !== null;
    }
}
