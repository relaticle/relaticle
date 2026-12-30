<?php

declare(strict_types=1);

use App\Actions\Auth\DeleteUnclaimedAccount;
use App\Actions\Auth\LinkSocialAccount;
use App\Enums\AuthMethod;
use App\Enums\SocialiteProvider;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Security;
use App\Http\Controllers\Auth\CallbackController;
use App\Http\Controllers\Auth\LinkSocialAccountCallbackController;
use App\Http\Controllers\Auth\LinkSocialAccountRedirectController;
use App\Http\Controllers\Auth\RedirectController;
use App\Http\Middleware\EnsureSocialiteProviderIsAvailable;
use App\Models\ActivityLog\Activity;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Support\Auth\AuthenticationSession;
use App\Support\Auth\IdentityConfirmation;
use App\Support\Locales;
use Filament\Facades\Filament;
use Filament\Notifications\Notification as FilamentNotification;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider;
use Illuminate\Foundation\Testing\CachedState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use SocialiteProviders\Microsoft\Provider as MicrosoftProvider;

mutates(
    CallbackController::class,
    DeleteUnclaimedAccount::class,
    RedirectController::class,
    LinkSocialAccount::class,
    LinkSocialAccountRedirectController::class,
    LinkSocialAccountCallbackController::class,
    EnsureSocialiteProviderIsAvailable::class,
);

function makeMicrosoftUser(string $id, string $email, ?string $tenantId): SocialiteUser
{
    $user = new SocialiteUser;
    $user->id = $id;
    $user->name = 'Maya';
    $user->email = $email;
    $user->setRaw(['id' => $id, 'userPrincipalName' => $email, 'tid' => $tenantId]);

    return $user;
}

test('redirect to socialite provider', function (): void {
    Socialite::fake(SocialiteProvider::GOOGLE->value);

    $response = $this->get(route('auth.socialite.redirect', ['provider' => SocialiteProvider::GOOGLE->value]));

    $response->assertRedirect();
});

test('callback from socialite provider creates new user when user does not exist', function (): void {
    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('123456789', 'Test User', 'test@example.com'),
    );

    $response = $this->get(route('auth.socialite.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'test-code']));

    $this->assertDatabaseHas('users', [
        'email' => 'test@example.com',
        'name' => 'Test User',
    ]);

    $this->assertDatabaseHas('user_social_accounts', [
        'provider_name' => SocialiteProvider::GOOGLE->value,
        'provider_id' => '123456789',
    ]);

    $this->assertAuthenticated();

    $response->assertRedirect(url()->getAppUrl());
});

test('a provider signup never stores a name with a web link', function (): void {
    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('link-1', 'Claim your bonus https://example.com', 'link@example.com'),
    );

    $this->get(route('auth.socialite.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'test-code']));

    expect(User::where('email', 'link@example.com')->sole()->name)->toBe('Unknown User');
});

test('a provider signup stores the guest language', function (): void {
    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('lang-1', 'Lang User', 'lang@example.com'),
    );

    $this->withUnencryptedCookies([Locales::COOKIE => 'de'])
        ->get(route('auth.socialite.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'test-code']));

    expect(User::where('email', 'lang@example.com')->sole()->locale)->toBe('de');
});

test('a provider signup stores no language when the guest sent no listed one', function (): void {
    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('lang-2', 'Lang User', 'nolang@example.com'),
    );

    $this->withHeaders(['Accept-Language' => 'ja-JP,ja;q=0.9'])
        ->get(route('auth.socialite.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'test-code']));

    expect(User::where('email', 'nolang@example.com')->sole()->locale)->toBeNull();
});

test('a provider signup records which provider it used', function (): void {
    config(['relaticle.features.signup_challenge' => true]);
    Feature::flushCache();
    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('recorded-1', 'Recorded User', 'recorded@example.com'),
    );

    $this->get(route('auth.socialite.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'test-code']));

    $record = Activity::query()->withoutGlobalScopes()->where('log_name', Activity::SIGNUP_LOG)->sole();

    expect($record->subject?->is(User::where('email', 'recorded@example.com')->sole()))->toBeTrue()
        ->and($record->workspace_id)->toBeNull()
        ->and($record->properties?->all())->toMatchArray(['method' => 'google', 'ip' => '127.0.0.1', 'challenged' => false]);
});

test('callback from socialite provider logs in existing user when social account exists', function (): void {
    $user = User::factory()->withWorkspace()->create([
        'email' => 'existing@example.com',
        'name' => 'Existing User',
    ]);

    UserSocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider_name' => SocialiteProvider::GOOGLE->value,
        'provider_id' => '123456789',
    ]);

    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('123456789', 'Existing User', 'existing@example.com'),
    );

    $response = $this->get(route('auth.socialite.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'test-code']));

    $this->assertAuthenticated();
    $this->assertAuthenticatedAs($user);

    $response->assertRedirect(Dashboard::getUrl(['tenant' => $user->currentWorkspace]));
});

test('sets no remember-me cookie after a Google sign-in', function (): void {
    $user = User::factory()->withWorkspace()->create(['email' => 'cookie@example.com']);

    UserSocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider_name' => SocialiteProvider::GOOGLE->value,
        'provider_id' => '555',
    ]);

    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('555', 'Cookie User', 'cookie@example.com'),
    );

    $response = $this->get(route('auth.socialite.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'test-code']));

    $this->assertAuthenticatedAs($user);
    expect(collect($response->headers->getCookies())->map->getName()->filter(fn (string $name): bool => str_starts_with($name, 'remember_web_')))->toBeEmpty();
});

test('linked Google login cannot bypass enrolled MFA', function (): void {
    $user = User::factory()->withConfirmedMfa()->create();

    UserSocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider_name' => SocialiteProvider::GOOGLE->value,
        'provider_id' => 'existing-google-id',
    ]);

    Socialite::fake(SocialiteProvider::GOOGLE->value, makeSocialiteUser('existing-google-id', 'Maya', $user->email));

    $this->get(route('auth.socialite.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'accepted']))
        ->assertRedirect(route('two-factor.login'));

    $this->assertGuest('web');
});

test('unlinking a social account while its MFA challenge is pending cannot complete authentication', function (): void {
    $user = User::factory()->withConfirmedMfa()->create();
    $account = UserSocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider_name' => SocialiteProvider::GOOGLE->value,
    ]);

    AuthenticationSession::begin($user, AuthMethod::GOOGLE, (string) $account->getKey());

    $account->delete();

    $this->post(route('two-factor.login.store'), [
        'recovery_code' => 'recovery-code-one',
    ])->assertRedirect(route('two-factor.login'));

    $this->assertGuest('web');
});

test('callback rejects an external destination for an account without a workspace', function (): void {
    $user = User::factory()->create(['email' => 'no-workspace@example.com']);

    UserSocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider_name' => SocialiteProvider::GOOGLE->value,
        'provider_id' => '123456789',
    ]);

    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('123456789', 'No Workspace', 'no-workspace@example.com'),
    );

    session()->put('url.intended', 'https://untrusted.example/collect');

    $response = $this->get(route('auth.socialite.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'test-code']));

    $this->assertAuthenticatedAs($user);
    $response->assertRedirect(url()->getAppUrl());
});

