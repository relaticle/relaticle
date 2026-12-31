<?php

declare(strict_types=1);

use App\Actions\Auth\OpenMfaChallenge;
use App\Domain\Auth\Queries\ConnectorConsentQuery;
use App\Domain\Workspaces\Actions\JoinByInvitation;
use App\Domain\Workspaces\Actions\OpenInvitation;
use App\Enums\DeletionReason;
use App\Features\EmailIntegration;
use App\Filament\Pages\Dashboard;
use App\Http\Middleware\ResumeConnectorAuthorization;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Support\Auth\AuthenticationSession;
use App\Support\Auth\IdentityConfirmation;
use App\Web\Auth\Controllers\ConnectorConsentController;
use App\Web\Auth\Controllers\IdentityCodeController;
use App\Web\Auth\Controllers\IdentityController;
use App\Web\Auth\Controllers\LinkSuggestionController;
use App\Web\Auth\Controllers\TwoFactorChallengeController;
use App\Web\Auth\ViewModels\CodeChallengeViewModel;
use App\Web\Auth\ViewModels\ConnectorConsentViewModel;
use App\Web\Auth\ViewModels\IdentityViewModel;
use App\Web\Auth\ViewModels\LinkSuggestionViewModel;
use App\Web\Frame\Presenters\WaitingNotices;
use App\Web\Workspaces\Controllers\InvitationLinkController;
use App\Web\Workspaces\ViewModels\InvitationLinkViewModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Passport\Client;
use Laravel\Pennant\Feature;
use PragmaRX\Google2FA\Google2FA;

mutates(TwoFactorChallengeController::class, IdentityController::class, IdentityCodeController::class, LinkSuggestionController::class, InvitationLinkController::class, ConnectorConsentController::class);
mutates(CodeChallengeViewModel::class, IdentityViewModel::class, LinkSuggestionViewModel::class, InvitationLinkViewModel::class, ConnectorConsentViewModel::class);
mutates(OpenMfaChallenge::class, OpenInvitation::class, JoinByInvitation::class, ConnectorConsentQuery::class);

beforeEach(function (): void {
    $this->reactFor = function (User $user): User {
        config()->set('relaticle.features.react_pages', ['guests', $user->current_workspace_id]);
        Feature::flushCache();

        return $user;
    };
    $this->member = fn (?Closure $as = null): User => ($this->reactFor)(($as === null ? User::factory() : $as(User::factory()))->withWorkspace()->create());
    $this->wait = Str::before((string) __('auth.throttle'), ':seconds');
});

function drawsStep(TestResponse $response, string $component, ?Closure $props = null): TestResponse
{
    return $response->assertInertia(fn (AssertableInertia $page): AssertableInertia => ($props ?? static fn (AssertableInertia $page): AssertableInertia => $page)($page->component("Steps/{$component}")));
}

