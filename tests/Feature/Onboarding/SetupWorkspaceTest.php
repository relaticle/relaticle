<?php

declare(strict_types=1);

use App\Actions\Onboarding\ApplyStagePreset;
use App\Actions\Onboarding\MoveWorkspaceSetup;
use App\Actions\Onboarding\SaveOnboardingSharing;
use App\Actions\Onboarding\SaveOnboardingUseCase;
use App\Domain\Onboarding\Actions\FinishWorkspaceSetup;
use App\Domain\Onboarding\Actions\SettleMailboxStep;
use App\Enums\CreationSource;
use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\OnboardingUseCase;
use App\Enums\WorkspaceRole;
use App\Enums\WorkspaceSetupStep;
use App\Features\EmailIntegration;
use App\Features\OnboardSeed;
use App\Features\SetupConversation;
use App\Jobs\Email\SyncSubscriberJob;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Support\CurrentWorkspace;
use App\Web\Onboarding\Controllers\SetupInvitationController;
use App\Web\Onboarding\Controllers\SetupMailboxController;
use App\Web\Onboarding\Controllers\SetupSharingController;
use App\Web\Onboarding\Controllers\SetupUseCaseController;
use App\Web\Onboarding\Controllers\WorkspaceSetupController;
use App\Web\Onboarding\ViewModels\WorkspaceSetupViewModel;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\OnboardSeed\Contracts\ModelSeederInterface;
use Relaticle\OnboardSeed\ModelSeeders\CompanySeeder;
use Relaticle\OnboardSeed\ModelSeeders\PeopleSeeder;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(
    WorkspaceSetupController::class,
    WorkspaceSetupViewModel::class,
    SetupMailboxController::class,
    SetupSharingController::class,
    SetupUseCaseController::class,
    SetupInvitationController::class,
    SettleMailboxStep::class,
    FinishWorkspaceSetup::class,
    SaveOnboardingSharing::class,
    SaveOnboardingUseCase::class,
    ApplyStagePreset::class,
    MoveWorkspaceSetup::class,
);

beforeEach(function (): void {
    Feature::define(EmailIntegration::class, false);
});

function workspaceInSetup(User $user, string $name = 'Northwind Studio'): Workspace
{
    test()->actingAs($user)->postJson(route('app.new.store'), [
        'name' => $name,
        'slug' => Str::slug($name),
        'is_slug_derived' => true,
        'is_first_run' => $user->ownedWorkspaces()->doesntExist(),
        'user_name' => $user->name,
    ])->assertOk();

    $workspace = $user->fresh()->currentWorkspace;

    resolve(CurrentWorkspace::class)->set($workspace);

    return $workspace;
}

function workspaceAtInvite(User $user, string $name = 'Northwind Studio'): Workspace
{
    $workspace = workspaceInSetup($user, $name);

    setupUseCaseSave($workspace, ['onboarding_use_case' => OnboardingUseCase::Other->value])->assertOk();

    return $workspace->fresh();
}

function setupPath(Workspace $workspace, string $path = ''): string
{
    return rtrim("/app/{$workspace->slug}/setup/{$path}", '/');
}

/**
 * @return array<string, mixed>
 */
function setupPageOf(Workspace $workspace): array
{
    return test()->get(setupPath($workspace))->assertOk()->inertiaPage()['props'];
}

/**
 * @param  array<string, mixed>  $input
 */
function setupUseCaseSave(Workspace $workspace, array $input): TestResponse
{
    return test()->putJson(setupPath($workspace, 'use-case'), $input);
}

function setupSharingSave(Workspace $workspace, string $tier): TestResponse
{
    return test()->putJson(setupPath($workspace, 'sharing'), ['tier' => $tier]);
}

function setupFinish(Workspace $workspace, string $emails = '', string $role = 'member'): TestResponse
{
    return test()->postJson(setupPath($workspace, 'invitations'), ['emails' => $emails, 'role' => $role]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function connectedMailboxFor(User $user, Workspace $workspace, array $attributes = []): ConnectedAccount
{
    return ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'user_id' => $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'email_address' => 'olivia@northwind.test',
        ...$attributes,
    ]));
}

/**
 * @param  array<string, mixed>  $attributes
 */
function mailOf(User $user, Workspace $workspace, ConnectedAccount $account, EmailPrivacyTier $tier, array $attributes = []): Email
{
    return Email::factory()->create([
        'workspace_id' => $workspace->getKey(),
        'user_id' => $user->getKey(),
        'connected_account_id' => $account->getKey(),
        'privacy_tier' => $tier,
        ...$attributes,
    ]);
}

function bindSeederFailingOnAQuery(): void
{
    app()->bind(CompanySeeder::class, fn (): ModelSeederInterface => new class implements ModelSeederInterface
    {
        public function seed(Workspace $workspace, Authenticatable $user): void
        {
            $level = DB::transactionLevel();
            $savepoint = $level > 1 ? "trans{$level}" : 'seeder_probe';

            if ($level === 1) {
                DB::unprepared("savepoint {$savepoint}");
            }

            try {
                DB::select('select * from a_table_that_does_not_exist');
            } catch (QueryException $exception) {
                DB::unprepared("rollback to savepoint {$savepoint}");

                throw $exception;
            }
        }

        public function customAttributes(): Collection
        {
            return collect();
        }

        public function initialize(): ModelSeederInterface
        {
            return $this;
        }
    });
}

function stageNamesOf(Workspace $workspace): array
{
    return CustomAttribute::query()->withoutGlobalScopes()
        ->where('tenant_id', $workspace->getKey())
        ->where('code', OpportunityField::STAGE->value)
        ->sole()
        ->options()->withoutGlobalScopes()->orderBy('sort_order')->pluck('name')->all();
}