test('matching provider email cannot sign in to an unlinked account', function (): void {
    $user = User::factory()->create(['email' => 'maya@example.com']);
    Socialite::fake('google', makeSocialiteUser('new-provider-id', 'Maya', $user->email));

    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']))
        ->assertRedirect();

    $this->assertGuest('web');
    expect($user->socialAccounts()->exists())->toBeFalse();
});

test('a mixed-case provider email match still cannot sign in to an unlinked account', function (): void {
    $user = User::factory()->withWorkspace()->create(['email' => 'case-link-'.uniqid().'@example.com']);

    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('987654321', 'Existing User', mb_strtoupper($user->email)),
    );

    $response = $this->get(route('auth.socialite.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'test-code']));

    $response->assertRedirect();

    $this->assertGuest('web');
    expect(User::where('email', 'ilike', $user->email)->count())->toBe(1)
        ->and($user->socialAccounts()->where('provider_name', 'google')->exists())->toBeFalse();
});

test('a matching-email link suggestion survives a subsequent password login', function (): void {
    $user = User::factory()->withWorkspace()->create(['email' => 'maya@example.com']);
    Socialite::fake('google', makeSocialiteUser('new-provider-id', 'Maya', $user->email));

    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']));

    expect(AuthenticationSession::linkSuggestion())->not->toBe([]);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect();

    $this->assertAuthenticatedAs($user);
    expect(AuthenticationSession::linkSuggestion())->not->toBe([]);
});

test('a google identity replaces an unverified password account nobody claimed', function (): void {
    $squatter = User::factory()->unverified()->withConfirmedMfa()->create(['email' => 'maya@example.com']);
    DB::table('sessions')->insert([
        'id' => 'squatter-session',
        'user_id' => $squatter->getKey(),
        'payload' => '',
        'last_activity' => now()->getTimestamp(),
    ]);
    Socialite::fake('google', makeSocialiteUser('maya-google-id', 'Maya Real', 'maya@example.com', hostedDomain: 'example.com'));

    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']))
        ->assertRedirect();

    $owner = User::query()->where('email', 'maya@example.com')->sole();

    expect(User::query()->find($squatter->getKey()))->toBeNull()
        ->and($owner->getKey())->not->toBe($squatter->getKey())
        ->and($owner->hasVerifiedEmail())->toBeTrue()
        ->and($owner->hasPassword())->toBeFalse()
        ->and($owner->two_factor_secret)->toBeNull()
        ->and($owner->name)->toBe('Maya Real')
        ->and($owner->socialAccounts()->where('provider_id', 'maya-google-id')->exists())->toBeTrue();

    $this->assertAuthenticatedAs($owner);
});

test('replacing an unclaimed account logs both accounts once the replacement commits', function (): void {
    config(['relaticle.features.signup_challenge' => true]);
    Feature::flushCache();
    $squatter = User::factory()->unverified()->create(['email' => 'maya@example.com']);
    Socialite::fake('google', makeSocialiteUser('maya-google-id', 'Maya', 'maya@example.com', hostedDomain: 'example.com'));
    Log::spy();

    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']));

    $owner = User::query()->where('email', 'maya@example.com')->sole();

    Log::shouldHaveReceived('info')
        ->with('A provider sign-up replaced an unclaimed account', Mockery::on(fn (array $context): bool => $context['deleted_user_id'] === $squatter->getKey()
            && $context['deleted_email'] === 'maya@example.com'
            && $context['user_id'] === $owner->getKey()
            && $context['provider'] === 'google'))
        ->once();

    $signup = Activity::query()->withoutGlobalScopes()->where('log_name', Activity::SIGNUP_LOG)->sole();

    expect($signup->subject_id)->toBe($owner->getKey())
        ->and($signup->properties?->get(Activity::REPLACED_USER_PROPERTY))->toBe($squatter->getKey());
});

test('an unclaimed account survives, unlogged, when the replacement sign-up is refused', function (): void {
    Exceptions::fake();
    $squatter = User::factory()->unverified()->create(['email' => 'burner@mailinator.com']);
    Socialite::fake('google', makeSocialiteUser('burner-google-id', 'Burner', 'burner@mailinator.com', hostedDomain: 'mailinator.com'));
    Log::spy();

    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']))
        ->assertSessionHasErrors(['login' => __('validation.indisposable')]);

    expect($squatter->fresh())->not->toBeNull();
    Log::shouldNotHaveReceived('info', ['A provider sign-up replaced an unclaimed account', Mockery::any()]);
});

test('an unverified account that is a member of another workspace is never replaced', function (): void {
    $member = User::factory()->unverified()->create(['email' => 'maya@example.com']);
    User::factory()->withWorkspace()->create()->ownedWorkspaces()->first()->users()->attach($member, ['role' => 'member']);
    Socialite::fake('google', makeSocialiteUser('maya-google-id', 'Maya', 'maya@example.com', hostedDomain: 'example.com'));

    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']));

    $this->assertGuest('web');
    expect($member->fresh())->not->toBeNull();
});

test('an unverified account already linked to a provider is never replaced', function (): void {
    $linked = User::factory()->unverified()->create(['email' => 'maya@example.com']);
    $linked->socialAccounts()->create(['provider_name' => 'microsoft', 'provider_id' => 'maya-microsoft-id']);
    Socialite::fake('google', makeSocialiteUser('maya-google-id', 'Maya', 'maya@example.com', hostedDomain: 'example.com'));

    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']));

    $this->assertGuest('web');
    expect($linked->fresh())->not->toBeNull();
});

test('a gmail identity replaces an unclaimed gmail account without a hosted domain', function (): void {
    $squatter = User::factory()->unverified()->create(['email' => 'maya@gmail.com']);
    Socialite::fake('google', makeSocialiteUser('maya-google-id', 'Maya', 'maya@gmail.com'));

    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']));

    expect(User::query()->find($squatter->getKey()))->toBeNull();
    $this->assertAuthenticatedAs(User::query()->where('email', 'maya@gmail.com')->sole());
});

test('a personal google account on a company address never replaces an unclaimed account', function (): void {
    $holder = User::factory()->unverified()->create(['email' => 'maya@example.com']);
    Socialite::fake('google', makeSocialiteUser('maya-google-id', 'Maya', 'maya@example.com'));

    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']))
        ->assertSessionHasErrors(['login' => __('auth.link.account_exists_password', ['provider' => 'Google'])]);

    $this->assertGuest('web');
    expect($holder->fresh())->not->toBeNull();
});

test('a microsoft work account replaces an unclaimed account', function (): void {
    $squatter = User::factory()->unverified()->create(['email' => 'maya@example.com']);
    Socialite::fake('microsoft', makeMicrosoftUser('maya-microsoft-id', 'maya@example.com', 'a1b2c3d4-0000-0000-0000-000000000001'));

    $this->get(route('auth.socialite.callback', ['provider' => 'microsoft', 'code' => 'accepted']));

    expect(User::query()->find($squatter->getKey()))->toBeNull();
    $this->assertAuthenticatedAs(User::query()->where('email', 'maya@example.com')->sole());
});

test('a personal microsoft account never replaces an unclaimed account', function (?string $tenantId): void {
    $holder = User::factory()->unverified()->create(['email' => 'maya@outlook.com']);
    Socialite::fake('microsoft', makeMicrosoftUser('maya-microsoft-id', 'maya@outlook.com', $tenantId));

    $this->get(route('auth.socialite.callback', ['provider' => 'microsoft', 'code' => 'accepted']))
        ->assertSessionHasErrors(['login' => __('auth.link.account_exists_password', ['provider' => 'Microsoft'])]);

    $this->assertGuest('web');
    expect($holder->fresh())->not->toBeNull();
})->with([
    'personal account tenant' => [MicrosoftProvider::MS_ENTRA_CONSUMER_TENANT_ID],
    'no tenant claim' => [null],
]);

test('the microsoft sign-in carries the tenant from the validated id token', function (): void {
    $squatter = User::factory()->unverified()->create(['email' => 'maya@example.com']);
    $driver = Mockery::mock(MicrosoftProvider::class);
    $driver->shouldReceive('redirectUrl')->andReturnSelf();
    $driver->shouldReceive('user')->andReturn(makeMicrosoftUser('maya-microsoft-id', 'maya@example.com', null));
    $driver->shouldReceive('getClaims')->andReturn((object) ['tid' => 'a1b2c3d4-0000-0000-0000-000000000001']);
    Socialite::shouldReceive('driver')->with('microsoft')->andReturn($driver);

    $this->get(route('auth.socialite.callback', ['provider' => 'microsoft', 'code' => 'accepted']));

    expect(User::query()->find($squatter->getKey()))->toBeNull();
});

test('a verified password account is left alone and the person is told to sign in with their password', function (): void {
    $user = User::factory()->withWorkspace()->create(['email' => 'maya@example.com']);
    Socialite::fake('google', makeSocialiteUser('maya-google-id', 'Maya', 'maya@example.com', hostedDomain: 'example.com'));

    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['login' => __('auth.link.account_exists_password', ['provider' => 'Google'])]);

    $this->assertGuest('web');
    expect($user->fresh())->not->toBeNull()
        ->and($user->socialAccounts()->exists())->toBeFalse();
});

