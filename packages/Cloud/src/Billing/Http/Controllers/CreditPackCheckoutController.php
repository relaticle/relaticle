<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Relaticle\Cloud\Billing\Actions\CreateCreditPackCheckout;
use Relaticle\Cloud\Billing\Http\Support\PaymentPage;

final readonly class CreditPackCheckoutController
{
    public function store(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, CreateCreditPackCheckout $checkout): JsonResponse
    {
        return PaymentPage::open(static fn (): string => $checkout->execute($user, $workspace, $request->string('pack')->toString()));
    }
}