it('asks for the use case on the setup page', function (): void {
    $workspace = workspaceInSetup(User::factory()->create());

    $page = setupPageOf($workspace);

    expect($page['step'])->toBe(WorkspaceSetupStep::UseCase->view())
        ->and(array_column($page['question']['choices'], 'value'))->toBe(array_column(OnboardingUseCase::cases(), 'value'))
        ->and($page['urls']['useCase'])->toBe(route('app.setup.use-case.update', ['workspace' => $workspace->slug]));
});

it('stays on the setup page after the use case even when a setup conversation exists', function (): void {
    Feature::define(SetupConversation::class, true);
    $workspace = workspaceInSetup(User::factory()->create());

    setupUseCaseSave($workspace, ['onboarding_use_case' => OnboardingUseCase::Other->value])->assertOk();

    expect($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::Invite)
        ->and(flashedNotifications()->pluck('title')->all())->not->toContain(__('filament/pages/workspaces.create_workspace.notifications.workspace_created.title'));
});

it('lands an additional workspace on the dashboard once the invite step is done', function (): void {
    Feature::define(SetupConversation::class, true);
    $workspace = workspaceInSetup(User::factory()->withPersonalWorkspace()->create(), 'Second Corp');

    setupUseCaseSave($workspace, ['onboarding_use_case' => OnboardingUseCase::Other->value])->assertOk();

    setupFinish($workspace)->assertOk()->assertJsonPath('url', rtrim(route('app.home', $workspace), '/'));
});

it('stores the use case chosen after the wizard created the workspace', function (): void {
    $workspace = onboardWorkspace(
        User::factory()->create(),
        ['name' => 'Acme Corp'],
        ['onboarding_use_case' => OnboardingUseCase::Sales->value, 'onboarding_context' => ['outbound']],
    );

    expect($workspace)
        ->slug->toBe('acme-corp')
        ->onboarding_use_case->toBe(OnboardingUseCase::Sales)
        ->onboarding_step->toBeNull();
});

it('previews the pipeline stages each use case creates', function (): void {
    $stages = setupPageOf(workspaceInSetup(User::factory()->create()))['question']['stages'];

    expect(array_column($stages[OnboardingUseCase::Recruiting->value], 'name'))->toBe(array_keys(OnboardingUseCase::Recruiting->pipelineStages()))
        ->and(array_column($stages[OnboardingUseCase::Fundraising->value], 'name'))->toBe(array_keys(OnboardingUseCase::Fundraising->pipelineStages()))
        ->not->toContain('Sourced');
});

it('replaces the default stages with the preset of the chosen use case', function (): void {
    $workspace = workspaceInSetup(User::factory()->create());

    setupUseCaseSave($workspace, ['onboarding_use_case' => OnboardingUseCase::Recruiting->value, 'onboarding_context' => ['sourcing']])->assertOk();

    expect(stageNamesOf($workspace))->toBe(array_keys(OnboardingUseCase::Recruiting->stagePreset()));
});

it('keeps the stages of a workspace that already holds an opportunity', function (): void {
    $workspace = workspaceInSetup(User::factory()->create());
    Opportunity::factory()->for($workspace)->create();

    setupUseCaseSave($workspace, ['onboarding_use_case' => OnboardingUseCase::Recruiting->value, 'onboarding_context' => ['sourcing']])->assertOk();

    expect(stageNamesOf($workspace))->toBe(OpportunityField::STAGE->getOptions());
});

it('seeds sample data at the use case step when no mailbox is connected', function (): void {
    Feature::define(OnboardSeed::class, true);
    $workspace = workspaceInSetup(User::factory()->create());

    expect(Company::query()->where('workspace_id', $workspace->getKey())->exists())->toBeFalse();

    setupUseCaseSave($workspace, ['onboarding_use_case' => OnboardingUseCase::Sales->value, 'onboarding_context' => ['outbound']])->assertOk();

    expect(Company::query()->where('workspace_id', $workspace->getKey())->where('creation_source', CreationSource::SAMPLE)->count())->toBe(4);
});

it('seeds no sample data for an owner who lands in the setup chat', function (): void {
    Feature::define(OnboardSeed::class, true);
    Feature::define(SetupConversation::class, true);
    $workspace = workspaceInSetup(User::factory()->create());

    setupUseCaseSave($workspace, ['onboarding_use_case' => OnboardingUseCase::Sales->value, 'onboarding_context' => ['outbound']])->assertOk();

    expect($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::Invite)
        ->and(Company::query()->where('workspace_id', $workspace->getKey())->exists())->toBeFalse();
});

it('seeds no sample data for an owner who connected a mailbox', function (): void {
    Feature::define(OnboardSeed::class, true);
    $user = User::factory()->create();
    $workspace = workspaceInSetup($user);
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'user_id' => $user->getKey(),
        'workspace_id' => $workspace->getKey(),
    ]));

    setupUseCaseSave($workspace, ['onboarding_use_case' => OnboardingUseCase::Sales->value, 'onboarding_context' => ['outbound']])->assertOk();

    expect(Company::query()->where('workspace_id', $workspace->getKey())->exists())->toBeFalse();
});

it('keeps the use case and moves on to the invite step when the sample seeder fails', function (): void {
    Feature::define(OnboardSeed::class, true);
    bindSeederFailingOnAQuery();
    $workspace = workspaceInSetup(User::factory()->create());

    setupUseCaseSave($workspace, ['onboarding_use_case' => OnboardingUseCase::Recruiting->value, 'onboarding_context' => ['sourcing']])->assertOk();

    expect($workspace->fresh())
        ->onboarding_use_case->toBe(OnboardingUseCase::Recruiting)
        ->onboarding_step->toBe(WorkspaceSetupStep::Invite)
        ->and(stageNamesOf($workspace))->toBe(array_keys(OnboardingUseCase::Recruiting->stagePreset()))
        ->and(Company::query()->where('workspace_id', $workspace->getKey())->exists())->toBeFalse();
});

