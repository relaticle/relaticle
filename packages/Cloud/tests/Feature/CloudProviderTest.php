<?php

declare(strict_types=1);

use App\Contracts\Billing as BillingContract;
use App\Contracts\Entitlements;
use App\Enums\WorkspaceRole;
use App\Features\Billing;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Services\NoBilling;
use App\Services\SelfHostedEntitlements;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Relaticle\Cloud\Billing\Filament\Billing as BillingPage;
use Relaticle\Cloud\Billing\StripeBilling;
use Relaticle\Cloud\CloudServiceProvider;
use Relaticle\Cloud\Entitlements\PlanEntitlements;
use Relaticle\Cloud\Marketing\Http\Controllers\AssistantPagesController;
use Relaticle\Enrichment\Data\LinkedInSuggestion;
use Relaticle\Enrichment\Data\LookupInputs;
use Relaticle\Enrichment\LinkedInPilot;
use Relaticle\Enrichment\LinkedInReview;

mutates(CloudServiceProvider::class, PlanEntitlements::class, StripeBilling::class, NoBilling::class);

it('binds plan entitlements when billing is on', function (): void {
    Feature::define(Billing::class, true);

    expect(resolve(Entitlements::class))->toBeInstanceOf(PlanEntitlements::class);
});

it('binds self-hosted entitlements when billing is off', function (): void {
    Feature::define(Billing::class, false);

    expect(resolve(Entitlements::class))->toBeInstanceOf(SelfHostedEntitlements::class);
});

it('binds stripe billing when billing is on', function (): void {
    Feature::define(Billing::class, true);

    expect(resolve(BillingContract::class))->toBeInstanceOf(StripeBilling::class);
});

it('binds no billing when billing is off', function (): void {
    Feature::define(Billing::class, false);

    expect(resolve(BillingContract::class))->toBeInstanceOf(NoBilling::class);
});

it('stays out of the provider list while the cloud switch is off', function (): void {
    config()->set('relaticle.cloud', false);

    expect(require base_path('bootstrap/providers.php'))->not->toContain(CloudServiceProvider::class);
});

it('stays out of the provider list when a cached config predates the cloud switch', function (): void {
    $relaticle = config('relaticle');
    unset($relaticle['cloud']);
    config()->set('relaticle', $relaticle);

    expect(config()->has('relaticle.cloud'))->toBeFalse()
        ->and(require base_path('bootstrap/providers.php'))->not->toContain(CloudServiceProvider::class);
});

it('reads the cloud switch as a boolean however the operator spells it', function (string $value, bool $expected): void {
    $_SERVER['RELATICLE_CLOUD'] = $value;

    try {
        expect((require base_path('config/relaticle.php'))['cloud'])->toBe($expected);
    } finally {
        unset($_SERVER['RELATICLE_CLOUD']);
    }
})->with([
    'true' => ['true', true],
    '1' => ['1', true],
    'yes' => ['yes', true],
    'on' => ['on', true],
    'false' => ['false', false],
    '0' => ['0', false],
    'off' => ['off', false],
    'no' => ['no', false],
    'empty' => ['', false],
]);

it('joins the provider list while the cloud switch is on', function (): void {
    config()->set('relaticle.cloud', true);

    expect(require base_path('bootstrap/providers.php'))->toContain(CloudServiceProvider::class);
});

it('resolves the pre-move billing page component name to the cloud page', function (): void {
    expect(app('livewire.factory')->resolveComponentClass('App\\Filament\\Pages\\Billing'))->toBe(BillingPage::class)
        ->and(app('livewire.factory')->resolveComponentName(BillingPage::class))->toBe(BillingPage::class);
});

it('keeps the pre-move managed plan invoice mail name loadable for queued jobs', function (): void {
    expect(class_exists('Relaticle\\SystemAdmin\\Mail\\ManagedPlanInvoiceMail'))->toBeTrue();
});

it('points the legal links at its own privacy, terms and contact pages', function (): void {
    expect(config('relaticle.legal.privacy_url'))->toBe(route('policy.show'))
        ->and(config('relaticle.legal.terms_url'))->toBe(route('terms.show'))
        ->and(config('relaticle.legal.contact_url'))->toBe(route('contact'));
});

it('renders the sign-in footer with its legal links', function (): void {
    $this->get(url()->getAppUrl('login'))
        ->assertOk()
        ->assertSee('href="'.route('terms.show').'"', escape: false)
        ->assertSee('href="'.route('policy.show').'"', escape: false)
        ->assertSee('href="'.route('contact').'"', escape: false);
});

it('keeps a legal link the operator configured', function (): void {
    config()->set('relaticle.legal.privacy_url', 'https://legal.example.test/privacy');
    config()->set('relaticle.legal.terms_url', null);

    (new CloudServiceProvider(app()))->boot();

    expect(config('relaticle.legal.privacy_url'))->toBe('https://legal.example.test/privacy')
        ->and(config('relaticle.legal.terms_url'))->toBe(route('terms.show'));
});