test('an unverified account that already belongs to a workspace is never replaced', function (): void {
    $user = User::factory()->unverified()->withWorkspace()->create(['email' => 'maya@example.com']);
    Socialite::fake('google', makeSocialiteUser('maya-google-id', 'Maya', 'maya@example.com', hostedDomain: 'example.com'));

    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']))
        ->assertRedirect(route('login'));

    $this->assertGuest('web');
    expect($user->fresh())->not->toBeNull()
        ->and(User::query()->where('email', 'maya@example.com')->count())->toBe(1);
});

test('an unverified account is never replaced by a google identity whose email google has not verified', function (): void {
    $user = User::factory()->unverified()->create(['email' => 'maya@example.com']);
    Socialite::fake('google', makeSocialiteUser('maya-google-id', 'Maya', 'maya@example.com', emailVerified: false, hostedDomain: 'example.com'));

    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']))
        ->assertRedirect(route('login'));

    $this->assertGuest('web');
    expect($user->fresh())->not->toBeNull();
});

test('an account with no password and no available provider is told to reset its password', function (): void {
    $user = User::factory()->withWorkspace()->socialOnly()->create(['email' => 'maya@example.com']);
    $user->socialAccounts()->create(['provider_name' => 'github', 'provider_id' => 'legacy-github-id']);
    Socialite::fake('google', makeSocialiteUser('maya-google-id', 'Maya', 'maya@example.com', hostedDomain: 'example.com'));

    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']))
        ->assertSessionHasErrors(['login' => __('auth.link.account_exists_reset')]);
});