it('leaves no partial sample set when the sample seeder fails halfway', function (): void {
    Feature::define(OnboardSeed::class, true);
    app()->bind(PeopleSeeder::class, fn (): ModelSeederInterface => new class implements ModelSeederInterface
    {
        public function seed(Workspace $workspace, Authenticatable $user): void
        {
            throw new RuntimeException('The people fixtures could not be read.');
        }

        public function customAttributes(): Collection
        {
            return collect();
        }

        public function initialize(): ModelSeederInterface
        {
            return $this;
        }
    });
    $workspace = workspaceInSetup(User::factory()->create());

    setupUseCaseSave($workspace, ['onboarding_use_case' => OnboardingUseCase::Sales->value, 'onboarding_context' => ['outbound']])->assertOk();

    expect($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::Invite)
        ->and(Company::query()->where('workspace_id', $workspace->getKey())->exists())->toBeFalse();
});

it('seeds no sample data for an additional workspace', function (): void {
    Feature::define(OnboardSeed::class, true);
    $workspace = workspaceInSetup(User::factory()->withPersonalWorkspace()->create(), 'Second Corp');

    setupUseCaseSave($workspace, ['onboarding_use_case' => OnboardingUseCase::Sales->value, 'onboarding_context' => ['outbound']])->assertOk();

    expect(Company::query()->where('workspace_id', $workspace->getKey())->exists())->toBeFalse();
});

it('syncs the owner so the use case tag reaches the mailing list', function (): void {
    config()->set('mailcoach-sdk.enabled_subscribers_sync', true);
    Queue::fake([SyncSubscriberJob::class]);
    $user = User::factory()->create();
    $workspace = workspaceInSetup($user);

    setupUseCaseSave($workspace, ['onboarding_use_case' => OnboardingUseCase::Other->value])->assertOk();

    Queue::assertPushed(SyncSubscriberJob::class, fn (SyncSubscriberJob $job): bool => invade($job)->userId === (string) $user->getKey());
});

it('ignores a second submit instead of seeding twice', function (): void {
    Feature::define(OnboardSeed::class, true);
    $user = User::factory()->create();
    $workspace = workspaceInSetup($user);
    $input = ['onboarding_use_case' => OnboardingUseCase::Sales->value, 'onboarding_context' => ['outbound']];

    resolve(SaveOnboardingUseCase::class)->execute($user, $workspace, $input, null);

    expect(resolve(SaveOnboardingUseCase::class)->execute($user, $workspace->fresh(), $input, null))->toBeFalse();

    expect(Company::query()->where('workspace_id', $workspace->getKey())->count())->toBe(4);
});

it('refuses to save a use case for someone who does not own the workspace', function (): void {
    $workspace = workspaceInSetup(User::factory()->create());
    $member = User::factory()->create();

    expect(fn () => resolve(SaveOnboardingUseCase::class)->execute($member, $workspace, ['onboarding_use_case' => 'other'], null))
        ->toThrow(HttpException::class);
});

it('stores what the owner says about the use case', function (array $input, ?string $other, ?array $context): void {
    $workspace = workspaceInSetup(User::factory()->create(), 'Parish Office');

    setupUseCaseSave($workspace, $input)->assertOk();

    expect($workspace->fresh())
        ->onboarding_use_case->toBe(OnboardingUseCase::from($input['onboarding_use_case']))
        ->onboarding_other_use_case->toBe($other)
        ->onboarding_context->toBe($context);
})->with([
    'the free text of Other' => [['onboarding_use_case' => 'other', 'onboarding_other_use_case' => 'Church donors'], 'Church donors', null],
    'no free text for a named use case' => [['onboarding_use_case' => 'sales', 'onboarding_context' => ['outbound'], 'onboarding_other_use_case' => 'Church donors'], null, ['outbound']],
    'no context where none is offered' => [['onboarding_use_case' => 'other'], null, null],
    'every sub-option picked' => [['onboarding_use_case' => 'sales', 'onboarding_context' => ['outbound', 'inbound']], null, ['outbound', 'inbound']],
]);

it('rejects Other text over 120 characters when the action runs directly', function (): void {
    $user = User::factory()->create();
    $workspace = workspaceInSetup($user, 'Tampered Other Co');

    expect(fn () => resolve(SaveOnboardingUseCase::class)->execute($user, $workspace, [
        'onboarding_use_case' => OnboardingUseCase::Other->value,
        'onboarding_other_use_case' => str_repeat('a', 121),
    ], null))->toThrow(ValidationException::class);

    expect($workspace->fresh())
        ->onboarding_use_case->toBeNull()
        ->onboarding_step->toBe(WorkspaceSetupStep::UseCase);
});

it('drops Other text when the action runs directly with a named use case', function (): void {
    $user = User::factory()->create();
    $workspace = workspaceInSetup($user, 'Direct Action Co');

    resolve(SaveOnboardingUseCase::class)->execute($user, $workspace, [
        'onboarding_use_case' => OnboardingUseCase::Sales->value,
        'onboarding_context' => ['outbound'],
        'onboarding_other_use_case' => 'Church donors',
    ], null);

    expect($workspace->fresh()->onboarding_other_use_case)->toBeNull();
});

it('rejects sub-options that belong to another use case when the action runs directly', function (): void {
    $user = User::factory()->create();
    $workspace = workspaceInSetup($user, 'Foreign Context Co');

    expect(fn () => resolve(SaveOnboardingUseCase::class)->execute($user, $workspace, [
        'onboarding_use_case' => OnboardingUseCase::Recruiting->value,
        'onboarding_context' => ['outbound'],
    ], null))->toThrow(ValidationException::class);

    expect($workspace->fresh()->onboarding_use_case)->toBeNull();
});

it('requires a use case for an additional workspace as well', function (): void {
    $workspace = workspaceInSetup(User::factory()->withPersonalWorkspace()->create(), 'Second Workspace');

    setupUseCaseSave($workspace, [])->assertJsonValidationErrors('onboarding_use_case');

    expect($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::UseCase);
});

