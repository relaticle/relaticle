<?php

declare(strict_types=1);

use App\Domain\Onboarding\Actions\FinishWorkspaceSetup;
use App\Domain\Onboarding\Actions\ReturnToMailboxStep;
use App\Domain\Onboarding\Actions\SettleMailboxStep;
use App\Domain\Onboarding\Actions\StartWorkspace;
use App\Domain\Onboarding\Queries\SetupMailboxQuery;
use App\Domain\Onboarding\Support\MailboxOffer;
use App\Domain\Workspaces\Rules\SendableInvitations;
use App\Enums\OnboardingReferralSource;
use App\Enums\OnboardingUseCase;
use App\Enums\WorkspaceRole;
use App\Enums\WorkspaceSetupStep;
use App\Features\EmailIntegration;
use App\Features\OnboardSeed;
use App\Features\SetupConversation;
use App\Filament\Pages\CreateWorkspace;
use App\Filament\Pages\SetupWorkspace;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Web\Onboarding\Controllers\SetupInvitationController;
use App\Web\Onboarding\Controllers\SetupMailboxController;
use App\Web\Onboarding\Controllers\SetupSharingController;
use App\Web\Onboarding\Controllers\SetupUseCaseController;
use App\Web\Onboarding\Controllers\WorkspaceCheckController;
use App\Web\Onboarding\Controllers\WorkspaceController;
use App\Web\Onboarding\Controllers\WorkspacePreviewController;
use App\Web\Onboarding\Controllers\WorkspaceSetupController;
use App\Web\Onboarding\Requests\WorkspaceRequest;
use App\Web\Onboarding\ViewModels\NewWorkspaceViewModel;
use App\Web\Onboarding\ViewModels\WorkspaceSetupViewModel;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\ConnectedAccount;

mutates(WorkspaceController::class, WorkspaceCheckController::class, WorkspacePreviewController::class, WorkspaceRequest::class, NewWorkspaceViewModel::class, StartWorkspace::class);
mutates(WorkspaceSetupController::class, SetupMailboxController::class, SetupSharingController::class, SetupUseCaseController::class, SetupInvitationController::class, WorkspaceSetupViewModel::class);
mutates(SettleMailboxStep::class, ReturnToMailboxStep::class, FinishWorkspaceSetup::class, SetupMailboxQuery::class, MailboxOffer::class, SendableInvitations::class);

beforeEach(function (): void {
    Mail::fake();
    Feature::define(OnboardSeed::class, false);
    Feature::define(SetupConversation::class, false);
    Feature::define(EmailIntegration::class, true);
    config()->set(['services.gmail.client_id' => 'gmail', 'services.azure.client_id' => 'azure', 'relaticle.features.react_pages' => ['guests']]);
    Filament::setCurrentPanel('app');

    $this->store = fn (array $fields = []): TestResponse => $this->postJson(route('filament.app.new.store'), [
        'name' => 'Northwind Studio', 'slug' => 'northwind-studio', 'is_slug_derived' => true, 'is_first_run' => true, 'user_name' => 'Hannah Cole', ...$fields,
    ]);
    $this->inSetup = function (WorkspaceSetupStep $step, array $owner = []): Workspace {
        $user = User::factory()->withWorkspace()->create(['email' => 'hannah@northwind.studio', ...$owner]);
        $workspace = $user->currentWorkspace;
        $workspace->forceFill(['name' => 'Northwind Studio', 'onboarding_step' => $step])->save();
        config()->set('relaticle.features.react_pages', ['guests', $workspace->getKey()]);
        $this->actingAs($user);

        return $workspace;
    };
    $this->mailbox = fn (Workspace $workspace): ConnectedAccount => ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'user_id' => $workspace->user_id, 'workspace_id' => $workspace->getKey(), 'email_address' => 'hannah@northwind.studio', 'provider' => 'gmail',
    ]));
    $this->setupUrl = fn (Workspace $workspace, string $path = ''): string => rtrim("/app/{$workspace->slug}/setup/{$path}", '/');
});