test('the sign-in form is pre-filled with the address a provider just matched', function (): void {
    User::factory()->withWorkspace()->create(['email' => 'maya@example.com']);
    Socialite::fake('google', makeSocialiteUser('maya-google-id', 'Maya', 'maya@example.com', hostedDomain: 'example.com'));

    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']));

    livewire(Login::class)->assertSet('data.email', 'maya@example.com');
});

test('an existing linked account still signs in when the provider now reports a different email', function (): void {
    $user = User::factory()->withWorkspace()->create(['email' => 'old-address@example.com']);
    UserSocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider_name' => SocialiteProvider::GOOGLE->value,
        'provider_id' => 'stable-google-id',
    ]);

    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('stable-google-id', 'Existing User', 'new-address@example.com'),
    );

    $this->get(route('auth.socialite.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'test-code']))
        ->assertRedirect();

    $this->assertAuthenticatedAs($user);
});

test('callback from socialite provider handles error gracefully', function (): void {
    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        fn (): never => throw new Exception('Socialite error'),
    );

    $response = $this->get(route('auth.socialite.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'test-code']));

    $response->assertRedirect(route('login'));
    $response->assertSessionHasErrors(['login']);
});

test('callback from socialite provider handles missing code parameter', function (): void {
    $response = $this->get(route('auth.socialite.callback', ['provider' => SocialiteProvider::GOOGLE->value]));

    $response->assertRedirect(route('login'));
    $response->assertSessionHasErrors(['login']);
    $response->assertSessionHas('errors');

    $errors = session('errors')->getBag('default');
    expect($errors->first('login'))->toBe('Authorization was cancelled or failed. Please try again.');
});

test('a throttled social callback returns to the sign-in page instead of a bare error page', function (): void {
    $this->freezeTime();

    foreach (range(1, 10) as $attempt) {
        $this->get(route('auth.socialite.callback', ['provider' => SocialiteProvider::GOOGLE->value]));
    }

    $this->followingRedirects()
        ->get(route('auth.socialite.callback', ['provider' => SocialiteProvider::GOOGLE->value]))
        ->assertOk()
        ->assertSee(__('auth.provider.failed_title'))
        ->assertSee(__('auth.throttle', ['seconds' => 60]))
        ->assertDontSee(__('auth.login.social_reset'));
});

test('a refused provider sign-in explains itself once on the sign-in page and links to the password reset', function (): void {
    $user = User::factory()->withWorkspace()->socialOnly()->create(['email' => 'ceo@agency.test']);
    $user->socialAccounts()->create(['provider_name' => 'google', 'provider_id' => 'old-id', 'email' => null]);
    Socialite::fake('google', makeSocialiteUser('new-id', 'Nora', 'ceo@agency.test'));
    $message = __('auth.link.account_exists_same_provider', ['provider' => 'Google']);

    $this->followingRedirects()
        ->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']))
        ->assertOk()
        ->assertSee($message)
        ->assertSeeInOrder([Filament::getPanel('app')->getRequestPasswordResetUrl(), __('auth.login.social_reset')]);

    $this->get(url()->getAppUrl('login'))->assertOk()->assertDontSee($message);
});

test('a throttled provider step returns a signed-in user to the page that started it', function (string $routeName): void {
    $this->freezeTime();

    $user = User::factory()->withPersonalWorkspace()->create();
    $startedOn = Security::getUrl(tenant: $user->personalWorkspace());

    $this->actingAs($user);

    foreach (range(1, 10) as $attempt) {
        $this->get(route($routeName, ['provider' => SocialiteProvider::GOOGLE->value]));
    }

    $this->withSession(['url.intended' => $startedOn])
        ->get(route($routeName, ['provider' => SocialiteProvider::GOOGLE->value]))
        ->assertRedirect($startedOn);

    FilamentNotification::assertNotified(
        FilamentNotification::make()
            ->title(__('auth.provider.failed_title'))
            ->body(__('auth.throttle', ['seconds' => 60]))
            ->danger()
            ->persistent(),
    );
})->with(['identity confirmation' => 'auth.socialite.confirm.callback', 'account link' => 'auth.socialite.link.callback']);

test('callback from socialite provider rejects a disposable email address', function (): void {
    Exceptions::fake();

    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('987654321', 'Burner User', 'burner@mailinator.com'),
    );

    $response = $this->get(route('auth.socialite.callback', [
        'provider' => SocialiteProvider::GOOGLE->value,
        'code' => 'test-code',
    ]));

    $response->assertRedirect(route('login'));
    $response->assertSessionHasErrors(['login' => __('validation.indisposable')]);

    $this->assertDatabaseMissing('users', ['email' => 'burner@mailinator.com']);
    $this->assertGuest();

    Exceptions::assertNothingReported();
});