it('moves the setup only from the step it is on', function (): void {
    $user = User::factory()->create();
    $workspace = workspaceInSetup($user);

    $moved = resolve(MoveWorkspaceSetup::class)->execute($user, $workspace, WorkspaceSetupStep::UseCase, WorkspaceSetupStep::Invite);

    expect($moved)->toBeTrue()
        ->and($workspace->onboarding_step)->toBe(WorkspaceSetupStep::Invite)
        ->and($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::Invite);
});

it('does not move the setup when the workspace is on another step', function (): void {
    $user = User::factory()->create();
    $workspace = workspaceInSetup($user);

    $moved = resolve(MoveWorkspaceSetup::class)->execute($user, $workspace, WorkspaceSetupStep::Sharing, WorkspaceSetupStep::Invite);

    expect($moved)->toBeFalse()
        ->and($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::UseCase);
});

it('does not move a finished workspace back into setup', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;

    $moved = resolve(MoveWorkspaceSetup::class)->execute($user, $workspace, WorkspaceSetupStep::UseCase, WorkspaceSetupStep::Invite);

    expect($moved)->toBeFalse()
        ->and($workspace->fresh()->onboarding_step)->toBeNull();
});

it('reloads the passed workspace when another request already moved the step', function (): void {
    $user = User::factory()->create();
    $workspace = workspaceInSetup($user);
    $stale = $workspace->fresh();

    $workspace->update(['onboarding_step' => WorkspaceSetupStep::Sharing]);

    $moved = resolve(MoveWorkspaceSetup::class)->execute($user, $stale, WorkspaceSetupStep::UseCase, WorkspaceSetupStep::Invite);

    expect($moved)->toBeFalse()
        ->and($stale->onboarding_step)->toBe(WorkspaceSetupStep::Sharing);
});

it('refuses to move the setup for someone who does not own the workspace', function (): void {
    $workspace = workspaceInSetup(User::factory()->create());

    expect(fn () => resolve(MoveWorkspaceSetup::class)->execute(User::factory()->create(), $workspace, WorkspaceSetupStep::UseCase, WorkspaceSetupStep::Invite))
        ->toThrow(HttpException::class);

    expect($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::UseCase);
});

it('leaves a workspace that already has a use case as it is', function (): void {
    $user = User::factory()->create();
    $workspace = workspaceInSetup($user);

    $workspace->update(['onboarding_use_case' => OnboardingUseCase::Sales]);

    expect(resolve(SaveOnboardingUseCase::class)->execute($user, $workspace, ['onboarding_use_case' => 'other'], null))->toBeFalse();

    expect($workspace->fresh())
        ->onboarding_use_case->toBe(OnboardingUseCase::Sales)
        ->onboarding_step->toBe(WorkspaceSetupStep::UseCase);
});

it('starts on the use case when the email feature is off', function (): void {
    $workspace = workspaceInSetup(User::factory()->create());

    expect($workspace->onboarding_step)->toBe(WorkspaceSetupStep::UseCase);
});