it('links the documentation to its own public root', function (): void {
    expect(config('documentation.public_url'))->toBe(url()->getPublicUrl());
});

it('gives the assistant the hosted chatgpt plugin link', function (): void {
    expect(config('chat.chatgpt_plugin_url'))->toBe(AssistantPagesController::CHATGPT_PLUGIN_URL);
});

it('never lets an inactivity deletion proceed when billing is off', function (): void {
    Feature::define(Billing::class, false);

    expect(resolve(BillingContract::class)->inactivityDeletionStands(Workspace::factory()->make()))->toBeFalse();
});

it('gives only the HQ workspace an enrichment allowance when billing is on', function (): void {
    Feature::define(Billing::class, true);
    $hq = Workspace::factory()->create();
    $other = Workspace::factory()->create();
    config(['hq.workspace_id' => $hq->getKey(), 'enrichment.treg.token' => 'offline-only']);

    expect(resolve(Entitlements::class)->enrichmentAllowance($hq))->toBe(500)
        ->and(resolve(Entitlements::class)->enrichmentAllowance($other))->toBe(0);
});

it('gives no hosted workspace an enrichment allowance while the HQ workspace is unset', function (): void {
    Feature::define(Billing::class, true);
    config(['hq.workspace_id' => null]);

    expect(resolve(Entitlements::class)->enrichmentAllowance(Workspace::factory()->create()))->toBe(0);
});

it('gives a self-hosted workspace the configured allowance only once a provider token is set', function (): void {
    Feature::define(Billing::class, false);
    $workspace = Workspace::factory()->create();
    config(['enrichment.allowance' => 120, 'enrichment.treg.token' => null]);

    expect(resolve(Entitlements::class)->enrichmentAllowance($workspace))->toBe(0);

    config(['enrichment.treg.token' => 'offline-only']);

    expect(resolve(Entitlements::class)->enrichmentAllowance($workspace))->toBe(120);
});

it('offers enrichment for the HQ workspace alone, whichever workspace is open', function (): void {
    Feature::define(Billing::class, true);
    $user = User::factory()->withWorkspace()->create();
    $hq = $user->currentWorkspace;
    $other = Workspace::factory()->create();
    $other->users()->attach($user, ['role' => WorkspaceRole::Member->value]);
    config([
        'hq.workspace_id' => $hq->getKey(),
        'enrichment.live' => true,
        'enrichment.treg.token' => 'offline-only',
        'enrichment.treg.org' => 42,
        'enrichment.treg.daily_micro' => 100000,
    ]);

    foreach ([$hq, $other] as $open) {
        resolve(CurrentWorkspace::class)->set($open);

        expect($user->can('offer-enrichment', $hq->getKey()))->toBeTrue()
            ->and($user->can('offer-enrichment', $other->getKey()))->toBeFalse()
            ->and(LinkedInPilot::allowance($hq->getKey()))->toBe(500)
            ->and(LinkedInPilot::allowance($other->getKey()))->toBe(0);
    }
});

it('reads a review stored under its pre-move class names', function (): void {
    config(['cache.stores.redis' => ['driver' => 'database', 'connection' => null, 'table' => 'cache', 'lock_connection' => null]]);
    $user = User::factory()->withWorkspace()->create();
    resolve(CurrentWorkspace::class)->set($user->currentWorkspace);
    $person = People::factory()->recycle([$user, $user->currentWorkspace])->create();
    $review = LinkedInReview::start($user, $person, new LookupInputs($person->id, 'nora@example.test', 'Nora Reyes', null, 'linkedin'))
        ->transition($user, 'ready', [new LinkedInSuggestion('https://www.linkedin.com/in/nora', 'Nora Reyes', 'Founder', null, [])]);

    $row = fn (): Builder => DB::table('cache')->where('key', 'like', '%:request:'.$review->id);
    $header = fn (string $class): string => 'O:'.strlen($class).':"'.$class.'"';
    $row()->update(['value' => strtr((string) $row()->value('value'), [
        $header(LinkedInReview::class) => $header('Relaticle\Cloud\Enrichment\LinkedInReview'),
        $header(LinkedInSuggestion::class) => $header('Relaticle\Cloud\Enrichment\Data\LinkedInSuggestion'),
    ])]);

    expect($row()->value('value'))->toContain($header('Relaticle\Cloud\Enrichment\LinkedInReview'), $header('Relaticle\Cloud\Enrichment\Data\LinkedInSuggestion'))
        ->and(LinkedInReview::find($user, $review->id)?->suggestions[0]->url)->toBe('https://www.linkedin.com/in/nora');
});