/**
 * The signup event was flagged only by the registration form, so every OAuth
 * sign-up reached the panel without one. That made the number wrong rather
 * than merely incomplete, and it is the undercount that made the Fathom
 * signup series disagree with the users table.
 */
test('callback refuses to create an account from a google identity whose email google has not verified', function (): void {
    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('unverified-google-id', 'Squatter', 'owner@example.com', emailVerified: false),
    );

    $response = $this->get(route('auth.socialite.callback', [
        'provider' => SocialiteProvider::GOOGLE->value,
        'code' => 'test-code',
    ]));

    $response->assertRedirect(route('login'));
    $response->assertSessionHasErrors(['login' => __('auth.provider.unverified_email')]);

    $this->assertDatabaseMissing('users', ['email' => 'owner@example.com']);
    $this->assertDatabaseMissing('user_social_accounts', ['provider_id' => 'unverified-google-id']);
    $this->assertGuest();
});

test('callback refuses to create an account when the provider shares no email address', function (): void {
    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('no-email-google-id', 'No Email', null),
    );

    $response = $this->get(route('auth.socialite.callback', [
        'provider' => SocialiteProvider::GOOGLE->value,
        'code' => 'test-code',
    ]));

    $response->assertRedirect(route('login'));
    $response->assertSessionHasErrors(['login' => __('auth.provider.unverified_email')]);

    $this->assertDatabaseMissing('user_social_accounts', ['provider_id' => 'no-email-google-id']);
    $this->assertDatabaseCount('users', 0);
    $this->assertGuest();
});

test('callback flags the signup event when the OAuth user is new', function (): void {
    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('987654321', 'Fresh User', 'fresh@example.com'),
    );

    $this->get(route('auth.socialite.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'test-code']));

    expect(session()->get('fathom.track_signup'))->toBeTrue();
});

test('callback does not flag the signup event when the OAuth user already exists', function (): void {
    $user = User::factory()->withWorkspace()->create([
        'email' => 'returning@example.com',
        'name' => 'Returning User',
    ]);

    UserSocialAccount::factory()->create([
        'user_id' => $user->getKey(),
        'provider_name' => SocialiteProvider::GOOGLE->value,
        'provider_id' => '55555',
    ]);

    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('55555', 'Returning User', 'returning@example.com'),
    );

    $this->get(route('auth.socialite.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'test-code']));

    expect(session()->has('fathom.track_signup'))->toBeFalse();
});

test('redirect to microsoft provider', function (): void {
    $this->get(route('auth.socialite.redirect', ['provider' => SocialiteProvider::MICROSOFT->value]))
        ->assertRedirectContains('login.microsoftonline.com/common/oauth2/v2.0/authorize')
        ->assertRedirectContains('redirect_uri='.urlencode(url('/auth/callback/microsoft')));
});

test('microsoft callback creates a user', function (): void {
    Socialite::fake(
        SocialiteProvider::MICROSOFT->value,
        makeSocialiteUser('ms-1', 'MS User', 'ms@example.com'),
    );

    $this->get(route('auth.socialite.callback', ['provider' => 'microsoft', 'code' => 'test-code']));

    $this->assertDatabaseHas('user_social_accounts', ['provider_name' => 'microsoft', 'provider_id' => 'ms-1']);
    $this->assertAuthenticated();
});

test('github redirect route is gone', function (): void {
    $this->get('/auth/redirect/github')->assertNotFound();
});

test('github callback route is gone', function (): void {
    $this->get('/auth/callback/github?code=x')->assertNotFound();
});

test('callback rejects unknown providers', function (): void {
    $this->get('/auth/callback/bitbucket?code=x')->assertNotFound();
});

test('a provider without a client id has no sign-in routes', function (): void {
    config(['services.microsoft.client_id' => null]);

    $this->get('/auth/redirect/microsoft')->assertNotFound();
    $this->get('/auth/callback/microsoft?code=x')->assertNotFound();
});

test('link redirect requires a fresh identity confirmation', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    $this->get(route('auth.socialite.link.redirect', ['provider' => SocialiteProvider::GOOGLE->value]))
        ->assertRedirect(route('password.confirm'));

    expect(AuthenticationSession::pendingOperation())->toBe([]);
});

test('link redirect to google for a confirmed user requests account selection', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    IdentityConfirmation::markConfirmed();

    $this->get(route('auth.socialite.link.redirect', ['provider' => SocialiteProvider::GOOGLE->value]))
        ->assertRedirectContains('prompt=select_account')
        ->assertRedirectContains('redirect_uri='.urlencode(route('auth.socialite.link.callback', ['provider' => SocialiteProvider::GOOGLE->value])));
});

test('link redirect to microsoft for a confirmed user forces re-authentication', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    IdentityConfirmation::markConfirmed();

    $this->get(route('auth.socialite.link.redirect', ['provider' => SocialiteProvider::MICROSOFT->value]))
        ->assertRedirectContains('prompt=login')
        ->assertRedirectContains('redirect_uri='.urlencode(route('auth.socialite.link.callback', ['provider' => SocialiteProvider::MICROSOFT->value])));
});

test('link callback creates a new social account for a confirmed user', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    IdentityConfirmation::markConfirmed();

    $this->get(route('auth.socialite.link.redirect', ['provider' => SocialiteProvider::GOOGLE->value]));

    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('new-google-id', 'Existing User', $user->email),
    );

    $this->get(route('auth.socialite.link.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'accepted']))
        ->assertRedirect();

    $this->assertDatabaseHas('user_social_accounts', [
        'user_id' => $user->getKey(),
        'provider_name' => SocialiteProvider::GOOGLE->value,
        'provider_id' => 'new-google-id',
    ]);
});