describe('connect email', function (): void {
    beforeEach(function (): void {
        Feature::define(EmailIntegration::class, true);
        config()->set('services.azure.client_id', 'azure-client');
    });

    it('offers the providers the install has, and moves past the mailbox without one', function (?string $gmail, ?string $azure, array $providers, WorkspaceSetupStep $step): void {
        config()->set(['services.gmail.client_id' => $gmail, 'services.azure.client_id' => $azure]);
        $workspace = workspaceInSetup(User::factory()->create(['email' => 'olivia@northwind.test']));

        $page = setupPageOf($workspace);

        expect($page['step'])->toBe($step->view())
            ->and($workspace->fresh()->onboarding_step)->toBe($step)
            ->and($step === WorkspaceSetupStep::Email ? $page['question'] : $page['question']['canGoBack'])
            ->toBe($step === WorkspaceSetupStep::Email ? ['providers' => $providers, 'likely' => null] : false);
    })->with([
        'both' => ['gmail-client', 'azure-client', ['gmail', 'azure'], WorkspaceSetupStep::Email],
        'only Google' => ['gmail-client', null, ['gmail'], WorkspaceSetupStep::Email],
        'only Microsoft' => [null, 'azure-client', ['azure'], WorkspaceSetupStep::Email],
        'none' => [null, null, [], WorkspaceSetupStep::UseCase],
    ]);

    it('points at no provider the install does not offer', function (): void {
        config()->set('services.azure.client_id');
        $user = User::factory()->create();
        UserSocialAccount::factory()->for($user)->create(['provider_name' => 'microsoft']);

        expect(setupPageOf(workspaceInSetup($user))['question'])->toBe(['providers' => ['gmail'], 'likely' => null]);
    });

    it('signs the connect link for the offered provider', function (string $provider): void {
        $workspace = workspaceInSetup(User::factory()->create());

        $url = $this->postJson(setupPath($workspace, 'mailbox'), ['provider' => $provider])->assertOk()->json('url');

        assertMailboxOAuthRedirectUrl($url, $provider, $workspace);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        expect($query['return'] ?? null)->toBe(route('app.setup', ['workspace' => $workspace->slug]));
    })->with(['gmail', 'azure']);

    it('refuses a connect for a provider the install does not offer', function (string $provider): void {
        config()->set('services.azure.client_id');
        $workspace = workspaceInSetup(User::factory()->create());

        $this->postJson(setupPath($workspace, 'mailbox'), ['provider' => $provider])->assertJsonValidationErrors('provider')->assertJsonMissingPath('url');
    })->with(['azure', 'yahoo', '']);

    it('ignores a connect when the email feature was switched off or the workspace moved on', function (Closure $change): void {
        $workspace = workspaceInSetup(User::factory()->create());
        $change($workspace);

        expect($this->postJson(setupPath($workspace, 'mailbox'), ['provider' => 'gmail'])->assertOk()->json('url'))->toBeNull();
    })->with([
        'feature off' => [function (Workspace $workspace): void {
            Feature::define(EmailIntegration::class, false);
            Feature::flushCache();
        }],
        'moved on' => [fn (Workspace $workspace): bool => $workspace->update(['onboarding_step' => WorkspaceSetupStep::UseCase])],
    ]);

    it('stays quiet when back is asked twice', function (): void {
        $workspace = workspaceInSetup(User::factory()->create());
        $this->deleteJson(setupPath($workspace, 'mailbox'))->assertOk();

        $this->putJson(setupPath($workspace, 'mailbox'))->assertOk();
        $this->putJson(setupPath($workspace, 'mailbox'))->assertOk();

        expect($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::Email);
    });

    it('offers no way back to connect once a mailbox is connected or the feature is off', function (Closure $change): void {
        $user = User::factory()->create();
        $workspace = workspaceInSetup($user);
        $this->deleteJson(setupPath($workspace, 'mailbox'))->assertOk();
        $change($user, $workspace);

        expect(setupPageOf($workspace)['question']['canGoBack'])->toBeFalse();
        $this->putJson(setupPath($workspace, 'mailbox'))->assertOk();

        expect($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::UseCase);
    })->with([
        'mailbox connected' => [fn (User $user, Workspace $workspace): ConnectedAccount => connectedMailboxFor($user, $workspace)],
        'feature off' => [function (User $user, Workspace $workspace): void {
            Feature::define(EmailIntegration::class, false);
            Feature::flushCache();
        }],
    ]);

    it('moves on to the use case when the feature is switched off mid-setup', function (bool $connected): void {
        $user = User::factory()->create();
        $workspace = workspaceInSetup($user);
        if ($connected) {
            connectedMailboxFor($user, $workspace);
            setupPageOf($workspace);
            expect($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::Sharing);
        }

        Feature::define(EmailIntegration::class, false);
        Feature::flushCache();

        expect(setupPageOf($workspace)['step'])->toBe(WorkspaceSetupStep::UseCase->view())
            ->and($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::UseCase);
    })->with(['on the connect step' => false, 'on the sharing step' => true]);

    it('moves on to the sharing step when a mailbox is already connected', function (): void {
        $user = User::factory()->create();
        $workspace = workspaceInSetup($user);
        connectedMailboxFor($user, $workspace);

        expect(setupPageOf($workspace)['step'])->toBe(WorkspaceSetupStep::Sharing->view())
            ->and($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::Sharing);
    });

    it('puts the provider the owner most likely uses first', function (array $socials, string $email, ?string $likely, array $providers): void {
        $user = User::factory()->create(['email' => $email]);
        foreach ($socials as $days => $social) {
            UserSocialAccount::factory()->for($user)->create(['provider_name' => $social, 'created_at' => now()->subDays(count($socials) - $days)]);
        }

        expect(setupPageOf(workspaceInSetup($user))['question'])->toBe(['providers' => $providers, 'likely' => $likely]);
    })->with([
        'signed up with Google' => [['google'], 'olivia@northwind.test', 'gmail', ['gmail', 'azure']],
        'signed up with Microsoft' => [['microsoft'], 'olivia@northwind.test', 'azure', ['azure', 'gmail']],
        'Microsoft linked last' => [['google', 'microsoft'], 'olivia@northwind.test', 'azure', ['azure', 'gmail']],
        'Google linked last' => [['microsoft', 'google'], 'olivia@northwind.test', 'gmail', ['gmail', 'azure']],
        'a Gmail address' => [[], 'olivia@gmail.com', 'gmail', ['gmail', 'azure']],
        'an Outlook address' => [[], 'olivia@outlook.com', 'azure', ['azure', 'gmail']],
        'nothing hints' => [[], 'olivia@northwind.test', null, ['gmail', 'azure']],
        'a social account that is no mailbox' => [['github'], 'olivia@northwind.test', null, ['gmail', 'azure']],
    ]);

    it('keeps the use case from a step that does not ask for it', function (): void {
        $workspace = workspaceInSetup(User::factory()->create());

        setupUseCaseSave($workspace, ['onboarding_use_case' => OnboardingUseCase::Other->value])->assertOk();

        expect($workspace->fresh())
            ->onboarding_use_case->toBeNull()
            ->onboarding_other_use_case->toBeNull()
            ->onboarding_step->toBe(WorkspaceSetupStep::Email);
    });

    it('lands on sharing after a successful connect, with participants only chosen', function (): void {
        $user = User::factory()->create();
        $workspace = workspaceInSetup($user);
        connectedMailboxFor($user, $workspace);

        $question = setupPageOf($workspace)['question'];

        expect($question['mailbox'])->toBe(['provider' => 'gmail', 'address' => 'olivia@northwind.test', 'isActive' => true])
            ->and($question['tier'])->toBe(EmailPrivacyTier::METADATA_ONLY->value)
            ->and($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::Sharing);
    });

    it('preselects the level the owner would get, falling back to participants only', function (?EmailPrivacyTier $workspaceDefault, ?EmailPrivacyTier $mailboxLevel, EmailPrivacyTier $expected): void {
        $user = User::factory()->create();
        $workspace = workspaceInSetup($user);
        if ($workspaceDefault instanceof EmailPrivacyTier) {
            $workspace->update(['default_email_sharing_tier' => $workspaceDefault]);
        }
        connectedMailboxFor($user, $workspace)->forceFill(['sharing_tier' => $mailboxLevel])->save();

        expect(setupPageOf($workspace)['question']['tier'])->toBe($expected->value);
    })->with([
        'workspace participants only' => [EmailPrivacyTier::METADATA_ONLY, null, EmailPrivacyTier::METADATA_ONLY],
        'workspace subject' => [EmailPrivacyTier::SUBJECT, null, EmailPrivacyTier::SUBJECT],
        'workspace full' => [EmailPrivacyTier::FULL, null, EmailPrivacyTier::METADATA_ONLY],
        'workspace private' => [EmailPrivacyTier::PRIVATE, null, EmailPrivacyTier::METADATA_ONLY],
        'mailbox subject' => [null, EmailPrivacyTier::SUBJECT, EmailPrivacyTier::SUBJECT],
        'mailbox full' => [null, EmailPrivacyTier::FULL, EmailPrivacyTier::METADATA_ONLY],
    ]);

    it('applies the chosen level to the owner\'s mail that synced before the choice and to no other mail', function (EmailPrivacyTier $chosen, EmailPrivacyTier $before): void {
        $user = User::factory()->create();
        $workspace = workspaceInSetup($user);
        $account = connectedMailboxFor($user, $workspace);
        $colleague = User::factory()->create();
        $ownMail = mailOf($user, $workspace, $account, $before);
        $customizedMail = mailOf($user, $workspace, $account, $before, ['privacy_tier_customized' => true]);
        $colleagueMail = mailOf($colleague, $workspace, connectedMailboxFor($colleague, $workspace, ['email_address' => 'sam@northwind.test']), $before);
        setupPageOf($workspace);

        setupSharingSave($workspace, $chosen->value)->assertOk();

        expect($account->fresh()->sharing_tier)->toBe($chosen)
            ->and($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::UseCase)
            ->and($ownMail->fresh()->privacy_tier)->toBe($chosen)
            ->and($customizedMail->fresh()->privacy_tier)->toBe($before)
            ->and($colleagueMail->fresh()->privacy_tier)->toBe($before);
    })->with([
        'subject' => [EmailPrivacyTier::SUBJECT, EmailPrivacyTier::METADATA_ONLY],
        'participants only' => [EmailPrivacyTier::METADATA_ONLY, EmailPrivacyTier::SUBJECT],
    ]);

    it('shows the sharing step without an address once the mailbox is gone', function (): void {
        $user = User::factory()->create();
        $workspace = workspaceInSetup($user);
        $account = connectedMailboxFor($user, $workspace);
        setupPageOf($workspace);

        $account->delete();
        $page = setupPageOf($workspace);

        expect($page['step'])->toBe(WorkspaceSetupStep::Sharing->view())
            ->and($page['question']['mailbox'])->toBeNull()
            ->and($page['question']['found'])->toBeNull()
            ->and($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::Sharing);
    });

    it('refuses a level the step does not offer', function (string $tier): void {
        $user = User::factory()->create();
        $workspace = workspaceInSetup($user);
        $mailbox = connectedMailboxFor($user, $workspace);
        setupPageOf($workspace);

        setupSharingSave($workspace, $tier)->assertJsonValidationErrors('tier');

        expect($mailbox->fresh()->sharing_tier)->toBeNull()
            ->and($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::Sharing);
    })->with([EmailPrivacyTier::FULL->value, EmailPrivacyTier::PRIVATE->value, 'nonsense']);

    it('leaves the mailbox level alone when a stale tab saves after the setup moved on', function (): void {
        $user = User::factory()->create();
        $workspace = workspaceInSetup($user);
        $mailbox = connectedMailboxFor($user, $workspace);
        setupPageOf($workspace);

        resolve(MoveWorkspaceSetup::class)->execute($user, $workspace, WorkspaceSetupStep::Sharing, WorkspaceSetupStep::UseCase);
        setupSharingSave($workspace, EmailPrivacyTier::SUBJECT->value)->assertOk();

        expect($mailbox->fresh()->sharing_tier)->toBeNull()
            ->and($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::UseCase);
    });

    it('offers no way back to connect after the sharing step', function (): void {
        $user = User::factory()->create();
        $workspace = workspaceInSetup($user);
        connectedMailboxFor($user, $workspace);
        setupPageOf($workspace);

        setupSharingSave($workspace, EmailPrivacyTier::METADATA_ONLY->value)->assertOk();

        expect(setupPageOf($workspace)['question']['canGoBack'])->toBeFalse();
    });

    it('shows how many people the mailbox has created so far', function (int $mailboxPeople, string $found): void {
        $user = User::factory()->create();
        $workspace = workspaceInSetup($user);
        connectedMailboxFor($user, $workspace);
        People::factory()->for($workspace)->count($mailboxPeople)->create(['creation_source' => CreationSource::MAILBOX]);
        People::factory()->for($workspace)->create(['creation_source' => CreationSource::SAMPLE]);
        People::factory()->for($workspace)->create(['creation_source' => CreationSource::MAILBOX, 'deleted_at' => now()]);
        People::factory()->create(['creation_source' => CreationSource::MAILBOX]);

        expect(setupPageOf($workspace)['question']['found'])->toBe($found);
    })->with([
        'none yet' => [0, 'Reading your mailbox'],
        'one person' => [1, '1 person found'],
        'several people' => [3, '3 people found'],
    ]);

    it('asks about sharing for an owner with a mailbox in another workspace, and leaves that mail alone', function (): void {
        $user = User::factory()->withPersonalWorkspace()->create();
        $other = $user->currentWorkspace;
        $otherMailbox = connectedMailboxFor($user, $other);
        $otherMailbox->forceFill(['sharing_tier' => EmailPrivacyTier::FULL])->save();
        $email = mailOf($user, $other, $otherMailbox, EmailPrivacyTier::FULL);
        $workspace = workspaceInSetup($user, 'Second Corp');
        $mailbox = connectedMailboxFor($user, $workspace);

        expect(setupPageOf($workspace)['step'])->toBe(WorkspaceSetupStep::Sharing->view());
        setupSharingSave($workspace, EmailPrivacyTier::SUBJECT->value)->assertOk();

        expect($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::UseCase)
            ->and($mailbox->fresh()->sharing_tier)->toBe(EmailPrivacyTier::SUBJECT)
            ->and($otherMailbox->fresh()->sharing_tier)->toBe(EmailPrivacyTier::FULL)
            ->and($email->fresh()->privacy_tier)->toBe(EmailPrivacyTier::FULL);
    });

    it('still asks about sharing when the only other mailbox was removed, and leaves its mail alone', function (): void {
        $user = User::factory()->withPersonalWorkspace()->create();
        $other = $user->currentWorkspace;
        $removed = connectedMailboxFor($user, $other);
        $email = mailOf($user, $other, $removed, EmailPrivacyTier::FULL);
        $removed->delete();
        $workspace = workspaceInSetup($user, 'Second Corp');
        $mailbox = connectedMailboxFor($user, $workspace);

        expect(setupPageOf($workspace)['step'])->toBe(WorkspaceSetupStep::Sharing->view());
        setupSharingSave($workspace, EmailPrivacyTier::METADATA_ONLY->value)->assertOk();

        expect($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::UseCase)
            ->and($mailbox->fresh()->sharing_tier)->toBe(EmailPrivacyTier::METADATA_ONLY)
            ->and(Email::query()->withoutGlobalScopes()->whereKey($email->getKey())->value('privacy_tier'))->toBe(EmailPrivacyTier::FULL);
    });

    it('asks about sharing whatever status the owner other mailbox is in', function (EmailAccountStatus $status): void {
        $user = User::factory()->withPersonalWorkspace()->create();
        connectedMailboxFor($user, $user->currentWorkspace, ['status' => $status]);
        $workspace = workspaceInSetup($user, 'Second Corp');
        connectedMailboxFor($user, $workspace);

        expect(setupPageOf($workspace)['step'])->toBe(WorkspaceSetupStep::Sharing->view())
            ->and($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::Sharing);
    })->with([EmailAccountStatus::ACTIVE, EmailAccountStatus::ERROR, EmailAccountStatus::REAUTH_REQUIRED]);

    it('moves on without saving when the mailbox was disconnected before the level was saved', function (): void {
        $user = User::factory()->create();
        $workspace = workspaceInSetup($user);
        $mailbox = connectedMailboxFor($user, $workspace);
        setupPageOf($workspace);
        $mailbox->delete();

        setupSharingSave($workspace, EmailPrivacyTier::SUBJECT->value)->assertOk();

        expect($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::UseCase)
            ->and(ConnectedAccount::withTrashed()->find($mailbox->getKey())->sharing_tier)->toBeNull();
    });

    it('keeps the setup on sharing when saving the level fails', function (): void {
        $user = User::factory()->create();
        $workspace = workspaceInSetup($user);
        $mailbox = connectedMailboxFor($user, $workspace);
        setupPageOf($workspace);
        Event::listen('eloquent.updating: '.ConnectedAccount::class, fn (): never => throw new RuntimeException('lock timeout'));
        $this->withoutExceptionHandling();

        expect(fn (): TestResponse => setupSharingSave($workspace, EmailPrivacyTier::SUBJECT->value))->toThrow(RuntimeException::class);

        expect($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::Sharing)
            ->and($mailbox->fresh()->sharing_tier)->toBeNull();
    });

    it('refuses to save a level the sharing step does not offer when the action runs directly', function (EmailPrivacyTier $tier): void {
        $user = User::factory()->create();
        $workspace = workspaceInSetup($user);
        $mailbox = connectedMailboxFor($user, $workspace);
        setupPageOf($workspace);

        expect(fn () => resolve(SaveOnboardingSharing::class)->execute($user, $workspace->fresh(), $tier))
            ->toThrow(fn (HttpException $exception) => expect($exception->getStatusCode())->toBe(422));

        expect($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::Sharing)
            ->and($mailbox->fresh()->sharing_tier)->toBeNull();
    })->with([EmailPrivacyTier::FULL, EmailPrivacyTier::PRIVATE]);

    it('refuses to save a sharing level for someone who does not own the workspace', function (): void {
        $user = User::factory()->create();
        $workspace = workspaceInSetup($user);
        $mailbox = connectedMailboxFor($user, $workspace);
        setupPageOf($workspace);
        $member = User::factory()->create();

        expect(fn () => resolve(SaveOnboardingSharing::class)->execute($member, $workspace->fresh(), EmailPrivacyTier::SUBJECT))
            ->toThrow(fn (HttpException $exception) => expect($exception->getStatusCode())->toBe(403));

        expect($mailbox->fresh()->sharing_tier)->toBeNull()
            ->and($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::Sharing);
    });

    it('claims no sync for a mailbox that is not active', function (EmailAccountStatus $status): void {
        $user = User::factory()->create();
        $workspace = workspaceInSetup($user);
        connectedMailboxFor($user, $workspace, ['status' => $status]);

        $question = setupPageOf($workspace)['question'];

        expect($question['mailbox'])->toBe(['provider' => 'gmail', 'address' => 'olivia@northwind.test', 'isActive' => false])
            ->and($question['found'])->toBeNull();
    })->with([EmailAccountStatus::ERROR, EmailAccountStatus::REAUTH_REQUIRED]);
});

