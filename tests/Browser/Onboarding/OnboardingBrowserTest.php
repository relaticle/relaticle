<?php

declare(strict_types=1);

use App\Enums\OnboardingReferralSource;
use App\Enums\OnboardingUseCase;
use App\Enums\WorkspaceSetupStep;
use App\Features\EmailIntegration;
use App\Features\OnboardSeed;
use App\Features\SetupConversation;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Onboarding\Controllers\SetupInvitationController;
use App\Web\Onboarding\Controllers\SetupMailboxController;
use App\Web\Onboarding\Controllers\SetupSharingController;
use App\Web\Onboarding\Controllers\SetupUseCaseController;
use App\Web\Onboarding\Controllers\WorkspaceController;
use App\Web\Onboarding\Controllers\WorkspaceSetupController;
use Illuminate\Support\Facades\Queue;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\ConnectedAccount;

mutates(
    WorkspaceController::class,
    WorkspaceSetupController::class,
    SetupMailboxController::class,
    SetupSharingController::class,
    SetupUseCaseController::class,
    SetupInvitationController::class,
);

const FOCUSED_HEADING = '(({ tagName, innerText }) => tagName === "H1" ? innerText : tagName)(document.activeElement)';

beforeEach(function (): void {
    $this->withVite();
    Queue::fake();
    Feature::define(OnboardSeed::class, false);
    Feature::define(SetupConversation::class, false);
    Feature::define(EmailIntegration::class, true);
    config()->set(['services.gmail.client_id' => 'gmail', 'services.azure.client_id' => 'azure']);

    $this->inSetup = function (WorkspaceSetupStep $step): Workspace {
        $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
        $workspace->forceFill(['name' => 'Hiring Desk', 'slug' => 'hiring-desk', 'onboarding_step' => $step])->save();

        return $workspace;
    };
});

it('walks a new owner through every setup screen to the setup conversation, with the focus on the heading of each step', function (): void {
    Feature::define(SetupConversation::class, true);
    $user = User::factory()->create();

    visitAs($user, '/app/new', 1440, 900)
        ->assertSee('Create your workspace')
        ->assertVisible('[name=user_name]')
        ->assertScript('document.activeElement.name', 'name')
        ->type('name', 'My First Workspace')
        ->press('Continue')
        ->assertScript(FOCUSED_HEADING, 'How did you hear about us?')
        ->press('Continue')
        ->assertPathIs('/app/my-first-workspace/setup')
        ->assertScript(FOCUSED_HEADING, 'Start with the people you already email')
        ->assertVisible(byRole('button', 'Continue with Google'))
        ->assertVisible(byRole('button', 'Continue with Microsoft'))
        ->click(byRole('button', "I'll add people and companies myself"))
        ->assertSee('Continue without your mailbox?')
        ->click(byRole('button', "Yes, I'm sure"))
        ->assertScript(FOCUSED_HEADING, 'Help us customize your workspace')
        ->press('Back')
        ->assertScript(FOCUSED_HEADING, 'Start with the people you already email')
        ->click(byRole('button', "I'll add people and companies myself"))
        ->click(byRole('button', "Yes, I'm sure"))
        ->assertScript(FOCUSED_HEADING, 'Help us customize your workspace')
        ->click('Other')
        ->press('Continue')
        ->assertScript(FOCUSED_HEADING, 'Invite your team')
        ->press('Get started')
        ->assertPathContains('/my-first-workspace/chats/')
        ->assertNoJavaScriptErrors();

    expect($user->refresh()->ownedWorkspaces()->sole())
        ->name->toBe('My First Workspace')
        ->onboarding_step->toBeNull()
        ->setupConversation->not->toBeNull();
});

it('moves the focus to the heading of the first step after Back, and of the second one after Continue again', function (): void {
    visitAs(User::factory()->create(), '/app/new', 1440, 900)
        ->type('name', 'Hiring Desk')
        ->press('Continue')
        ->assertScript(FOCUSED_HEADING, 'How did you hear about us?')
        ->press('Back')
        ->assertScript(FOCUSED_HEADING, 'Create your workspace')
        ->press('Continue')
        ->assertScript(FOCUSED_HEADING, 'How did you hear about us?')
        ->assertNoJavaScriptErrors();
});

it('makes one workspace when the button of the form is pressed twice quickly', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $page = visitAs($user, '/app/new', 1440, 900)
        ->type('name', 'Assistant Desk');
    $page->script("window.addEventListener('click', () => { sessionStorage.clicks = Number(sessionStorage.clicks ?? 0) + 1; }, true)");

    $page->page()->locator(byRole('button', 'Continue'))->dblclick();

    $page->assertPathIs('/app/assistant-desk/setup')
        ->assertScript('sessionStorage.clicks', '2')
        ->assertSee('Start with the people you already email')
        ->assertNoJavaScriptErrors();

    expect($user->ownedWorkspaces()->where('name', 'Assistant Desk')->pluck('slug')->all())->toBe(['assistant-desk']);
});