describe('the code after a password', function (): void {
    beforeEach(function (): void {
        $this->user = ($this->member)(fn ($factory) => $factory->withConfirmedMfa());
        $this->begin = fn (): TestResponse => $this->post(route('login.store'), ['email' => $this->user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
        $this->answer = fn (array $fields): TestResponse => $this->post(route('two-factor.login.store'), $fields);
    });

    it('asks for it in React, and in the old page without the flag', function (): void {
        ($this->begin)();

        drawsStep($this->get(route('two-factor.login')), 'CodeChallenge', fn (AssertableInertia $page): AssertableInertia => $page
            ->where('heading', 'Two-factor authentication')
            ->where('account', $this->user->email)
            ->where('expired', null)
            ->where('asksRecoveryCode', false)
            ->where('action', route('two-factor.login.store'))
            ->where('exit', ['url' => route('two-factor.cancel'), 'label' => 'Use another account']));
        drawsStep($this->get(route('two-factor.login', ['recovery' => 1])), 'CodeChallenge', fn (AssertableInertia $page): AssertableInertia => $page->where('asksRecoveryCode', true));

        config()->set('relaticle.features.react_pages', []);
        Feature::flushCache();

        $this->get(route('two-factor.login'))->assertOk()->assertViewIs('auth.mfa-challenge')->assertSee('name="code"', false);
    });

    it('names a wrong code under the field it came from', function (): void {
        ($this->begin)();

        ($this->answer)(['code' => '000000'])->assertRedirect(route('two-factor.login'));
        drawsStep($this->get(route('two-factor.login')), 'CodeChallenge', fn (AssertableInertia $page): AssertableInertia => $page
            ->where('asksRecoveryCode', false)
            ->where('errors.code', __('auth.mfa.code_invalid')));

        ($this->answer)(['recovery_code' => 'wrong'])->assertRedirect(route('two-factor.login'));
        drawsStep($this->get(route('two-factor.login')), 'CodeChallenge', fn (AssertableInertia $page): AssertableInertia => $page
            ->where('asksRecoveryCode', true)
            ->where('errors.recovery_code', __('auth.mfa.recovery_invalid')));

        $this->assertGuest();
        ($this->answer)(['code' => resolve(Google2FA::class)->getCurrentOtp('JBSWY3DPEHPK3PXP')])->assertRedirect(Dashboard::getUrl(['tenant' => $this->user->currentWorkspace]));
        $this->assertAuthenticatedAs($this->user);
    });

    it('takes no sixth answer in a minute, and says how long to wait', function (): void {
        ($this->begin)();

        foreach (range(1, 5) as $attempt) {
            ($this->answer)(['code' => '000000']);
        }

        ($this->answer)(['recovery_code' => 'recovery-code-one'])->assertRedirect(route('two-factor.login'));
        drawsStep($this->get(route('two-factor.login')), 'CodeChallenge', fn (AssertableInertia $page): AssertableInertia => $page
            ->where('errors.code', fn (string $error): bool => str_starts_with($error, $this->wait)));
        $this->assertGuest();
    });

    it('says that a sign-in took too long, and starts again', function (): void {
        ($this->begin)();
        $this->travel(1)->hours();

        drawsStep($this->get(route('two-factor.login')), 'CodeChallenge', fn (AssertableInertia $page): AssertableInertia => $page
            ->where('expired', __('auth.mfa.expired'))
            ->where('account', null)
            ->where('exit.label', 'Back to sign in'));
        $this->get(route('two-factor.login'))->assertRedirect(route('login'));
    });

    it('shows nothing to somebody who gave no password', function (): void {
        $this->get(route('two-factor.login'))->assertRedirect(route('login'));
    });
});

describe('who is at the keyboard', function (): void {
    it('offers what the member can prove it with', function (Closure $as, Closure $has, Closure $offers): void {
        $user = ($this->member)($as);
        $has($user);

        drawsStep($this->actingAs($user)->get(route('password.confirm')), 'ConfirmIdentity', fn (AssertableInertia $page): AssertableInertia => $offers($page->where('error', null)));
    })->with([
        'a password' => [fn ($factory) => $factory, fn (User $user): null => null, fn (AssertableInertia $page): AssertableInertia => $page
            ->where('hasPassword', true)->where('passkey', null)->where('providers', [])->where('action', route('password.confirm.store'))],
        'a password and a passkey, and never Google beside them' => [fn ($factory) => $factory, fn (User $user) => [createPasskey($user), UserSocialAccount::factory()->create(['user_id' => $user->id, 'provider_name' => 'google'])], fn (AssertableInertia $page): AssertableInertia => $page
            ->where('hasPassword', true)->where('passkey', ['options' => route('passkey.confirm-options'), 'submit' => route('passkey.confirm')])->where('providers', [])],
        'Google alone' => [fn ($factory) => $factory->socialOnly(), fn (User $user) => UserSocialAccount::factory()->create(['user_id' => $user->id, 'provider_name' => 'google']), fn (AssertableInertia $page): AssertableInertia => $page
            ->where('hasPassword', false)->where('passkey', null)->has('providers', 1)->where('providers.0.label', 'Continue with Google')->where('providers.0.url', route('auth.socialite.confirm.redirect', ['provider' => 'google']))],
    ]);

    it('refuses a wrong password, takes the right one, and stops after six', function (): void {
        $this->actingAs(($this->member)());
        $answer = fn (string $password): TestResponse => $this->from(route('password.confirm'))->post(route('password.confirm.store'), ['password' => $password]);
        $refusedWith = fn (Closure $error): TestResponse => drawsStep($this->get(route('password.confirm')), 'ConfirmIdentity', fn (AssertableInertia $page): AssertableInertia => $page->where('errors.password', $error));

        $answer('wrong')->assertRedirect(route('password.confirm'));
        $refusedWith(fn (string $error): bool => ! str_starts_with($error, $this->wait));

        session()->put('url.intended', '/app/profile');
        $answer('password')->assertRedirect('/app/profile');

        foreach (range(3, 6) as $attempt) {
            $answer('wrong');
        }

        $answer('password')->assertRedirect(route('password.confirm'));
        $refusedWith(fn (string $error): bool => str_starts_with($error, $this->wait));
    });

    it('says once why Google did not confirm', function (): void {
        $user = ($this->member)(fn ($factory) => $factory->socialOnly());
        UserSocialAccount::factory()->create(['user_id' => $user->id, 'provider_name' => 'google']);

        $this->actingAs($user)->get(route('auth.socialite.confirm.callback', ['provider' => 'google', 'error' => 'access_denied']))->assertRedirect(route('password.confirm'));

        drawsStep($this->withHeader('Sec-Fetch-Dest', 'document')->get(route('password.confirm')), 'ConfirmIdentity', fn (AssertableInertia $page): AssertableInertia => $page
            ->where('error', __('auth.confirm.cancelled'))
            ->missingFlash('waiting'));
        expect(resolve(WaitingNotices::class)->pull())->toBe([]);
    });

    it('asks for a code after the password, and tells when none is due', function (): void {
        $user = ($this->member)(fn ($factory) => $factory->withConfirmedMfa());
        $this->actingAs($user);
        AuthenticationSession::markComplete($user);
        IdentityConfirmation::markMfaPending($user, null);

        drawsStep($this->get(route('identity.confirm.mfa')), 'CodeChallenge', fn (AssertableInertia $page): AssertableInertia => $page
            ->where('heading', 'Confirm your identity')
            ->where('account', $user->email)
            ->where('expired', null)
            ->where('action', route('identity.confirm.mfa.store'))
            ->where('exit', ['url' => route('identity.confirm.mfa.cancel'), 'label' => 'Cancel']));

        foreach (range(1, 6) as $attempt) {
            $this->post(route('identity.confirm.mfa.store'), ['code' => '000000'])->assertRedirect(route('identity.confirm.mfa'));
        }

        drawsStep($this->get(route('identity.confirm.mfa')), 'CodeChallenge', fn (AssertableInertia $page): AssertableInertia => $page
            ->where('errors.code', fn (string $error): bool => str_starts_with($error, $this->wait)));

        $this->post(route('identity.confirm.mfa.cancel'));

        drawsStep($this->get(route('identity.confirm.mfa')), 'CodeChallenge', fn (AssertableInertia $page): AssertableInertia => $page
            ->where('expired', __('auth.mfa.confirmation_expired'))
            ->where('account', null));
    });
});

describe('the account a member tried a moment ago', function (): void {
    it('offers to connect it, and moves on when there is none', function (): void {
        $user = ($this->member)();
        $home = Dashboard::getUrl(['tenant' => $user->currentWorkspace]);
        $this->actingAs($user);

        $this->get(route('auth.link-suggestion.show'))->assertRedirect($home);

        AuthenticationSession::suggestLink('google', 'g-1', $user->email, true);

        drawsStep($this->get(route('auth.link-suggestion.show')), 'LinkSuggestion', fn (AssertableInertia $page): AssertableInertia => $page
            ->where('email', $user->email)
            ->where('action', route('auth.link-suggestion.store'))
            ->where('strings.heading', 'Connect this Google account?'));

        $this->post(route('auth.link-suggestion.store'))->assertRedirect($home);
        expect($user->socialAccounts()->pluck('provider_id')->all())->toBe(['g-1']);
    });
});

describe('the link of an invitation', function (): void {
    beforeEach(function (): void {
        $this->host = Workspace::factory()->create(['name' => 'Harbor Freight Partners']);
        $this->user = ($this->member)();
        $this->invite = function (array $fields = []): string {
            $token = '';
            WorkspaceInvitation::factory()->withToken($token)->create(['workspace_id' => $this->host->id, 'email' => $this->user->email, 'role' => 'member', ...$fields]);

            return $token;
        };
        $this->open = fn (string $token): TestResponse => $this->actingAs($this->user)->get(route('workspace-invitations.token.accept', ['token' => $token]));
        $this->join = fn (string $token): TestResponse => $this->actingAs($this->user)->post(route('workspace-invitations.token.join', ['token' => $token]));
    });

    it('asks first and joins only on the button', function (): void {
        $token = ($this->invite)();

        drawsStep(($this->open)($token)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer'), 'Invitation', fn (AssertableInertia $page): AssertableInertia => $page
            ->where('state', 'ready')
            ->where('card.heading', 'Join Harbor Freight Partners')
            ->where('card.email', $this->user->email)
            ->where('action', route('workspace-invitations.token.join', ['token' => $token]))
            ->where('invitation', null));
        expect($this->host->fresh()->hasUser($this->user))->toBeFalse();

        ($this->join)($token)->assertRedirect(Dashboard::getUrl(['tenant' => $this->host]));
        expect($this->host->fresh()->hasUser($this->user))->toBeTrue()
            ->and($this->user->fresh()->current_workspace_id)->toBe($this->host->id);

        ($this->open)($token)->assertRedirect(Dashboard::getUrl(['tenant' => $this->host]));
    });

    it('joins nobody it was not made for', function (Closure $spoil, string $state, int $status, ?string $route): void {
        $token = ($this->invite)();
        $spoil($this);

        foreach ([($this->open)($token), ($this->join)($token)] as $response) {
            drawsStep($response->assertStatus($status), 'Invitation', fn (AssertableInertia $page): AssertableInertia => $page
                ->where('state', $state)
                ->where('action', $route === null ? null : route($route, ['token' => $token])));
        }

        expect($this->host->fresh()->hasUser($this->user))->toBeFalse();
    })->with([
        'another address' => [fn ($test) => WorkspaceInvitation::query()->update(['email' => 'someone@else.test']), 'wrong-account', 200, 'workspace-invitations.token.switch'],
        'a late visitor' => [fn ($test) => WorkspaceInvitation::query()->update(['expires_at' => now()->subDay()]), 'expired', 200, null],
        'a revoked invitation' => [fn ($test) => WorkspaceInvitation::query()->delete(), 'expired', 200, null],
        'a workspace that is about to go' => [fn ($test) => $test->host->forceFill(['scheduled_deletion_at' => now()->addDays(20), 'deletion_reason' => DeletionReason::Requested])->save(), 'deleting', 410, null],
    ]);

    it('opens ten times a minute and joins from a count of its own', function (): void {
        $token = ($this->invite)();

        foreach (range(1, 10) as $visit) {
            ($this->open)($token)->assertOk();
        }

        ($this->open)($token)->assertTooManyRequests();
        ($this->join)($token)->assertRedirect(Dashboard::getUrl(['tenant' => $this->host]));
    });
});

describe('letting an app in', function (): void {
    beforeEach(function (): void {
        Feature::define(EmailIntegration::class, true);
        $this->user = User::factory()->withPersonalWorkspace()->create();
        $this->own = $this->user->personalWorkspace();
        $this->shared = Workspace::factory()->create(['name' => 'Blue Ridge Advisory']);
        $this->share = fn (string $role) => $this->shared->users()->attach($this->user, ['role' => $role]);
        $this->client = Client::query()->forceCreate([
            'id' => (string) Str::uuid(),
            'name' => 'Claude',
            'redirect_uris' => ['https://example.com/callback'],
            'grant_types' => ['authorization_code', 'refresh_token'],
            'revoked' => false,
            'owner_type' => $this->user->getMorphClass(),
            'owner_id' => $this->user->getKey(),
        ]);
        $this->ask = fn (string $scope = 'mcp:use', array $overrides = []): TestResponse => $this->actingAs(($this->reactFor)($this->user->refresh()))->get(authorizeUrl($this->client, ['scope' => $scope, ...$overrides]));
    });

    it('names the one workspace, what the app may do and where it leads', function (): void {
        drawsStep(($this->ask)()->assertOk()->assertHeader('Cache-Control', 'no-store, private'), 'ConnectorConsent', fn (AssertableInertia $page): AssertableInertia => $page
            ->where('client', 'Claude')
            ->where('choosesWorkspace', false)
            ->where('selected', $this->own->getKey())
            ->where('workspaces.0.abilities', ['read', 'create', 'update', 'delete', 'email:read', 'email:draft', 'email:send'])
            ->where('permissions', fn ($groups): bool => $groups->pluck('lines.*.abilities', 'name')->all() === [
                'Records' => [['read'], ['create', 'update'], ['delete']],
                'Email' => [['email:read'], ['email:draft'], ['email:send']],
            ])
            ->where('redirectHost', 'example.com')
            ->where('email', $this->user->email));
    });

    it('asks which workspace, with what the role allows in each', function (): void {
        ($this->share)('viewer');

        drawsStep(($this->ask)(), 'ConnectorConsent', fn (AssertableInertia $page): AssertableInertia => $page
            ->where('choosesWorkspace', true)
            ->where('selected', $this->own->getKey())
            ->where('workspaces', fn ($workspaces): bool => $workspaces->pluck('abilities', 'name')->sortKeys()->all() === collect([
                $this->own->name => ['read', 'create', 'update', 'delete', 'email:read', 'email:draft', 'email:send'],
                'Blue Ridge Advisory' => ['read', 'email:read', 'email:draft'],
            ])->sortKeys()->all()));
    });

    it('lists only what a REST client asked for', function (): void {
        drawsStep(($this->ask)('read'), 'ConnectorConsent', fn (AssertableInertia $page): AssertableInertia => $page
            ->has('permissions', 1)->has('permissions.0.lines', 1)->where('permissions.0.lines.0.abilities', ['read']));
    });

    it('never offers a paused workspace', function (): void {
        withHostedBilling();
        $this->own->forceFill(['trial_ends_at' => now()->subDay()])->save();

        drawsStep(($this->ask)(), 'ConnectorConsent', fn (AssertableInertia $page): AssertableInertia => $page->where('choosesWorkspace', true)->where('selected', null));

        ($this->share)('member');
        $this->shared->forceFill(['trial_ends_at' => now()->addWeek()])->save();

        drawsStep(($this->ask)(), 'ConnectorConsent', fn (AssertableInertia $page): AssertableInertia => $page
            ->where('selected', $this->shared->getKey())
            ->where('workspaces', fn ($workspaces): bool => $workspaces->where('isPaused', true)->pluck('id')->all() === [$this->own->getKey()]));

        $this->shared->forceFill(['trial_ends_at' => now()->subDay()])->save();

        drawsStep(($this->ask)(), 'ConnectorConsent', fn (AssertableInertia $page): AssertableInertia => $page->where('selected', null));
    });

    it('gives a code for what the page sends, and only with the proof of that page', function (): void {
        ($this->share)('member');
        $proof = ($this->ask)()->inertiaProps('proof');

        $this->post(route('passport.authorizations.approve'), [...$proof, 'auth_token' => 'guessed', 'workspace_id' => $this->shared->getKey()]);
        expect(DB::table('oauth_auth_codes')->count())->toBe(0);

        ['proof' => $proof, 'urls' => $urls] = ($this->ask)()->inertiaProps();

        $this->post($urls['approve'], [...$proof, 'workspace_id' => $this->shared->getKey()])
            ->assertRedirectContains('https://example.com/callback?code=')
            ->assertRedirectContains('state=test-state');
        expect(DB::table('oauth_auth_codes')->sole()->workspace_id)->toBe($this->shared->getKey());
    });

    it('tells the app when the person says no', function (): void {
        ['proof' => $proof, 'urls' => $urls] = ($this->ask)()->inertiaProps();

        $this->delete($urls['deny'], $proof)->assertRedirectContains('error=access_denied');
        expect(DB::table('oauth_auth_codes')->count())->toBe(0);
    });

    it('draws no page for a request the authorization server refuses', function (): void {
        ($this->ask)(overrides: ['redirect_uri' => 'https://attacker.example/callback'])->assertUnauthorized();
    });

    it('sends a guest to sign in and a person without a workspace to make one first', function (): void {
        config()->set('relaticle.features.react_pages', ['guests']);
        $this->get(authorizeUrl($this->client, ['scope' => 'mcp:use']))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())->get(authorizeUrl($this->client, ['scope' => 'mcp:use']))->assertRedirect(url()->getAppUrl());
        expect(session(ResumeConnectorAuthorization::SESSION_KEY))->toContain('/oauth/authorize?');
    });

    it('keeps the old page without the flag', function (): void {
        config()->set('relaticle.features.react_pages', []);

        $this->actingAs($this->user)->get(authorizeUrl($this->client, ['scope' => 'mcp:use']))->assertOk()->assertViewIs('mcp.authorize');
    });
});

it('keeps a step free of analytics, dialogs and search engines', function (): void {
    $this->app->detectEnvironment(static fn (): string => 'production');
    config()->set(['services.fathom.site_id' => 'SITE']);
    $user = ($this->member)();
    WorkspaceInvitation::factory()->create(['email' => $user->email, 'workspace_id' => Workspace::factory()->create()->id]);

    $response = $this->actingAs($user)->get(route('password.confirm'));

    drawsStep($response, 'ConfirmIdentity', fn (AssertableInertia $page): AssertableInertia => $page->where('invitation', null)->where('session.url', null));
    $response->assertDontSee('data-relaticle-analytics', false)->assertSee('noindex, nofollow', false);
});
