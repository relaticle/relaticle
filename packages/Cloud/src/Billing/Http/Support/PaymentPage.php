<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Http\Support;

use App\Data\Notice;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Throwable;

/**
 * The address on Stripe a member goes to, or what to tell them when Stripe gives none.
 */
final readonly class PaymentPage
{
    /**
     * @param  Closure(): string  $address
     *
     * @throws AuthorizationException
     */
    public static function open(Closure $address): JsonResponse
    {
        try {
            return response()->json(['url' => $address()]);
        } catch (AuthorizationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return self::refuse();
        }
    }

    public static function refuse(): JsonResponse
    {
        return response()->json(['notice' => new Notice('danger', __('cloud::billing.errors.checkout_failed'))]);
    }
}
