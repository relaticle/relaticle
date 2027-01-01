<?php

declare(strict_types=1);

use App\Actions\Profile\RequestEmailChange;
use App\Models\User;
use App\Support\Auth\EmailProbeLimiter;
use App\Web\Account\Controllers\ProfileController;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Testing\TestResponse;

mutates(EmailProbeLimiter::class, ProfileController::class, RequestEmailChange::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create([
        'email' => 'owner@example.com',
        'email_verified_at' => now(),
    ]);
});

function probeProfileEmail(object $test, User $user, string $email): TestResponse
{
    return $test->actingAs($user)->putJson(route('user-profile-information.update'), [
        'name' => $user->name,
        'email' => $email,
    ]);
}

test('a user cannot probe candidate emails past the per-minute cap', function (): void {
    foreach (range(1, 20) as $attempt) {
        probeProfileEmail($this, $this->user, "candidate-{$attempt}@example.com")->assertStatus(423);
    }

    probeProfileEmail($this, $this->user, 'candidate-21@example.com')->assertTooManyRequests();
});

test('registered and unregistered emails are throttled together', function (): void {
    User::factory()->create(['email' => 'victim@example.com']);

    foreach (range(1, 10) as $attempt) {
        probeProfileEmail($this, $this->user, 'victim@example.com')->assertUnprocessable();
        probeProfileEmail($this, $this->user, "free-{$attempt}@example.com")->assertStatus(423);
    }

    probeProfileEmail($this, $this->user, 'victim@example.com')->assertTooManyRequests();
});

test('the daily cap holds after the minute window resets', function (): void {
    foreach (range(1, 15) as $batch) {
        foreach (range(1, 20) as $attempt) {
            probeProfileEmail($this, $this->user, "batch-{$batch}-{$attempt}@example.com");
        }

        $this->travel(61)->seconds();
    }

    probeProfileEmail($this, $this->user, 'one-more@example.com')->assertTooManyRequests();
});

test('one user hitting the cap does not throttle another user', function (): void {
    foreach (range(1, 21) as $attempt) {
        probeProfileEmail($this, $this->user, "candidate-{$attempt}@example.com");
    }

    $other = User::factory()->withWorkspace()->create(['email' => 'other@example.com']);

    probeProfileEmail($this, $other, 'candidate-x@example.com')->assertStatus(423);
});

test('a legitimate profile update is not throttled', function (): void {
    $this->actingAs($this->user)
        ->putJson(route('user-profile-information.update'), [
            'name' => 'Renamed Over Http',
            'email' => 'owner@example.com',
            'timezone' => 'Europe/Berlin',
        ])
        ->assertSuccessful();

    expect($this->user->fresh())
        ->name->toBe('Renamed Over Http')
        ->timezone->toBe('Europe/Berlin');
});

function probeProfilePage(object $test, User $user, array $changes): TestResponse
{
    return $test->actingAs($user)->withoutMiddleware(ThrottleRequests::class)
        ->putJson(route('app.frame.account.profile.update', $user->currentWorkspace), [...$user->only(['name', 'email', 'timezone', 'locale']), ...$changes]);
}

test('saving the profile page cannot probe emails past the cap', function (): void {
    User::factory()->create(['email' => 'victim@example.com']);

    foreach (range(1, 20) as $attempt) {
        probeProfilePage($this, $this->user, ['email' => 'victim@example.com'])->assertJsonValidationErrorFor('email');
    }

    probeProfilePage($this, $this->user, ['email' => 'victim@example.com'])->assertTooManyRequests();
});

test('the fortify route, the profile page and the email change draw on one budget', function (): void {
    User::factory()->create(['email' => 'victim@example.com']);

    foreach (range(1, 6) as $attempt) {
        probeProfileEmail($this, $this->user, 'victim@example.com')->assertUnprocessable();
        probeProfilePage($this, $this->user, ['email' => 'victim@example.com'])->assertUnprocessable();
        $this->postJson(route('app.frame.account.email.store', $this->user->currentWorkspace), ['email' => 'victim@example.com'])->assertUnprocessable();
    }

    probeProfileEmail($this, $this->user, 'victim@example.com')->assertUnprocessable();
    probeProfilePage($this, $this->user, ['email' => 'victim@example.com'])->assertUnprocessable();

    $this->postJson(route('app.frame.account.email.store', $this->user->currentWorkspace), ['email' => 'victim@example.com'])->assertTooManyRequests();
});

test('saving a new name on the profile page is not counted as a probe', function (): void {
    foreach (range(1, 25) as $attempt) {
        probeProfilePage($this, $this->user->fresh(), ['name' => "Name {$attempt}"])->assertRedirect()->assertSessionHasNoErrors();
    }

    expect($this->user->fresh()->name)->toBe('Name 25');
});
