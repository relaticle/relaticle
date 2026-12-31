<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Actions;

use App\Contracts\Billing as BillingContract;
use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;
use Relaticle\Cloud\Billing\CreditPackCatalog;
use Relaticle\Cloud\Billing\Filament\Billing;

final readonly class CreateCreditPackCheckout
{
    public function __construct(private CreditPackCatalog $catalog, private BillingContract $billing) {}

    /**
     * Create a one-time Stripe Checkout session for a prepaid credit pack and
     * return its redirect URL. Stripe round-trip, covered by the staging E2E
     * checklist, not unit tests (same policy as CreateSubscriptionCheckout).
     *
     * @throws AuthorizationException
     */
    public function execute(User $user, Workspace $workspace, string $pack): string
    {
        throw_unless(
            $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::BillingManage) && $this->billing->sellsCredits($workspace),
            AuthorizationException::class,
        );

        $priceId = $this->priceId($pack);

        $checkout = $workspace->checkout([$priceId => 1], $this->sessionOptions($workspace, $priceId));

        return (string) $checkout->asStripeCheckoutSession()->url;
    }

    private function priceId(string $pack): string
    {
        // $pack arrives from the browser, so pin it to the purchasable pack keys
        // so neither an arbitrary string nor a pack without a configured Stripe
        // price ever reaches checkout.
        $config = $this->catalog->find($pack);

        throw_unless(is_array($config), InvalidArgumentException::class, "Unknown or unpurchasable credit pack [{$pack}].");

        return $config['price'];
    }

    /** @return array<string, mixed> */
    private function sessionOptions(Workspace $workspace, string $priceId): array
    {
        $billingUrl = Billing::getUrl(panel: 'app', tenant: $workspace);

        $options = [
            'success_url' => $billingUrl.'?credits={CHECKOUT_SESSION_ID}',
            'cancel_url' => $billingUrl,
            // Stripe stores this key on its own side, and the webhook reads it
            // back off sessions created before any deploy. It cannot be renamed.
            'metadata' => [
                'team_id' => (string) $workspace->getKey(),
                'credit_pack_price' => $priceId,
            ],
        ];

        if (config('services.stripe.managed_payments')) {
            $options['managed_payments'] = ['enabled' => true];
        }

        return $options;
    }
}
