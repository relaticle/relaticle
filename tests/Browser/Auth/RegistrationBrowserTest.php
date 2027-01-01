<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Auth\Controllers\SignUpController;
use Illuminate\Support\Facades\Http;
use Laravel\Pennant\Feature;

mutates(SignUpController::class);

beforeEach(function (): void {
    $this->withVite();
    config(['honeypot.enabled' => true]);
    $this->challenge = function (string $key, string $secret): void {
        config([
            'relaticle.features.signup_challenge' => true,
            'services.turnstile.key' => $key,
            'services.turnstile.secret' => $secret,
        ]);
        Feature::flushCache();
    };
});

it('completes a signup from the unified login page', function (): void {
    $email = 'jane-spa-signup-'.uniqid().'@gmail.com';

    $this->visit('/app/login')
        ->wait(1.1)
        ->type('email', $email)
        ->press('Continue')
        ->type('password', 'Password123!')
        ->press('Sign up')
        ->assertPathIs('/app/email-verification/prompt')
        ->assertNoJavaScriptErrors();

    expect(User::query()->where('email', $email)->exists())->toBeTrue();
});

it('completes a signup through the turnstile challenge without showing a widget', function (): void {
    ($this->challenge)('1x00000000000000000000AA', '1x0000000000000000000000000000000AA');
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);
    $email = 'jane-turnstile-signup-'.uniqid().'@gmail.com';
    $answer = 'document.querySelector("[name=cf-turnstile-response]")';

    $this->visit('/app/login')
        ->wait(1.1)
        ->type('email', $email)
        ->press('Continue')
        ->type('password', 'Password123!')
        ->assertScript("{$answer}?.value.length > 0")
        ->assertScript("{$answer}.parentElement.checkVisibility()", false)
        ->press('Sign up')
        ->assertPathIs('/app/email-verification/prompt')
        ->assertNoJavaScriptErrors();

    expect(User::query()->where('email', $email)->exists())->toBeTrue();
});

it('offers a retry when the turnstile challenge cannot verify the browser', function (): void {
    ($this->challenge)('2x00000000000000000000AB', '2x0000000000000000000000000000000AA');

    $this->visit('/app/login')
        ->wait(1.1)
        ->type('email', 'jane-turnstile-blocked-'.uniqid().'@gmail.com')
        ->press('Continue')
        ->type('password', 'Password123!')
        ->press('Sign up')
        ->assertSee(__('auth.turnstile.retry'))
        ->click(__('auth.turnstile.retry'))
        ->assertSee(__('auth.turnstile.retry'))
        ->assertButtonEnabled('Sign up')
        ->assertNoJavaScriptErrors()
        ->assertPathIs('/app/login');

    expect(User::query()->where('email', 'like', 'jane-turnstile-blocked-%')->exists())->toBeFalse();
});
