<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Relaticle\Cloud\Billing\Actions\OpenBillingPortal;
use Relaticle\Cloud\Billing\Http\Support\PaymentPage;

final readonly class BillingPortalController
{
    public function store(#[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, OpenBillingPortal $portal): JsonResponse
    {
        return PaymentPage::open(static fn (): string => $portal->execute($user, $workspace));
    }
}