describe('a new workspace', function (): void {
    beforeEach(function (): void {
        $this->user = User::factory()->create(['name' => 'Hannah']);
        $this->actingAs($this->user);
    });

    it('asks a first owner for the names and where they heard of us', function (): void {
        $this->get('/app/new')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('Onboarding/NewWorkspace')
            ->where('isFirstRun', true)
            ->where('userName', 'Hannah')
            ->has('sources', count(OnboardingReferralSource::cases()))
            ->where('urls.cancel', null));
    });

    it('asks a member with a workspace only for the name of the next one, and offers the way back', function (): void {
        $this->actingAs($member = User::factory()->withWorkspace()->create());
        config()->set('relaticle.features.react_pages', [$member->current_workspace_id]);

        $this->get('/app/new')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('Onboarding/NewWorkspace')
            ->where('isFirstRun', false)
            ->where('userName', null)
            ->where('sources', [])
            ->where('urls.cancel', Filament::getUrl($member->currentWorkspace)));
    });

    it('keeps the old page without the flag, and somebody with an unverified address out', function (): void {
        $this->actingAs(User::factory()->unverified()->create())->get('/app/new')->assertRedirect(Filament::getEmailVerificationPromptUrl());
        ($this->store)()->assertForbidden();

        config()->set('relaticle.features.react_pages', []);
        Feature::flushCache();
        $this->actingAs($this->user)->get('/app/new')->assertSeeLivewire(CreateWorkspace::class);
        ($this->store)()->assertNotFound();
        expect(Workspace::query()->exists())->toBeFalse();
    });

    it('shows the handle and the pictures for the names typed so far', function (): void {
        Workspace::factory()->create(['slug' => 'northwind-studio']);

        $this->getJson(route('filament.app.new.preview', ['name' => ' Northwind Studio ', 'user_name' => 'Hannah Cole']))
            ->assertOk()
            ->assertJsonPath('handle', 'northwind-studio-2')
            ->assertJsonPath('greeting', 'Welcome, Hannah.');
    });

    it('makes the workspace with all it was told, and leads to the setup', function (): void {
        ($this->store)([
            'name' => '  Northwind Studio ',
            'onboarding_referral_source' => OnboardingReferralSource::AI->value,
            'onboarding_referral_ai' => 'claude',
            'onboarding_referral_prompt' => 'best crm for a studio',
            'logo' => UploadedFile::fake()->image('logo.png', 64, 64),
        ])->assertOk()->assertJsonPath('url', route('filament.app.pages.setup', ['tenant' => 'northwind-studio']));

        $workspace = $this->user->refresh()->ownedWorkspaces()->sole();
        expect($workspace)
            ->name->toBe('Northwind Studio')
            ->onboarding_step->toBe(WorkspaceSetupStep::Email)
            ->onboarding_referral_source->toBe(OnboardingReferralSource::AI)
            ->onboarding_referral_prompt->toBe('best crm for a studio')
            ->and($workspace->getMedia(Workspace::LOGO_MEDIA_COLLECTION))->toHaveCount(1)
            ->and($this->user->name)->toBe('Hannah Cole')
            ->and($this->user->current_workspace_id)->toBe($workspace->getKey())
            ->and(session('fathom.track_workspace_created'))->toBeTrue();
    });

    it('refuses at the first question what it would refuse at the end', function (array $fields, string $refused): void {
        Workspace::factory()->create(['slug' => 'taken']);

        foreach (['check', 'store'] as $route) {
            $this->postJson(route("filament.app.new.{$route}"), ['name' => 'Northwind', 'slug' => 'northwind', 'user_name' => 'Hannah', ...$fields])->assertJsonValidationErrors($refused);
        }

        expect($this->user->ownedWorkspaces()->exists())->toBeFalse();
    })->with([
        'no name' => [['name' => ''], 'name'],
        'a link as a name' => [['name' => 'https://spam.example'], 'name'],
        'no handle' => [['slug' => ''], 'slug'],
        'a typed handle that is taken' => [['slug' => 'taken'], 'slug'],
        'a reserved handle' => [['slug' => 'login'], 'slug'],
        'no person' => [['user_name' => ''], 'user_name'],
        'a drawing named like a picture' => [['logo' => new UploadedFile(dirname(__DIR__, 3).'/public/favicon.svg', 'logo.png', 'image/png', null, true)], 'logo'],
        'a logo that is too big' => [['logo' => UploadedFile::fake()->image('logo.png')->size(Workspace::LOGO_MAX_KILOBYTES + 1)], 'logo'],
    ]);

    it('moves a handle on that follows the name and was taken meanwhile', function (): void {
        Workspace::factory()->create(['slug' => 'northwind-studio']);

        ($this->store)()->assertJsonPath('url', route('filament.app.pages.setup', ['tenant' => 'northwind-studio-2']));
    });

    it('opens the first workspace instead of making a second one from another tab', function (): void {
        $first = ($this->store)()->json('url');

        ($this->store)(['name' => 'Something Else', 'slug' => 'something-else', 'user_name' => 'Another Name'])->assertJsonPath('url', $first);

        expect($this->user->refresh()->ownedWorkspaces()->sole()->name)->toBe('Northwind Studio')
            ->and($this->user->name)->toBe('Hannah Cole');
    });

    it('sends an owner at the limit home, and tells why', function (): void {
        $owner = User::factory()->withWorkspace()->create();
        config()->set(['relaticle.workspaces.max_owned_per_user' => 1, 'relaticle.features.react_pages' => [$owner->current_workspace_id]]);
        $home = Filament::getUrl($owner->currentWorkspace);

        $this->actingAs($owner)->get('/app/new')->assertRedirect($home);
        ($this->store)(['is_first_run' => false])->assertJsonPath('url', $home);

        expect($owner->ownedWorkspaces()->count())->toBe(1)
            ->and(flashedNotifications()->pluck('title')->all())->toContain(__('filament/pages/workspaces.create_workspace.notifications.workspace_limit_reached.title'));
    });
});