test('hitting the link callback directly without first visiting the link redirect cannot link a provider', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    IdentityConfirmation::markConfirmed();

    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('direct-hit-google-id', 'Existing User', $user->email),
    );

    $this->get(route('auth.socialite.link.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'accepted']))
        ->assertRedirect(Security::getUrl(['tenant' => $user->currentWorkspace], panel: 'app'));

    $this->assertDatabaseMissing('user_social_accounts', ['provider_id' => 'direct-hit-google-id']);
});

test('link callback handles a cancelled authorization', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    IdentityConfirmation::markConfirmed();

    $this->get(route('auth.socialite.link.redirect', ['provider' => SocialiteProvider::GOOGLE->value]));

    $this->get(route('auth.socialite.link.callback', ['provider' => SocialiteProvider::GOOGLE->value]))
        ->assertRedirect(Security::getUrl(['tenant' => $user->currentWorkspace], panel: 'app'));

    $this->assertDatabaseMissing('user_social_accounts', ['user_id' => $user->id]);
});

test('link callback treats an invalid oauth state as a failed link attempt', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    IdentityConfirmation::markConfirmed();

    $this->get(route('auth.socialite.link.redirect', ['provider' => SocialiteProvider::GOOGLE->value]));

    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        fn (): never => throw new InvalidStateException,
    );

    $this->get(route('auth.socialite.link.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'accepted']))
        ->assertRedirect(Security::getUrl(['tenant' => $user->currentWorkspace], panel: 'app'));

    $this->assertDatabaseMissing('user_social_accounts', ['user_id' => $user->id]);
});

/** @param list<int>|null $entraErrorCodes */
function answerTokenRequestWith(int $status, string $error, string $provider = 'google', ?array $entraErrorCodes = null): void
{
    config([
        "services.{$provider}.client_id" => 'test-client-id',
        "services.{$provider}.client_secret" => 'test-client-secret',
        "services.{$provider}.guzzle" => ['handler' => HandlerStack::create(new MockHandler([
            new Response($status, [], json_encode(array_filter(['error' => $error, 'error_codes' => $entraErrorCodes]), JSON_THROW_ON_ERROR)),
        ]))],
    ]);
}

test('a sign-in code the provider refuses sends the person back to start again and is not reported', function (): void {
    Exceptions::fake();
    answerTokenRequestWith(400, 'invalid_grant');

    $this->withSession(['state' => 'known-state'])
        ->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'fakecode123', 'state' => 'known-state']))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['login' => __('auth.confirm.state_mismatch')]);

    Exceptions::assertNothingReported();
});

test('a provider that refuses our own client secret is reported', function (): void {
    Exceptions::fake();
    answerTokenRequestWith(401, 'invalid_client');

    $this->withSession(['state' => 'known-state'])
        ->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted', 'state' => 'known-state']))
        ->assertRedirect(route('login'));

    Exceptions::assertReported(ClientException::class);
});

test('a microsoft sign-in code that is made up, expired or used twice is not reported', function (int $entraErrorCode): void {
    Exceptions::fake();
    answerTokenRequestWith(400, 'invalid_grant', 'microsoft', [$entraErrorCode]);

    $this->withSession(['state' => 'known-state'])
        ->get(route('auth.socialite.callback', ['provider' => 'microsoft', 'code' => 'fakecode123', 'state' => 'known-state']))
        ->assertSessionHasErrors(['login' => __('auth.confirm.state_mismatch')]);

    Exceptions::assertNothingReported();
})->with([
    'malformed' => [9002313],
    'invalid' => [70000],
    'expired' => [70008],
    'already used' => [54005],
]);

test('a microsoft refusal that our app registration or a company policy causes is reported', function (int $entraErrorCode): void {
    Exceptions::fake();
    answerTokenRequestWith(400, 'invalid_grant', 'microsoft', [$entraErrorCode]);

    $this->withSession(['state' => 'known-state'])
        ->get(route('auth.socialite.callback', ['provider' => 'microsoft', 'code' => 'accepted', 'state' => 'known-state']))
        ->assertSessionDoesntHaveErrors(['login' => __('auth.confirm.state_mismatch')])
        ->assertRedirect(route('login'));

    Exceptions::assertReported(ClientException::class);
})->with([
    'permission missing in the app registration' => [65001],
    'blocked by conditional access' => [53003],
]);

test('link callback rejects an expired operation grant', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    IdentityConfirmation::markConfirmed();

    $this->get(route('auth.socialite.link.redirect', ['provider' => SocialiteProvider::GOOGLE->value]));

    $this->travel(16)->minutes();

    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('late-google-id', 'Existing User', $user->email),
    );

    $this->get(route('auth.socialite.link.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'accepted']))
        ->assertRedirect(Security::getUrl(['tenant' => $user->currentWorkspace], panel: 'app'));

    $this->assertDatabaseMissing('user_social_accounts', ['provider_id' => 'late-google-id']);
});

test('link callback refuses a grant overwritten by another operation before the round trip returned', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    IdentityConfirmation::markConfirmed();

    $this->get(route('auth.socialite.link.redirect', ['provider' => SocialiteProvider::GOOGLE->value]));

    AuthenticationSession::startOperation($user, 'set_password', null);

    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('clobbered-google-id', 'Existing User', $user->email),
    );

    $this->get(route('auth.socialite.link.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'accepted']))
        ->assertRedirect();

    $this->assertDatabaseMissing('user_social_accounts', ['provider_id' => 'clobbered-google-id']);
});

