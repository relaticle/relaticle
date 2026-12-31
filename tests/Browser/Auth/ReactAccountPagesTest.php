<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Auth\Controllers\NewPasswordController;
use App\Web\Auth\Controllers\SignInController;
use App\Web\Auth\Controllers\SignUpController;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Laravel\Pennant\Feature;

mutates(SignInController::class, SignUpController::class, NewPasswordController::class);
pest()->group('webkit');

beforeEach(function (): void {
    $this->withVite();
    config()->set('relaticle.features.react_pages', ['guests']);
});

it('asks for the password of an address, asks again when it changes, and signs in', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $social = User::factory()->socialOnly()->create();
    $social->socialAccounts()->create(['provider_name' => 'google', 'provider_id' => 'g-1']);

    $this->visit('/app/login')
        ->assertScript('document.activeElement.name', 'email')
        ->assertNoAccessibilityIssues(3)
        ->type('email', $social->email)
        ->press('Continue')
        ->assertSee('This account signs in with Google')
        ->type('email', $user->email)
        ->keys('email', 'Tab')
        ->assertDontSee('This account signs in with Google')
        ->press('Continue')
        ->assertScript('document.activeElement.name', 'password')
        ->type('password', 'wrong-password')
        ->press('Sign in')
        ->assertSee('These credentials do not match our records.')
        ->type('password', 'password')
        ->keys('password', 'Enter')
        ->assertPathIs("/app/{$user->currentWorkspace->slug}")
        ->assertNoJavaScriptErrors();

    $this->assertAuthenticatedAs($user);
});

it('holds a sign-up until the challenge has an answer, and sends it once', function (): void {
    config(['relaticle.features.signup_challenge' => true, 'services.turnstile.key' => '1x00000000000000000000AA', 'services.turnstile.secret' => '1x0000000000000000000000000000000AA']);
    Feature::flushCache();
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);
    $email = 'jane-react-'.uniqid().'@gmail.com';

    $this->visit('/app/login')
        ->type('email', $email)
        ->press('Continue')
        ->type('password', 'correct-horse-battery')
        ->press('Sign up')
        ->assertPathIs('/app/email-verification/prompt')
        ->assertSee($email)
        ->assertNoAccessibilityIssues(3)
        ->assertNoJavaScriptErrors();

    Http::assertSentCount(1);
});

it('sets a new password from the link, and says so on the sign-in page', function (): void {
    $user = User::factory()->create();

    $this->visit(Filament::getPanel('app')->getResetPasswordUrl(Password::createToken($user), $user))
        ->type('password', 'brand-new-password')
        ->assertNoAccessibilityIssues(3)
        ->type('password_confirmation', 'something-else')
        ->press('Reset password')
        ->assertSee('must match')
        ->type('password_confirmation', 'brand-new-password')
        ->press('Reset password')
        ->assertPathIs('/app/login')
        ->assertSee('Your password has been reset')
        ->assertNoJavaScriptErrors();

    expect(Hash::check('brand-new-password', $user->refresh()->password))->toBeTrue();
});
