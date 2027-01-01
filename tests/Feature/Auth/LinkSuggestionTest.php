<?php

declare(strict_types=1);

use App\Actions\Auth\AcceptLinkSuggestion;
use App\Http\Controllers\Auth\LinkSuggestionController;
use App\Models\User;
use App\Notifications\Auth\ResetPassword;
use App\Support\Auth\AuthenticationSession;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Socialite\Facades\Socialite;
use Tests\TestCase;

mutates(AcceptLinkSuggestion::class, LinkSuggestionController::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create(['email' => 'ceo@agency.test']);
    $this->user->socialAccounts()->create(['provider_name' => 'google', 'provider_id' => 'old-id']);
    $this->dashboard = route('app.home', $this->user->currentWorkspace);
});

function refuseGoogle(string $email = 'ceo@agency.test', ?string $hostedDomain = 'agency.test'): void
{
    Socialite::fake('google', makeSocialiteUser('new-id', 'Nora', $email, hostedDomain: $hostedDomain));
    test()->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']));
    test()->assertGuest('web');
}

function signInWithOldGoogle(): TestResponse
{
    Socialite::fake('google', makeSocialiteUser('old-id', 'Nora', 'nora@gmail.com'));

    return test()->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']));
}

it('connects the refused account after the person signs in the old way', function (): void {
    refuseGoogle();

    signInWithOldGoogle()->assertRedirect(route('auth.link-suggestion.show'));
    $this->get(route('auth.link-suggestion.show'))->assertOk()->assertSee('ceo@agency.test');
    expect($this->user->socialAccounts()->count())->toBe(1);

    $this->post(route('auth.link-suggestion.store'))->assertRedirect($this->dashboard);
    expect($this->user->socialAccounts()->pluck('email', 'provider_id')->all())
        ->toEqualCanonicalizing(['old-id' => 'nora@gmail.com', 'new-id' => 'ceo@agency.test']);

    auth('web')->logout();
    session()->flush();
    Socialite::fake('google', makeSocialiteUser('new-id', 'Nora', 'ceo@agency.test', hostedDomain: 'agency.test'));
    $this->get(route('auth.socialite.callback', ['provider' => 'google', 'code' => 'accepted']))->assertRedirect($this->dashboard);
    $this->assertAuthenticatedAs($this->user);
});

it('offers the account after a password sign-in on the login page', function (): void {
    refuseGoogle();

    $this->get(route('app.login'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('email', 'ceo@agency.test')
        ->where('canResetLinkedAccount', true));
    $this->postJson(route('app.login.method'), ['email' => 'ceo@agency.test']);
    $this->postJson(route('app.login.store'), ['email' => 'ceo@agency.test', 'password' => 'password'])
        ->assertJsonPath('url', route('auth.link-suggestion.show'));
});

it('offers the account only once two-factor authentication is done', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create(['email' => 'mfa@agency.test']);
    refuseGoogle('mfa@agency.test');

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));
    $this->post(route('auth.link-suggestion.store'));
    expect($user->socialAccounts()->count())->toBe(0);

    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-one'])
        ->assertRedirect(route('auth.link-suggestion.show'));
});

it('offers nothing to a user who has not verified the email', function (): void {
    $user = User::factory()->unverified()->withWorkspace()->create(['email' => 'new@agency.test']);
    refuseGoogle('new@agency.test');

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->assertAuthenticatedAs($user);
    $this->get(route('auth.link-suggestion.show'))->assertRedirect();
    $this->post(route('auth.link-suggestion.store'));

    expect($user->socialAccounts()->count())->toBe(0);
});

it('forgets the account when the person says not now', function (): void {
    refuseGoogle();
    signInWithOldGoogle();

    $this->delete(route('auth.link-suggestion.destroy'))->assertRedirect($this->dashboard);
    $this->post(route('auth.link-suggestion.store'))->assertRedirect($this->dashboard);

    expect($this->user->socialAccounts()->pluck('provider_id')->all())->toBe(['old-id']);
});

it('gets someone back in who lost the old account', function (): void {
    Notification::fake();
    $this->user->forceFill(['password' => null])->save();
    refuseGoogle();

    $this->postJson(route('app.password.request.store'), ['email' => 'ceo@agency.test'])->assertOk();
    $link = Notification::sent($this->user, ResetPassword::class)->sole()->url;
    $this->postJson($link, ['password' => 'a-new-password-1', 'password_confirmation' => 'a-new-password-1'])->assertJsonPath('url', route('app.login'));

    $this->post(route('login.store'), ['email' => 'ceo@agency.test', 'password' => 'a-new-password-1'])
        ->assertRedirect(route('auth.link-suggestion.show'));
    $this->post(route('auth.link-suggestion.store'));

    expect($this->user->socialAccounts()->pluck('provider_id')->all())->toEqualCanonicalizing(['old-id', 'new-id']);
});

it('returns to the page the person first asked for', function (): void {
    $asked = $this->dashboard.'/people';
    refuseGoogle();
    session()->put('url.intended', $asked);
    signInWithOldGoogle()->assertRedirect(route('auth.link-suggestion.show'));

    $this->post(route('auth.link-suggestion.store'))->assertRedirect($asked);
    $this->post(route('auth.link-suggestion.store'))->assertRedirect($asked);
});

it('goes to the dashboard after an offer page that was opened before signing in', function (): void {
    $this->get(route('auth.link-suggestion.show'))->assertRedirect(route('login'));
    refuseGoogle();
    signInWithOldGoogle()->assertRedirect(route('auth.link-suggestion.show'));

    $this->delete(route('auth.link-suggestion.destroy'))->assertRedirect($this->dashboard);
});

it('makes no offer', function (Closure $arrange): void {
    $arrange($this);

    signInWithOldGoogle()->assertRedirect($this->dashboard);
    $this->post(route('auth.link-suggestion.store'));

    expect($this->user->socialAccounts()->pluck('provider_id')->all())->toBe(['old-id']);
})->with([
    'when google does not own the address' => fn (): mixed => refuseGoogle(hostedDomain: null),
    'after ten minutes' => function (TestCase $test): void {
        refuseGoogle();
        $test->travel(11)->minutes();
    },
    'when the address belongs to another user' => function (): void {
        User::factory()->withWorkspace()->create(['email' => 'other@agency.test']);
        refuseGoogle('other@agency.test');
    },
    'when another user connected it meanwhile' => function (): void {
        refuseGoogle();
        User::factory()->create()->socialAccounts()->create(['provider_name' => 'google', 'provider_id' => 'new-id']);
    },
]);

it('keeps the account with its owner when someone connects it while the offer is open', function (): void {
    refuseGoogle();
    signInWithOldGoogle();
    $owner = User::factory()->create();
    $owner->socialAccounts()->create(['provider_name' => 'google', 'provider_id' => 'new-id']);

    $this->post(route('auth.link-suggestion.store'))->assertRedirect($this->dashboard);

    expect($this->user->socialAccounts()->count())->toBe(1)
        ->and($owner->socialAccounts()->count())->toBe(1);
});

it('refuses a guest', function (): void {
    AuthenticationSession::suggestLink('google', 'new-id', 'ceo@agency.test', true);

    $this->post(route('auth.link-suggestion.store'))->assertRedirect(route('login'));
    expect($this->user->socialAccounts()->count())->toBe(1);
});
