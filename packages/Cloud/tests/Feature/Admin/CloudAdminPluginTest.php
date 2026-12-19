<?php

declare(strict_types=1);

use App\Enums\SubscriptionType;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Laravel\Cashier\Subscription;
use Relaticle\Cloud\Admin\CloudAdminPlugin;
use Relaticle\Cloud\Admin\Filament\Pages\Overview;
use Relaticle\Cloud\Admin\Filament\RelationManagers\SubscriptionsRelationManager;
use Relaticle\Cloud\Admin\Filament\Resources\AiCreditBalanceResource;
use Relaticle\Cloud\Admin\Filament\Resources\AiCreditTransactions\AiCreditTransactionResource;
use Relaticle\Cloud\Admin\Filament\Resources\SubscriptionResource;
use Relaticle\SystemAdmin\Filament\Resources\WorkspaceResource;
use Relaticle\SystemAdmin\Models\SystemAdministrator;
use Tests\Helpers\BillingStatusFixture;

mutates(CloudAdminPlugin::class, Overview::class, SubscriptionsRelationManager::class, SubscriptionResource::class, AiCreditBalanceResource::class, AiCreditTransactionResource::class);

beforeEach(function (): void {
    $this->actingAs(SystemAdministrator::factory()->create(), 'sysadmin');
    Filament::setCurrentPanel(Filament::getPanel('sysadmin'));
});

it('lands a system administrator on the business overview when cloud is loaded', function (): void {
    $this->get('/sysadmin')
        ->assertOk()
        ->assertSeeLivewire(Overview::class);
});

it('renders the subscriptions relation manager on the workspace page', function (): void {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $tab = array_search(SubscriptionsRelationManager::class, WorkspaceResource::getRelations(), true);

    $this->get(WorkspaceResource::getUrl('view', ['record' => $workspace, 'relation' => $tab]))
        ->assertOk()
        ->assertSeeLivewire(SubscriptionsRelationManager::class);
});

it('shows payment history for ended subscriptions in workspace details', function (SubscriptionType $type): void {
    withHostedBilling();
    $workspace = BillingStatusFixture::workspace();
    $subscription = Subscription::factory()->canceled()->create([
        'workspace_id' => $workspace->getKey(),
        'type' => $type->value,
        'created_at' => now()->subMonth(),
        'ends_at' => now()->subDay(),
    ]);
    DB::table('paid_subscriptions')->insert(['stripe_id' => $subscription->stripe_id, 'invoice_id' => 'in_test', 'paid_at' => $subscription->created_at]);

    if ($type === SubscriptionType::Default) {
        Subscription::factory()->incompleteAndExpired()->create(['workspace_id' => $workspace->getKey()]);
    }

    $this->get(WorkspaceResource::getUrl('view', ['record' => $workspace]))
        ->assertOk()
        ->assertSeeTextInOrder([__('cloud::admin.workspace_billing.payment_history'), __('cloud::admin.workspace_billing.payment_recorded')]);
})->with([
    'paid cancellation followed by abandoned checkout' => SubscriptionType::Default,
    'expired managed subscription' => SubscriptionType::Managed,
]);

it('answers the cloud resources from the sysadmin policies', function (): void {
    expect(SubscriptionResource::canViewAny())->toBeTrue()
        ->and(AiCreditBalanceResource::canViewAny())->toBeTrue()
        ->and(AiCreditTransactionResource::canViewAny())->toBeTrue()
        ->and(SubscriptionResource::canCreate())->toBeFalse()
        ->and(AiCreditBalanceResource::canCreate())->toBeFalse()
        ->and(AiCreditTransactionResource::canCreate())->toBeFalse();
});
