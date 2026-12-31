<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Auth\Controllers\SignInController;
use Illuminate\Support\Facades\Http;
use Laravel\Pennant\Feature;

mutates(SignInController::class);

it('completes a signup from the unified login page', function (): void {
    config(['honeypot.enabled' => true]);

    $email = 'jane-spa-signup-'.uniqid().'@gmail.com';

    $page = $this->visit('/app/login')
        ->type('[id="form.email"]', $email);

    $page->wait(2);

    $page->click('button[type="submit"]')
        ->assertVisible('[id="form.password"]')
        ->assertScript(asyncAlpineComponentsLoaded())
        ->type('[id="form.password"]', 'Password123!');

    $page->wait(2);

    $page->click('button[type="submit"]')
        ->assertPathIs('/app/email-verification/prompt');

    expect(User::where('email', $email)->exists())->toBeTrue();
});

it('completes a signup through the turnstile challenge without showing a widget', function (): void {
    config([
        'honeypot.enabled' => true,
        'relaticle.features.signup_challenge' => true,
        'services.turnstile.key' => '1x00000000000000000000AA',
        'services.turnstile.secret' => '1x0000000000000000000000000000000AA',
    ]);
    Feature::flushCache();
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);

    $email = 'jane-turnstile-signup-'.uniqid().'@gmail.com';

    $page = $this->visit('/app/login')
        ->type('[id="form.email"]', $email);

    $page->wait(2);

    $page->click('button[type="submit"]')
        ->assertVisible('[id="form.password"]')
        ->assertScript(asyncAlpineComponentsLoaded())
        ->assertScript('document.querySelector(\'[x-ref="widget"]\').closest(\'.fi-grid-col\').classList.contains(\'fi-hidden\')', true)
        ->type('[id="form.password"]', 'Password123!');

    $page->wait(3);

    $page->click('button[type="submit"]')
        ->assertPathIs('/app/email-verification/prompt');

    expect(User::where('email', $email)->exists())->toBeTrue();
});

it('holds a submit made before the turnstile token exists and replays it', function (): void {
    config([
        'honeypot.enabled' => true,
        'relaticle.features.signup_challenge' => true,
        'services.turnstile.key' => '1x00000000000000000000AA',
        'services.turnstile.secret' => '1x0000000000000000000000000000000AA',
    ]);
    Feature::flushCache();
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);

    $email = 'jane-turnstile-race-'.uniqid().'@gmail.com';

    $page = $this->visit('/app/login')
        ->type('[id="form.email"]', $email);

    $page->wait(2);

    $page->click('button[type="submit"]')
        ->assertVisible('[id="form.password"]')
        ->assertScript(asyncAlpineComponentsLoaded())
        ->type('[id="form.password"]', 'Password123!')
        ->click('button[type="submit"]')
        ->assertPathIs('/app/email-verification/prompt');

    expect(User::where('email', $email)->exists())->toBeTrue();
});

it('offers a retry when the turnstile challenge cannot verify the browser', function (): void {
    config([
        'honeypot.enabled' => true,
        'relaticle.features.signup_challenge' => true,
        'services.turnstile.key' => '2x00000000000000000000AB',
        'services.turnstile.secret' => '2x0000000000000000000000000000000AA',
    ]);
    Feature::flushCache();

    $page = $this->visit('/app/login')
        ->type('[id="form.email"]', 'jane-turnstile-blocked-'.uniqid().'@gmail.com');

    $page->wait(2);

    $page->click('button[type="submit"]')
        ->assertVisible('[id="form.password"]')
        ->assertScript(asyncAlpineComponentsLoaded())
        ->type('[id="form.password"]', 'Password123!')
        ->click('button[type="submit"]')
        ->assertSee(__('auth.turnstile.retry'));

    $page->click(__('auth.turnstile.retry'))
        ->assertSee(__('auth.turnstile.retry'))
        ->assertNoJavaScriptErrors()
        ->assertPathIs('/app/login');

    expect(User::query()->where('email', 'like', 'jane-turnstile-blocked-%')->exists())->toBeFalse();
});
