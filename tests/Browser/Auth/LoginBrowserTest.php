<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Auth\Controllers\SignInController;
use App\Web\Auth\Controllers\TwoFactorChallengeController;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

mutates(SignInController::class, TwoFactorChallengeController::class);

beforeEach(function (): void {
    $this->withVite();
});

it('reveals the password field only after continue', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $this->visit('/app/login')
        ->assertVisible('[name=email]')
        ->assertMissing('[name=password]')
        ->type('email', $user->email)
        ->assertMissing('[name=password]')
        ->press('Continue')
        ->assertVisible('[name=password]')
        ->assertNoJavaScriptErrors();
});

it('keeps the sign in button reachable on a 320px phone', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $this->visit('/app/login', ['viewport' => ['width' => 320, 'height' => 568]])
        ->type('email', $user->email)
        ->press('Continue')
        ->type('password', 'password')
        ->assertScript('getComputedStyle(document.documentElement).overflowY !== "hidden"')
        ->assertScript('(() => {
            const button = [...document.querySelectorAll("button[type=submit]")].find((button) => button.checkVisibility())
            button.scrollIntoView({ block: "end" })
            const box = button.getBoundingClientRect()

            return box.top >= 0 && box.bottom <= innerHeight
                && button.contains(document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2))
        })()')
        ->press('Sign in')
        ->assertPathIs("/app/{$user->currentWorkspace->slug}")
        ->assertNoJavaScriptErrors();
});

it('waits for explicit verification after entering all six digits', function (): void {
    $user = User::factory()->withWorkspace()->withConfirmedMfa()->create();
    $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
    $field = '[autocomplete=one-time-code]:not([aria-hidden=true])';

    $page = loginViaBrowser($user)
        ->assertPathIs('/two-factor-challenge')
        ->assertSee($user->email)
        ->assertVisible("{$field}:focus")
        ->typeSlowly($field, resolve(Google2FA::class)->getCurrentOtp($secret), 20)
        ->assertSee(__('auth.mfa.switch_account'))
        ->wait(0.5)
        ->assertPathIs('/two-factor-challenge');

    $this->assertGuest();

    $page->press('Verify')
        ->assertPathIs("/app/{$user->currentWorkspace->slug}")
        ->assertNoJavaScriptErrors();
});