describe('the setup of a workspace', function (): void {
    it('opens the step the workspace is on, in React or in the old panel', function (WorkspaceSetupStep $step): void {
        $workspace = ($this->inSetup)($step);
        if ($step === WorkspaceSetupStep::Sharing) {
            ($this->mailbox)($workspace);
        }

        $this->get(($this->setupUrl)($workspace))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('Onboarding/Setup')->where('step', $step->view()));

        config()->set('relaticle.features.react_pages', ['guests']);
        Feature::flushCache();
        $this->get(($this->setupUrl)($workspace))->assertSeeLivewire(SetupWorkspace::class);
    })->with(WorkspaceSetupStep::cases());

    it('sends home whoever has nothing to set up', function (): void {
        $workspace = ($this->inSetup)(WorkspaceSetupStep::UseCase);
        $member = User::factory()->create();
        $workspace->users()->attach($member, ['role' => WorkspaceRole::Admin->value]);
        $home = Filament::getUrl($workspace);

        $this->actingAs($member)->get(($this->setupUrl)($workspace))->assertRedirect($home);
        $version = $this->actingAs($workspace->owner)->get(($this->setupUrl)($workspace))->inertiaPage()['version'];
        $this->actingAs($member)->get(($this->setupUrl)($workspace), ['X-Inertia' => 'true', 'X-Inertia-Version' => $version])->assertConflict()->assertHeader('X-Inertia-Location', $home);

        $workspace->forceFill(['onboarding_step' => null])->save();
        $this->actingAs($workspace->owner)->get(($this->setupUrl)($workspace))->assertRedirect($home);
    });

    it('lets only the owner answer, whatever the role', function (string $method, string $path, WorkspaceSetupStep $step, array $input): void {
        $workspace = ($this->inSetup)($step);
        $admin = User::factory()->create();
        $workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);

        $this->actingAs($admin)->json($method, ($this->setupUrl)($workspace, $path), $input)->assertForbidden();
        $this->actingAs(User::factory()->withWorkspace()->create())->json($method, ($this->setupUrl)($workspace, $path), $input)->assertNotFound();

        expect($workspace->refresh()->onboarding_step)->toBe($step);
        Mail::assertNothingOutgoing();
    })->with([
        'connect' => ['POST', 'mailbox', WorkspaceSetupStep::Email, ['provider' => 'gmail']],
        'skip' => ['DELETE', 'mailbox', WorkspaceSetupStep::Email, []],
        'back' => ['PUT', 'mailbox', WorkspaceSetupStep::UseCase, []],
        'sharing' => ['PUT', 'sharing', WorkspaceSetupStep::Sharing, ['tier' => 'metadata_only']],
        'use case' => ['PUT', 'use-case', WorkspaceSetupStep::UseCase, ['onboarding_use_case' => 'other']],
        'invitations' => ['POST', 'invitations', WorkspaceSetupStep::Invite, ['emails' => 'ana@gmail.com', 'role' => 'member']],
    ]);

    it('offers the likely mailbox first and leaves for its provider', function (): void {
        $workspace = ($this->inSetup)(WorkspaceSetupStep::Email, ['email' => 'hannah@outlook.com']);
        $page = $this->get(($this->setupUrl)($workspace));

        expect($page->inertiaProps('question'))->toBe(['providers' => ['azure', 'gmail'], 'likely' => 'azure']);
        $url = $this->postJson(($this->setupUrl)($workspace, 'mailbox'), ['provider' => 'gmail'])->json('url');
        expect($url)->toContain('gmail');
        $this->postJson(($this->setupUrl)($workspace, 'mailbox'), ['provider' => 'yahoo'])->assertJsonValidationErrors('provider');
    });

    it('goes past the mailbox when there is none to connect', function (): void {
        config()->set(['services.gmail.client_id' => null, 'services.azure.client_id' => null]);
        $workspace = ($this->inSetup)(WorkspaceSetupStep::Email);

        $this->get(($this->setupUrl)($workspace))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('step', WorkspaceSetupStep::UseCase->view())->where('question.canGoBack', false));
    });

    it('skips the mailbox and comes back to it', function (): void {
        $workspace = ($this->inSetup)(WorkspaceSetupStep::Email);

        $this->deleteJson(($this->setupUrl)($workspace, 'mailbox'))->assertOk();
        expect($workspace->refresh()->onboarding_step)->toBe(WorkspaceSetupStep::UseCase)
            ->and($this->get(($this->setupUrl)($workspace))->inertiaProps('question.canGoBack'))->toBeTrue();
        $this->putJson(($this->setupUrl)($workspace, 'mailbox'))->assertOk();
        expect($workspace->refresh()->onboarding_step)->toBe(WorkspaceSetupStep::Email);
    });

    it('asks a connected mailbox what the workspace sees, and saves it', function (): void {
        $workspace = ($this->inSetup)(WorkspaceSetupStep::Email);
        $mailbox = ($this->mailbox)($workspace);
        People::factory()->count(2)->create(['workspace_id' => $workspace->getKey(), 'creation_source' => 'mailbox']);
        People::factory()->create(['workspace_id' => $workspace->getKey(), 'creation_source' => 'web']);

        $question = $this->get(($this->setupUrl)($workspace))->inertiaProps('question');
        expect($question['mailbox'])->toBe(['provider' => 'gmail', 'address' => 'hannah@northwind.studio', 'isActive' => true])
            ->and($question['found'])->toBe(trans_choice('filament/pages/workspaces.setup_workspace.preview.found', 2))
            ->and(array_column($question['tiers'], 'value'))->toBe([EmailPrivacyTier::METADATA_ONLY->value, EmailPrivacyTier::SUBJECT->value]);

        $this->putJson(($this->setupUrl)($workspace, 'sharing'), ['tier' => EmailPrivacyTier::FULL->value])->assertJsonValidationErrors('tier');
        $this->putJson(($this->setupUrl)($workspace, 'sharing'), ['tier' => EmailPrivacyTier::SUBJECT->value])->assertOk();

        expect($workspace->refresh()->onboarding_step)->toBe(WorkspaceSetupStep::UseCase)
            ->and($mailbox->refresh()->sharing_tier)->toBe(EmailPrivacyTier::SUBJECT);
    });

    it('saves what the workspace is for', function (): void {
        $workspace = ($this->inSetup)(WorkspaceSetupStep::UseCase);
        $save = fn (array $input): TestResponse => $this->putJson(($this->setupUrl)($workspace, 'use-case'), $input);

        $save([])->assertJsonValidationErrors('onboarding_use_case');
        $save(['onboarding_use_case' => 'sales'])->assertJsonValidationErrors(['onboarding_context' => __('filament/pages/workspaces.create_workspace.validation.context_required')]);
        $save(['onboarding_use_case' => 'sales', 'onboarding_context' => ['sourcing']])->assertJsonValidationErrors('onboarding_context');
        $save(['onboarding_use_case' => 'other', 'onboarding_other_use_case' => str_repeat('a', 121)])->assertJsonValidationErrors('onboarding_other_use_case');
        $save(['onboarding_use_case' => 'sales', 'onboarding_context' => ['outbound']])->assertOk();

        expect($workspace->refresh())
            ->onboarding_use_case->toBe(OnboardingUseCase::Sales)
            ->onboarding_context->toBe(['outbound'])
            ->onboarding_step->toBe(WorkspaceSetupStep::Invite);
    });

    it('invites the team, finishes and says so on the page it leads to', function (): void {
        $workspace = ($this->inSetup)(WorkspaceSetupStep::Invite);

        $this->postJson(($this->setupUrl)($workspace, 'invitations'), ['emails' => 'ana@gmail.com, ben@gmail.com', 'role' => WorkspaceRole::Admin->value])
            ->assertOk()->assertJsonPath('url', rtrim((string) Filament::getUrl($workspace), '/'));

        expect($workspace->refresh()->onboarding_step)->toBeNull()
            ->and($workspace->workspaceInvitations()->pluck('role', 'email')->sortKeys()->all())->toBe(['ana@gmail.com' => 'admin', 'ben@gmail.com' => 'admin'])
            ->and(flashedNotifications()->pluck('title')->last())->toBe(__('filament/pages/workspaces.create_workspace.notifications.workspace_created.title'));
    });

    it('finishes without inviting anyone, once', function (): void {
        $workspace = ($this->inSetup)(WorkspaceSetupStep::Invite);
        $finish = fn (): TestResponse => $this->postJson(($this->setupUrl)($workspace, 'invitations'), ['emails' => '', 'role' => 'member']);

        $finish()->assertJsonPath('url', rtrim((string) Filament::getUrl($workspace), '/'));
        $finish()->assertJsonPath('url', null);
        expect($workspace->workspaceInvitations()->exists())->toBeFalse();
    });

    it('sends no invitation while one address, the number or the role is refused', function (string $emails, string $role, string $refused): void {
        $workspace = ($this->inSetup)(WorkspaceSetupStep::Invite);

        $this->postJson(($this->setupUrl)($workspace, 'invitations'), ['emails' => $emails, 'role' => $role])->assertJsonValidationErrors($refused);

        expect($workspace->refresh()->onboarding_step)->toBe(WorkspaceSetupStep::Invite)
            ->and($workspace->workspaceInvitations()->exists())->toBeFalse();
    })->with([
        'an address that is none' => ['ana@gmail.com, not-an-address', 'member', 'emails'],
        'too many' => [implode(',', array_map(static fn (int $number): string => "person{$number}@gmail.com", range(0, WorkspaceInvitation::MAX_INVITES_PER_SUBMISSION))), 'member', 'emails'],
        'owner as a role' => ['ana@gmail.com', 'owner', 'role'],
    ]);

    it('holds the limit of invitations a minute', function (): void {
        $workspace = ($this->inSetup)(WorkspaceSetupStep::Invite);
        $tenOf = fn (string $name): string => implode(',', array_map(static fn (int $number): string => "{$name}{$number}@gmail.com", range(1, 10)));
        foreach (['ana', 'ben'] as $name) {
            $this->postJson(($this->setupUrl)($workspace, 'invitations'), ['emails' => $tenOf($name), 'role' => 'member'])->assertOk();
            $workspace->refresh()->forceFill(['onboarding_step' => WorkspaceSetupStep::Invite])->save();
        }

        $this->postJson(($this->setupUrl)($workspace, 'invitations'), ['emails' => 'one.more@gmail.com', 'role' => 'member'])->assertJsonValidationErrors('emails');
        expect($workspace->workspaceInvitations()->count())->toBe(20);
    });

    it('leaves the answer of another tab as it is', function (): void {
        $workspace = ($this->inSetup)(WorkspaceSetupStep::UseCase);
        $this->putJson(($this->setupUrl)($workspace, 'use-case'), ['onboarding_use_case' => 'other'])->assertOk();

        $this->putJson(($this->setupUrl)($workspace, 'use-case'), ['onboarding_use_case' => 'sales', 'onboarding_context' => ['outbound']])->assertOk();
        $this->deleteJson(($this->setupUrl)($workspace, 'mailbox'))->assertOk();

        expect($workspace->refresh())->onboarding_use_case->toBe(OnboardingUseCase::Other)->onboarding_step->toBe(WorkspaceSetupStep::Invite);
    });
});