test('link callback rejects a grant minted before the password was rotated', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    IdentityConfirmation::markConfirmed();

    $this->get(route('auth.socialite.link.redirect', ['provider' => SocialiteProvider::GOOGLE->value]));

    $user->forceFill(['password' => Hash::make('a-brand-new-password')])->save();
    session()->put('password_hash_web', $user->getAuthPassword());

    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('post-rotation-google-id', 'Existing User', $user->email),
    );

    $this->get(route('auth.socialite.link.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'accepted']))
        ->assertRedirect(Security::getUrl(['tenant' => $user->currentWorkspace], panel: 'app'));

    $this->assertDatabaseMissing('user_social_accounts', ['provider_id' => 'post-rotation-google-id']);
});

test('linking a provider identity already linked to another account does not reassign it', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    UserSocialAccount::factory()->create([
        'user_id' => $owner->id,
        'provider_name' => SocialiteProvider::GOOGLE->value,
        'provider_id' => 'contested-google-id',
    ]);

    $challenger = User::factory()->withWorkspace()->create();
    $this->actingAs($challenger);
    IdentityConfirmation::markConfirmed();

    $this->get(route('auth.socialite.link.redirect', ['provider' => SocialiteProvider::GOOGLE->value]));

    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('contested-google-id', 'Challenger', $challenger->email),
    );

    $this->get(route('auth.socialite.link.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'accepted']))
        ->assertRedirect();

    expect(UserSocialAccount::where('provider_id', 'contested-google-id')->count())->toBe(1);
    $this->assertDatabaseHas('user_social_accounts', [
        'user_id' => $owner->id,
        'provider_id' => 'contested-google-id',
    ]);
});

