<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Auth\Controllers\PasswordResetLinkController;

mutates(PasswordResetLinkController::class);

beforeEach(function (): void {
    $this->withVite();
});

it('can navigate to forgot password from login and request a reset link', function (): void {
    $user = User::factory()->withWorkspace()->create();

    $this->visit('/app/login')
        ->type('email', $user->email)
        ->press('Continue')
        ->click('a[href*="password-reset"]')
        ->assertPathContains('/password-reset/request')
        ->assertSee('Forgot password?')
        ->type('email', $user->email)
        ->press('Send email')
        ->assertSee('We have emailed your password reset link')
        ->assertNoJavaScriptErrors();

    $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
});
