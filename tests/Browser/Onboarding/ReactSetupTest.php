<?php

declare(strict_types=1);

use App\Enums\OnboardingReferralSource;
use App\Enums\OnboardingUseCase;
use App\Features\EmailIntegration;
use App\Features\OnboardSeed;
use App\Features\SetupConversation;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Onboarding\Controllers\WorkspaceController;
use App\Web\Onboarding\Controllers\WorkspaceSetupController;
use Laravel\Pennant\Feature;

mutates(WorkspaceController::class, WorkspaceSetupController::class);
pest()->group('webkit');

it('takes a new owner from the first question to Home', function (): void {
    $this->withVite();
    Feature::define(OnboardSeed::class, false);
    Feature::define(SetupConversation::class, false);
    Feature::define(EmailIntegration::class, true);
    config()->set(['services.gmail.client_id' => 'gmail', 'relaticle.features.react_pages' => ['guests']]);
    Workspace::created(static fn (Workspace $workspace) => config()->push('relaticle.features.react_pages', $workspace->getKey()));
    $user = User::factory()->create(['name' => 'Hannah Cole']);

    $page = visitAs($user, '/app/new', 1440, 900);
    $page->script('(() => { const send = window.fetch; window.fetch = async (url, options) => { if (String(url).includes("/new/preview")) { await new Promise((done) => setTimeout(done, 600)); options?.signal?.throwIfAborted(); } return send(url, options); }; })()');

    $leaveField = fn () => $page->click(byRole('heading', 'Create your workspace'))
        ->assertScript("getComputedStyle(document.querySelector('[aria-hidden=true] p')).opacity", '1');

    $leaveField()
        ->assertNoAccessibilityIssues(3)
        ->type('name', 'https://spam.example')
        ->press('Continue')
        ->assertAttribute('[name=name]', 'aria-invalid', 'true');

    $leaveField()
        ->assertNoAccessibilityIssues(3)
        ->type('name', 'Northwind Studio')
        ->press('Continue')
        ->assertSee('Reddit')
        ->assertNoAccessibilityIssues(3)
        ->press('Back')
        ->assertValue('name', 'Northwind Studio')
        ->assertValue('slug', 'northwind-studio')
        ->press('Continue')
        ->click('Reddit')
        ->press('Continue')
        ->assertPathIs('/app/northwind-studio/setup')
        ->assertNoAccessibilityIssues(3)
        ->click(byRole('button', "I'll add people and companies myself"))
        ->click(byRole('button', "Yes, I'm sure"))
        ->assertSee('What will you be using Relaticle for?')
        ->press('Continue')
        ->assertSee('The use case field is required.')
        ->assertNoAccessibilityIssues(3)
        ->click('Other')
        ->press('Continue')
        ->assertSee('Invite your team')
        ->assertNoAccessibilityIssues(3)
        ->press('Get started')
        ->assertPathIs('/app/northwind-studio')
        ->assertNoJavaScriptErrors();

    expect($user->refresh()->currentWorkspace)
        ->onboarding_referral_source->toBe(OnboardingReferralSource::Reddit)
        ->onboarding_use_case->toBe(OnboardingUseCase::Other)
        ->onboarding_step->toBeNull();
});