test('a link rejected by the unique index after its pre-check passes reports it as already linked', function (): void {
    $racer = User::factory()->withWorkspace()->create();

    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    IdentityConfirmation::markConfirmed();

    $this->get(route('auth.socialite.link.redirect', ['provider' => SocialiteProvider::GOOGLE->value]));

    UserSocialAccount::creating(function (UserSocialAccount $account) use ($racer): void {
        DB::table('user_social_accounts')->insert([
            'id' => (string) Str::ulid(),
            'user_id' => $racer->id,
            'provider_name' => $account->provider_name,
            'provider_id' => $account->provider_id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    Socialite::fake(
        SocialiteProvider::GOOGLE->value,
        makeSocialiteUser('raced-google-id', 'Existing User', $user->email),
    );

    $this->get(route('auth.socialite.link.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'accepted']))
        ->assertRedirect(Security::getUrl(['tenant' => $user->currentWorkspace], panel: 'app'));

    expect(UserSocialAccount::where('provider_id', 'raced-google-id')->count())->toBe(0);
    $this->assertDatabaseMissing('user_social_accounts', ['user_id' => $user->id]);
});

test('a user who has not verified the email cannot connect a provider account', function (): void {
    $squatter = User::factory()->unverified()->create(['email' => 'maya@gmail.com']);
    $this->actingAs($squatter);
    IdentityConfirmation::markConfirmed();
    $this->get(route('auth.socialite.link.redirect', ['provider' => 'google']));
    Socialite::fake('google', makeSocialiteUser('squatter-google-id', 'Mallory', 'mallory@gmail.com'));

    $this->get(route('auth.socialite.link.callback', ['provider' => 'google', 'code' => 'accepted']));

    FilamentNotification::assertNotified(__('auth.link.failed_title'));
    expect($squatter->socialAccounts()->count())->toBe(0);

    auth('web')->logout();
    session()->flush();
    Socialite::fake('google', makeSocialiteUser('maya-google-id', 'Maya', 'maya@gmail.com'));
    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']));

    expect(auth('web')->user()?->email)->toBe('maya@gmail.com')
        ->and($squatter->fresh())->toBeNull();
});

test('a user connects a second account of the same provider', function (): void {
    $user = User::factory()->withWorkspace()->create();
    UserSocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider_name' => SocialiteProvider::GOOGLE->value,
        'provider_id' => 'first-google-id',
    ]);
    $this->actingAs($user);
    IdentityConfirmation::markConfirmed();

    $this->get(route('auth.socialite.link.redirect', ['provider' => SocialiteProvider::GOOGLE->value]));
    Socialite::fake('google', makeSocialiteUser('second-google-id', 'Maya', 'Maya.Work@Example.com'));
    $this->get(route('auth.socialite.link.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'accepted']));

    expect($user->socialAccounts()->pluck('email', 'provider_id')->all())
        ->toEqualCanonicalizing(['first-google-id' => null, 'second-google-id' => 'maya.work@example.com']);

    auth('web')->logout();
    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']));

    $this->assertAuthenticatedAs($user);
});

test('connecting an account the user already has changes nothing', function (): void {
    $user = User::factory()->withWorkspace()->create();
    UserSocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider_name' => SocialiteProvider::GOOGLE->value,
        'provider_id' => 'already-mine',
    ]);
    $this->actingAs($user);
    IdentityConfirmation::markConfirmed();

    $this->get(route('auth.socialite.link.redirect', ['provider' => SocialiteProvider::GOOGLE->value]));
    Socialite::fake('google', makeSocialiteUser('already-mine', 'Maya', 'maya@example.com'));

    $this->get(route('auth.socialite.link.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'accepted']));

    FilamentNotification::assertNotified(__('auth.link.suggestion.connected', ['email' => 'maya@example.com']));
    expect($user->socialAccounts()->pluck('provider_id')->all())->toBe(['already-mine']);
});

test('a provider sign-in stores the address the provider reports', function (?string $reported, string $stored): void {
    $user = User::factory()->withWorkspace()->create(['email' => 'relaticle@example.com']);
    $user->socialAccounts()->create(['provider_name' => 'google', 'provider_id' => 'g-1', 'email' => 'before@example.com']);
    Socialite::fake('google', makeSocialiteUser('g-1', 'Maya', $reported));

    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']));

    $this->assertAuthenticatedAs($user);
    expect($user->socialAccounts()->sole()->email)->toBe($stored)
        ->and($user->fresh()->email)->toBe('relaticle@example.com');
})->with([
    'a changed address' => ['After@Example.com', 'after@example.com'],
    'no address' => [null, 'before@example.com'],
    'an empty address' => ['', 'before@example.com'],
]);

test('a refusal for another account of the same provider says which account to use', function (?string $stored, ?string $hostedDomain, string $key, array $extra): void {
    $user = User::factory()->withWorkspace()->socialOnly()->create(['email' => 'ceo@agency.test']);
    $user->socialAccounts()->create(['provider_name' => 'google', 'provider_id' => 'old-id', 'email' => $stored]);
    Socialite::fake('google', makeSocialiteUser('new-id', 'Nora', 'ceo@agency.test', hostedDomain: $hostedDomain));

    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']))
        ->assertSessionHasErrors(['login' => __($key, ['provider' => 'Google', ...$extra])]);

    $this->assertGuest('web');
    expect($user->socialAccounts()->pluck('provider_id')->all())->toBe(['old-id']);
})->with([
    'stored address' => ['nora@gmail.com', 'agency.test', 'auth.link.account_exists_same_provider_masked', ['account' => 'no•••@gmail.com']],
    'short stored address' => ['bob@gmail.com', 'agency.test', 'auth.link.account_exists_same_provider_masked', ['account' => '•••@gmail.com']],
    'no stored address' => [null, 'agency.test', 'auth.link.account_exists_same_provider', []],
    'google does not own the address' => ['nora@gmail.com', null, 'auth.link.account_exists_same_provider', []],
]);

test('google shows the account list only after a refusal', function (): void {
    config(['services.google.client_id' => 'client', 'services.google.client_secret' => 'secret', 'services.google.redirect' => '/auth/callback/google']);

    expect($this->get(route('auth.socialite.redirect', ['provider' => 'google']))->headers->get('Location'))->not->toContain('prompt=');

    AuthenticationSession::suggestLink('google', 'new-id', 'ceo@agency.test', true);

    $this->get(route('auth.socialite.redirect', ['provider' => 'google']))->assertRedirectContains('prompt=select_account');
});

test('a refusal from one provider leaves the account list of another closed', function (): void {
    config(['services.microsoft.client_id' => 'client', 'services.microsoft.client_secret' => 'secret']);
    AuthenticationSession::suggestLink('google', 'new-id', 'ceo@agency.test', true);

    expect($this->get(route('auth.socialite.redirect', ['provider' => 'microsoft']))->headers->get('Location'))->not->toContain('prompt=select_account');
});

test('a signed-in person who picks another provider account is told who is signed in', function (string $routeName): void {
    $user = User::factory()->withWorkspace()->create(['email' => 'second@example.com']);
    Socialite::fake('google', makeSocialiteUser('another-id', 'Maya', 'maya@example.com'));

    $this->actingAs($user)
        ->get(route($routeName, ['provider' => 'google', 'code' => 'accepted']))
        ->assertRedirect(Dashboard::getUrl(['tenant' => $user->currentWorkspace]));

    FilamentNotification::assertNotified(__('auth.provider.already_signed_in_title'));
    $this->assertAuthenticatedAs($user);
    expect(User::query()->count())->toBe(1)
        ->and(UserSocialAccount::query()->count())->toBe(0);
})->with(['auth.socialite.redirect', 'auth.socialite.callback']);

describe('callback destinations - domain-routed panel', function (): void {
    beforeEach(function (): void {
        $connection = config('database.default');
        $database = config("database.connections.{$connection}.database");

        putenv('APP_PANEL_DOMAIN=app.example.com');
        CachedState::$cachedRoutes = null;
        CachedState::$cachedConfig = null;
        RouteServiceProvider::loadCachedRoutesUsing(null);
        LoadConfiguration::alwaysUse(null);
        $this->refreshApplication();

        config(["database.connections.{$connection}.database" => $database]);
        DB::purge($connection);
        $this->beginDatabaseTransaction();
    });

    afterEach(function (): void {
        putenv('APP_PANEL_DOMAIN');
        CachedState::$cachedRoutes = null;
        CachedState::$cachedConfig = null;
    });

    it('sends a new social user to workspace creation on the panel domain', function (): void {
        Socialite::fake(
            SocialiteProvider::GOOGLE->value,
            makeSocialiteUser('123456789', 'Test User', 'test@example.com'),
        );

        $this->get(route('auth.socialite.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'test-code']))
            ->assertRedirect(url()->getAppUrl());

        $this->assertAuthenticated();
        $this->get(url()->getAppUrl())->assertRedirect(url()->getAppUrl('new'));
    });

    it('sends a returning social user to their dashboard on the panel domain', function (): void {
        $user = User::factory()->withWorkspace()->create(['email' => 'returning@example.com']);

        UserSocialAccount::factory()->create([
            'user_id' => $user->id,
            'provider_name' => SocialiteProvider::GOOGLE->value,
            'provider_id' => '987654321',
        ]);

        Socialite::fake(
            SocialiteProvider::GOOGLE->value,
            makeSocialiteUser('987654321', 'Returning User', 'returning@example.com'),
        );

        $this->get(route('auth.socialite.callback', ['provider' => SocialiteProvider::GOOGLE->value, 'code' => 'test-code']))
            ->assertRedirect(Dashboard::getUrl(['tenant' => $user->currentWorkspace]));
    });
});
