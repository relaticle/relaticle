<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use App\Contracts\Entitlements;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;

final readonly class EnrichmentGate
{
    public static function configured(): bool
    {
        return app()->environment('production', 'testing')
            && config('enrichment.live') === true
            && is_string(config('enrichment.treg.token')) && filled(config('enrichment.treg.token'))
            && filter_var(config('enrichment.treg.org'), FILTER_VALIDATE_INT) > 0
            && filter_var(config('enrichment.treg.daily_micro'), FILTER_VALIDATE_INT) > 0;
    }

    public static function allowance(?string $workspaceId, ?User $member = null): int
    {
        if ($workspaceId === null || ! self::configured()) {
            return 0;
        }

        $current = resolve(CurrentWorkspace::class)->get();
        $workspace = $current?->getKey() === $workspaceId
            ? $current
            : $member?->allWorkspaces()->firstWhere('id', $workspaceId) ?? Workspace::query()->find($workspaceId);

        return $workspace instanceof Workspace ? resolve(Entitlements::class)->enrichmentAllowance($workspace) : 0;
    }
}