describe('invite team', function (): void {
    it('shows the invite step after the use case, inviting as a member', function (): void {
        $workspace = workspaceAtInvite(User::factory()->create());

        $page = setupPageOf($workspace);

        expect($workspace->onboarding_step)->toBe(WorkspaceSetupStep::Invite)
            ->and($page['step'])->toBe(WorkspaceSetupStep::Invite->view())
            ->and($page['question']['role'])->toBe(WorkspaceRole::Member->value)
            ->and(array_column($page['question']['roles'], 'value'))->toContain(WorkspaceRole::Member->value, WorkspaceRole::Admin->value)
            ->not->toContain('owner');
    });

    it('invites every pasted address with the chosen role and finishes', function (): void {
        $workspace = workspaceAtInvite(User::factory()->create());

        setupFinish($workspace, "maya@northwind.test, leo@northwind.test;\nsam@northwind.test", WorkspaceRole::Admin->value)->assertOk();

        expect($workspace->workspaceInvitations()->pluck('role', 'email')->all())->toEqual([
            'maya@northwind.test' => WorkspaceRole::Admin->value,
            'leo@northwind.test' => WorkspaceRole::Admin->value,
            'sam@northwind.test' => WorkspaceRole::Admin->value,
        ])->and($workspace->fresh()->onboarding_step)->toBeNull()
            ->and(flashedNotifications()->pluck('title')->all())->toContain(__('workspaces.notifications.workspace_invitation_sent.success_many', ['count' => 3]));
    });

    it('invites an address once when it is pasted twice in different case', function (): void {
        $workspace = workspaceAtInvite(User::factory()->create());

        setupFinish($workspace, 'Maya@northwind.test, maya@northwind.test')->assertOk();

        expect($workspace->workspaceInvitations()->pluck('email')->all())->toBe(['maya@northwind.test'])
            ->and(flashedNotifications()->pluck('title')->all())->not->toContain(__('workspaces.notifications.some_invites_failed.title'));
    });

    it('stays on the step and sends nothing for an address it refuses', function (string $emails, string $role, string $refused): void {
        $workspace = workspaceAtInvite(User::factory()->create());

        setupFinish($workspace, $emails, $role)->assertJsonValidationErrors($refused);

        expect($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::Invite)
            ->and($workspace->workspaceInvitations()->count())->toBe(0);
    })->with([
        'an address longer than an invitation holds' => [str_repeat('a', 250).'@northwind.test', 'member', 'emails'],
        'a disposable address' => ['maya@mailinator.com', 'member', 'emails'],
        'a blank role' => ['maya@northwind.test', '', 'role'],
    ]);

    it('finishes and warns when the invitations cannot be sent', function (): void {
        Exceptions::fake();
        $workspace = workspaceAtInvite(User::factory()->create());
        Event::listen('eloquent.creating: '.WorkspaceInvitation::class, fn (): never => throw new RuntimeException('queue is down'));

        setupFinish($workspace, 'maya@northwind.test')->assertOk()->assertJsonPath('url', rtrim(route('app.home', $workspace), '/'));

        $notifications = flashedNotifications();
        Exceptions::assertReported(RuntimeException::class);
        expect($notifications->pluck('title', 'status')->all())->toEqual([
            'warning' => __('filament/pages/workspaces.setup_workspace.invite.not_sent.title'),
            'success' => __('filament/pages/workspaces.create_workspace.notifications.workspace_created.title'),
        ])
            ->and($notifications->firstWhere('status', 'warning')['body'])->toBe(__('filament/pages/workspaces.setup_workspace.invite.not_sent.body'))
            ->and($workspace->fresh()->onboarding_step)->toBeNull()
            ->and($workspace->workspaceInvitations()->count())->toBe(0);
    });

    it('finishes with nothing but separators typed even while rate limited', function (string $separators): void {
        $user = User::factory()->create();
        $workspace = workspaceAtInvite($user);
        RateLimiter::increment('invite-workspace-members:'.$user->id, 60, 20);

        setupFinish($workspace, $separators)->assertOk();

        expect($workspace->fresh()->onboarding_step)->toBeNull()
            ->and($workspace->workspaceInvitations()->count())->toBe(0);
    })->with(['nothing' => '', 'commas' => ',,,', 'a semicolon' => ';']);

    it('finishes and reports the addresses the invite action rejects', function (): void {
        $workspace = workspaceAtInvite(User::factory()->create());
        $teammate = User::factory()->create(['email' => 'leo@northwind.test']);
        $workspace->users()->attach($teammate, ['role' => WorkspaceRole::Member->value]);

        setupFinish($workspace, 'maya@northwind.test, leo@northwind.test')->assertOk();

        expect($workspace->workspaceInvitations()->pluck('email')->all())->toBe(['maya@northwind.test'])
            ->and($workspace->fresh()->onboarding_step)->toBeNull()
            ->and(flashedNotifications()->pluck('title')->all())->toContain(__('workspaces.notifications.some_invites_failed.title'));
    });

    it('stays on the step when the owner has hit the invitation rate limit', function (): void {
        $user = User::factory()->create();
        $workspace = workspaceAtInvite($user);
        RateLimiter::increment('invite-workspace-members:'.$user->id, 60, 20);

        setupFinish($workspace, 'maya@northwind.test')->assertJsonValidationErrors('emails');

        expect($workspace->fresh()->onboarding_step)->toBe(WorkspaceSetupStep::Invite)
            ->and($workspace->workspaceInvitations()->count())->toBe(0);
    });

    it('lands a first workspace on its setup conversation', function (): void {
        Feature::define(SetupConversation::class, true);
        $workspace = workspaceAtInvite(User::factory()->create());

        setupFinish($workspace)->assertOk()
            ->assertJsonPath('url', route('app.chats', ['workspace' => $workspace, 'conversationId' => $workspace->fresh()->setupConversation->id]));

        expect(flashedNotifications()->pluck('title')->all())->toContain(__('filament/pages/workspaces.create_workspace.notifications.workspace_created.title'));
    });

    it('sends nothing when the workspace already finished', function (): void {
        $user = User::factory()->create();
        $workspace = workspaceAtInvite($user);
        resolve(MoveWorkspaceSetup::class)->execute($user, $workspace, WorkspaceSetupStep::Invite, null);

        setupFinish($workspace, 'maya@northwind.test')->assertOk()->assertJsonPath('url', null);

        expect($workspace->workspaceInvitations()->count())->toBe(0)
            ->and(flashedNotifications()->pluck('title')->all())->not->toContain(__('filament/pages/workspaces.create_workspace.notifications.workspace_created.title'));
    });
});