it('stores the assistant and the question behind an AI referral picked in the browser', function (): void {
    $user = User::factory()->create();

    visitAs($user, '/app/new', 1440, 900)
        ->type('name', 'Assistant Desk')
        ->press('Continue')
        ->assertSee('How did you hear about us?')
        ->assertDontSee('Which assistant was it?')
        ->click('label:has([name=source][value=ai])')
        ->assertSee('Which assistant was it?')
        ->click('label:has([name=detail][value=claude])')
        ->type('prompt', 'A CRM my assistant can update')
        ->press('Continue')
        ->assertPathIs('/app/assistant-desk/setup')
        ->assertNoJavaScriptErrors();

    expect($user->ownedWorkspaces()->sole())
        ->onboarding_referral_source->toBe(OnboardingReferralSource::AI)
        ->onboarding_referral_detail->toBe('claude')
        ->onboarding_referral_prompt->toBe('A CRM my assistant can update');
});

it('stores the sharing level an owner picks after a mailbox is connected', function (): void {
    $workspace = ($this->inSetup)(WorkspaceSetupStep::Sharing);
    $mailbox = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'user_id' => $workspace->user_id,
        'workspace_id' => $workspace->getKey(),
        'email_address' => 'olivia@northwind.test',
    ]));

    visitAs($workspace->owner, '/app/hiring-desk/setup', 1440, 900)
        ->assertSee('Choose what your team sees')
        ->assertSee('olivia@northwind.test')
        ->assertNotChecked('[name=tier][value=subject]')
        ->click('Subject line and participants')
        ->assertChecked('[name=tier][value=subject]')
        ->press('Continue')
        ->assertSee('Help us customize your workspace')
        ->assertDontSee('Choose what your team sees')
        ->assertNoJavaScriptErrors();

    expect($mailbox->refresh()->sharing_tier)->toBe(EmailPrivacyTier::SUBJECT);
});

it('moves the preview panel with the setup step', function (): void {
    $workspace = ($this->inSetup)(WorkspaceSetupStep::Email);
    $stages = array_keys(OnboardingUseCase::Recruiting->pipelineStages());
    $names = json_encode($stages);
    $shown = <<<JS
        (() => {
            const preview = document.querySelector('main div[aria-hidden=true]:has(img)');
            const rows = [...preview.querySelectorAll('div')].filter((row) => row.children.length === 2 && row.children[0].matches('svg'));
            const colors = rows.map((row) => getComputedStyle(row).color);

            return {
                marked: colors.findIndex((color) => colors.filter((other) => other === color).length === 1),
                stages: [...preview.querySelectorAll('span')].map((text) => text.textContent).filter((text) => {$names}.includes(text)),
            };
        })()
        JS;
    [$home, $people, $opportunities] = [0, 1, 3];

    visitAs($workspace->owner, '/app/hiring-desk/setup', 1440, 900)
        ->assertSee('Start with the people you already email')
        ->assertScript($shown, ['marked' => $people, 'stages' => []])
        ->click(byRole('button', "I'll add people and companies myself"))
        ->click(byRole('button', "Yes, I'm sure"))
        ->assertSee('Help us customize your workspace')
        ->assertScript($shown, ['marked' => $home, 'stages' => []])
        ->click('Recruiting')
        ->assertScript($shown, ['marked' => $opportunities, 'stages' => $stages])
        ->press('Back')
        ->assertSee('Start with the people you already email')
        ->assertScript($shown, ['marked' => $people, 'stages' => []])
        ->assertNoJavaScriptErrors();
});

it('asks for a detail of the use case until one is ticked, and stores both', function (): void {
    $workspace = ($this->inSetup)(WorkspaceSetupStep::UseCase);

    visitAs($workspace->owner, '/app/hiring-desk/setup', 1440, 900)
        ->click('Recruiting')
        ->assertSee('Pick what applies to you.')
        ->press('Continue')
        ->assertSee('Pick at least one option for the selected use case.')
        ->click('Sourcing')
        ->assertDontSee('Pick at least one option for the selected use case.')
        ->press('Continue')
        ->assertSee('Invite your team')
        ->assertNoJavaScriptErrors();

    expect($workspace->refresh())
        ->onboarding_use_case->toBe(OnboardingUseCase::Recruiting)
        ->onboarding_context->toBe(['sourcing']);
});

it('changes the invite button when an address is typed', function (): void {
    $workspace = ($this->inSetup)(WorkspaceSetupStep::Invite);

    visitAs($workspace->owner, '/app/hiring-desk/setup', 1440, 900)
        ->assertVisible(byRole('button', 'Get started'))
        ->assertDontSee('Send invites and get started')
        ->assertDontSee('Copy link')
        ->type('emails', 'maya@acme.com')
        ->click(byRole('button', 'Send invites and get started'))
        ->assertPathIs('/app/hiring-desk')
        ->assertSee('Workspace created')
        ->assertNoJavaScriptErrors();

    expect($workspace->workspaceInvitations()->pluck('email')->all())->toBe(['maya@acme.com']);
});
