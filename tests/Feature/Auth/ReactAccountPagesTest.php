<?php

declare(strict_types=1);

use App\Actions\Auth\CreateAccount;
use App\Domain\Auth\Actions\CheckSignupOpen;
use App\Domain\Auth\Actions\DiscoverSignInMethod;
use App\Domain\Auth\Actions\ResendVerificationEmail;
use App\Domain\Auth\Actions\ResetPassword;
use App\Domain\Auth\Actions\SendPasswordResetLink;
use App\Domain\Auth\Actions\SignInWithPassword;
use App\Domain\Auth\Actions\StartSignup;
use App\Domain\Auth\Support\AttemptPace;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Auth\RequestPasswordReset;
use App\Filament\Pages\Auth\ResetPassword as ResetPasswordPage;
use App\Filament\Pages\Dashboard;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Notifications\Auth\ResetPassword as ResetPasswordNotification;
use App\Notifications\Auth\VerifyEmail;
use App\Support\Http\TorExitNodes;
use App\Web\Auth\Controllers\AccountDeletionController;
use App\Web\Auth\Controllers\EmailVerificationController;
use App\Web\Auth\Controllers\NewPasswordController;
use App\Web\Auth\Controllers\PasswordResetLinkController;
use App\Web\Auth\Controllers\SignInController;
use App\Web\Auth\Controllers\SignInMethodController;
use App\Web\Auth\Controllers\SignUpController;
use App\Web\Auth\Support\SignInMethods;
use App\Web\Auth\ViewModels\SignInAnswerViewModel;
use App\Web\Auth\ViewModels\SignInViewModel;
use App\Web\Frame\Middleware\ServeReactPages;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Passkeys\Passkey;
use Laravel\Pennant\Feature;

mutates(SignInController::class, SignInMethodController::class, SignUpController::class, PasswordResetLinkController::class, NewPasswordController::class, EmailVerificationController::class, AccountDeletionController::class);
mutates(SignInMethods::class, SignInAnswerViewModel::class, SignInViewModel::class, ServeReactPages::class, AttemptPace::class, CreateAccount::class);
mutates(DiscoverSignInMethod::class, SignInWithPassword::class, StartSignup::class, CheckSignupOpen::class, SendPasswordResetLink::class, ResetPassword::class, ResendVerificationEmail::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    config()->set('relaticle.features.react_pages', ['guests']);
    Filament::setCurrentPanel('app');
    Notification::fake();

    $this->ask = fn (string $email): TestResponse => $this->postJson(route('filament.app.auth.login.method'), ['email' => $email]);
    $this->signIn = fn (string $email, string $password = 'password'): TestResponse => $this->postJson(route('filament.app.auth.login.store'), ['email' => $email, 'password' => $password]);
    $this->signUp = fn (string $email, array $fields = []): TestResponse => $this->postJson(route('filament.app.auth.register.store'), ['email' => $email, 'password' => 'correct-horse-battery', ...$fields]);
    $this->resetLink = fn (User $user): string => Filament::getResetPasswordUrl(Password::createToken($user), $user);
    $this->comeFrom = fn (string $ip): self => $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    $this->address = fn (string $name = 'jane'): string => "{$name}-".uniqid().'@gmail.com';
    $this->reactFor = function (User $user): User {
        config()->set('relaticle.features.react_pages', ['guests', $user->current_workspace_id]);

        return $user;
    };
});

describe('which page a visitor gets', function (): void {
    it('draws the page in React for guests, and in the old panel without them', function (string $path, string $component): void {
        $url = $path === 'reset' ? ($this->resetLink)(User::factory()->create()) : "/app/{$path}";

        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component($component));

        config()->set('relaticle.features.react_pages', ['some-workspace']);
        Feature::flushCache();

        $this->get($url)->assertOk()->assertSeeLivewire(match ($component) {
            'Auth/SignIn' => Login::class,
            'Auth/RequestReset' => RequestPasswordReset::class,
            default => ResetPasswordPage::class,
        });
    })->with([
        'sign-in' => ['login', 'Auth/SignIn'],
        'reset request' => ['password-reset/request', 'Auth/RequestReset'],
        'reset' => ['reset', 'Auth/ResetPassword'],
    ]);

    it('answers no React call without the flag', function (string $route): void {
        config()->set('relaticle.features.react_pages', []);

        $this->postJson(route("filament.app.auth.{$route}"), ['email' => 'owner@example.com', 'password' => 'password'])->assertNotFound();
        $this->assertGuest();
    })->with(['login.method', 'login.store', 'register.store', 'password-reset.request.store']);

    it('sends a signed-in member on instead of asking again', function (): void {
        $user = ($this->reactFor)(User::factory()->withWorkspace()->create());
        $reset = ($this->resetLink)($user);

        foreach (['/app/login', '/app/password-reset/request', $reset] as $url) {
            $this->actingAs($user)->get($url)->assertRedirect(Filament::getUrl($user->currentWorkspace));
        }
    });
});

describe('sign-in', function (): void {
    it('tells the page how an address signs in', function (Closure $email, array $method): void {
        ($this->ask)($email())->assertOk()->assertJson(['method' => $method, 'problem' => null, 'url' => null]);
        $this->assertGuest();
    })->with([
        'a password' => [fn (): string => User::factory()->create()->email, ['step' => 'password']],
        'nobody yet' => [fn (): string => 'nobody@gmail.com', ['step' => 'signup']],
        'a passkey alone' => [function (): string {
            $user = User::factory()->socialOnly()->create();
            Passkey::create(['user_id' => $user->id, 'name' => 'MacBook', 'credential_id' => 'one', 'credential' => []]);

            return $user->email;
        }, ['step' => 'passkey', 'hasPassword' => false]],
        'a passkey and a password' => [function (): string {
            $user = User::factory()->create();
            Passkey::create(['user_id' => $user->id, 'name' => 'MacBook', 'credential_id' => 'two', 'credential' => []]);

            return $user->email;
        }, ['step' => 'passkey', 'hasPassword' => true]],
        'Google' => [function (): string {
            $user = User::factory()->socialOnly()->create();
            $user->socialAccounts()->create(['provider_name' => 'google', 'provider_id' => 'g-1']);

            return $user->email;
        }, ['step' => 'social', 'provider' => 'Google']],
    ]);

    it('signs in with a password and leaves for the page the visitor came for', function (): void {
        $user = User::factory()->withWorkspace()->create(['email' => 'dana@example.com']);
        $wanted = Dashboard::getUrl(tenant: $user->currentWorkspace).'/companies';
        $this->get($wanted)->assertRedirect(Filament::getLoginUrl());

        ($this->ask)(' Dana@Example.com ')->assertJsonPath('method.step', 'password');
        ($this->signIn)('dana@example.com')->assertOk()->assertExactJson(['method' => null, 'problem' => null, 'refusal' => null, 'notice' => null, 'url' => $wanted]);

        $this->assertAuthenticatedAs($user);
    });

    it('refuses a wrong password and an empty one', function (): void {
        $user = User::factory()->create();
        ($this->ask)($user->email);

        ($this->signIn)($user->email, 'wrong')->assertJsonValidationErrors(['email' => __('filament-panels::auth/pages/login.messages.failed')]);
        ($this->signIn)($user->email, '')->assertJsonValidationErrors('password');
        $this->assertGuest();
    });

    it('takes a password only for the address it was asked about', function (): void {
        $asked = User::factory()->create();
        $other = User::factory()->create();
        ($this->ask)($asked->email);

        ($this->signIn)($other->email)->assertOk()->assertJson(['method' => ['step' => 'password'], 'url' => null]);
        $this->assertGuest();
    });

    it('asks for the second factor before it signs anyone in', function (): void {
        $user = User::factory()->withConfirmedMfa()->withWorkspace()->create();
        ($this->ask)($user->email);

        ($this->signIn)($user->email)->assertJsonPath('url', route('two-factor.login'));
        $this->assertGuest();
        $this->get(Filament::getUrl($user->currentWorkspace))->assertRedirect(Filament::getLoginUrl());
    });

    it('says why a provider did not sign anyone in, once', function (): void {
        $this->get('/auth/callback/google?error=access_denied')->assertRedirect();

        expect($this->get('/app/login')->inertiaProps('error'))->not->toBeNull()
            ->and($this->get('/app/login')->inertiaProps('error'))->toBeNull();
    });

    it('lists the seeded accounts only on a local install', function (): void {
        expect($this->get('/app/login')->inertiaProps('developers'))->toBeNull();
    });
});

describe('the limits of a visitor', function (): void {
    it('answers five questions a minute about one address', function (): void {
        $user = User::factory()->create();
        foreach (range(1, 5) as $ignored) {
            ($this->ask)($user->email)->assertOk();
        }

        ($this->ask)($user->email)->assertJsonValidationErrors(['email' => __('auth.throttle', ['seconds' => 60])]);
        ($this->ask)('another@gmail.com')->assertOk();
        $this->travel(61)->seconds();
        ($this->ask)($user->email)->assertOk();
    });

    it('answers twenty questions a minute and three hundred a day to one visitor', function (): void {
        $askMany = fn (int $times, string $name): bool => collect(range(1, $times))->every(fn (int $number): bool => ($this->ask)("{$name}-{$number}@gmail.com")->isOk());

        expect($askMany(20, 'first'))->toBeTrue();
        ($this->ask)('one-more@gmail.com')->assertJsonValidationErrors(['email' => __('auth.throttle', ['seconds' => 60])]);

        foreach (range(2, 15) as $minute) {
            $this->travel(61)->seconds();
            expect($askMany(20, "minute-{$minute}"))->toBeTrue();
        }

        $this->travel(61)->seconds();
        ($this->ask)('one-more@gmail.com')->assertJsonValidationErrors(['email' => __('auth.throttle_long')]);
        ($this->comeFrom)('203.0.113.9');
        ($this->ask)('one-more@gmail.com')->assertOk();
    });

    it('counts a password for a swapped address as a question', function (): void {
        ($this->ask)('asked@gmail.com');
        foreach (range(1, 19) as $number) {
            ($this->signIn)("swapped-{$number}@gmail.com")->assertOk();
        }

        ($this->signIn)('swapped-20@gmail.com')->assertJsonValidationErrors(['email' => __('auth.throttle', ['seconds' => 60])]);
    });

    it('takes five passwords a minute, and the right one waits too', function (): void {
        $user = User::factory()->create();
        ($this->ask)($user->email);
        foreach (range(1, 5) as $ignored) {
            ($this->signIn)($user->email, 'wrong')->assertUnprocessable();
        }

        ($this->signIn)($user->email)->assertOk()->assertJsonPath('notice.title', __('filament-panels::auth/pages/login.notifications.throttled.title', ['seconds' => 60]))->assertJsonPath('url', null);
        $this->assertGuest();

        $this->travel(61)->seconds();
        ($this->signIn)($user->email)->assertJsonPath('notice', null);
        $this->assertAuthenticatedAs($user);
    });

    it('counts the tries on the old page and on the React page together', function (): void {
        $user = User::factory()->create();
        ($this->ask)($user->email);
        foreach (range(1, 3) as $ignored) {
            ($this->signIn)($user->email, 'wrong')->assertUnprocessable();
        }

        $old = livewire(Login::class)->fillForm(['email' => $user->email])->call('authenticate');
        foreach (range(1, 2) as $ignored) {
            $old->fillForm(['password' => 'wrong'])->call('authenticate')->assertHasFormErrors(['email']);
        }

        $old->fillForm(['password' => 'password'])->call('authenticate')->assertNotified(__('filament-panels::auth/pages/login.notifications.throttled.title', ['seconds' => 60]));
        ($this->signIn)($user->email)->assertJsonPath('url', null);
        $this->assertGuest();
    });

    it('takes five sign-ups a minute', function (): void {
        $email = ($this->address)();
        ($this->ask)($email);
        foreach (range(1, 5) as $ignored) {
            ($this->signUp)($email, ['password' => 'short'])->assertJsonValidationErrors('password');
        }

        ($this->signUp)($email)->assertOk()->assertJson(['refusal' => 'throttled', 'notice' => ['title' => __('auth.login.signup_throttled_title')], 'url' => null]);
        $this->assertGuest();
        expect(User::query()->where('email', $email)->exists())->toBeFalse();
    });
});

describe('sign-up', function (): void {
    it('makes the account, sends the mail and leads to the first workspace', function (): void {
        $email = ($this->address)('new.person');
        ($this->ask)($email)->assertJsonPath('method.step', 'signup');

        ($this->signUp)($email)->assertOk()->assertJsonPath('url', url()->getAppUrl());

        $user = User::query()->where('email', $email)->sole();
        $this->assertAuthenticatedAs($user);
        Notification::assertSentTo($user, VerifyEmail::class);
        expect(Hash::check('correct-horse-battery', $user->password))->toBeTrue()
            ->and($user->hasVerifiedEmail())->toBeFalse()
            ->and(session('fathom.track_signup'))->toBeTrue();
    });

    it('refuses a short password and a throwaway mailbox', function (string $email, string $password, string $field): void {
        ($this->ask)($email);

        ($this->signUp)($email, ['password' => $password])->assertJsonValidationErrors($field);
        $this->assertGuest();
    })->with([
        'short password' => ['jane@gmail.com', 'short', 'password'],
        'throwaway mailbox' => ['jane@mailinator.com', 'correct-horse-battery', 'email'],
    ]);

    it('makes no account for an address nobody asked about', function (): void {
        ($this->ask)('asked@gmail.com');

        ($this->signUp)('swapped@gmail.com')->assertOk()->assertJson(['method' => ['step' => 'signup'], 'url' => null]);
        expect(User::query()->where('email', 'swapped@gmail.com')->exists())->toBeFalse();
    });

    it('asks for the password when the account was made in the meantime', function (): void {
        ($this->ask)('jane@gmail.com')->assertJsonPath('method.step', 'signup');
        User::factory()->create(['email' => 'jane@gmail.com']);

        ($this->signUp)('jane@gmail.com')->assertOk()->assertJson(['method' => ['step' => 'password'], 'problem' => __('auth.login.account_exists'), 'refusal' => 'existing_account']);
        $this->assertGuest();
    });

    it('wants a solved challenge, and spends no try of the visitor on Cloudflare without one', function (): void {
        config(['services.turnstile.key' => 'site-key', 'services.turnstile.secret' => 'secret-key', 'relaticle.features.signup_challenge' => true]);
        Feature::flushCache();
        Http::fake(['challenges.cloudflare.com/*' => fn ($request) => Http::response(['success' => $request['response'] === 'good'])]);
        $email = ($this->address)();

        expect($this->get('/app/login')->inertiaProps('challenge.key'))->toBe('site-key');
        ($this->ask)($email);

        ($this->signUp)($email)->assertJsonValidationErrors(['cf_turnstile_response' => __('auth.turnstile.required')]);
        Http::assertNothingSent();
        ($this->signUp)($email, ['cf_turnstile_response' => 'bad'])->assertJsonValidationErrors(['cf_turnstile_response' => __('auth.turnstile.failed')]);
        $this->assertGuest();
        ($this->signUp)($email, ['cf_turnstile_response' => 'good'])->assertJsonPath('url', url()->getAppUrl());
        $this->assertAuthenticated();
    });

    it('refuses a visitor over Tor at the first step', function (): void {
        config(['relaticle.features.signup_challenge' => true]);
        Feature::flushCache();
        $relays = implode("\n", [...array_map(static fn (int $relay): string => (string) long2ip(ip2long('10.0.0.0') + $relay), range(1, 600)), '127.0.0.1']);
        Http::fake([TorExitNodes::SOURCE_URL => Http::response($relays)]);
        $this->artisan('tor:update-exit-nodes')->assertSuccessful();

        ($this->ask)('jane@gmail.com')->assertJson(['method' => null, 'problem' => __('auth.login.signup_over_tor'), 'refusal' => 'tor']);
        ($this->signUp)('jane@gmail.com')->assertJson(['refusal' => 'tor', 'url' => null]);
        $this->assertGuest();
    });

    it('stops sign-ups past the daily number of one network', function (): void {
        config(['relaticle.features.signup_challenge' => true, 'relaticle.signup.max_per_ip_per_day' => 1]);
        Feature::flushCache();
        $first = ($this->address)('first');
        ($this->ask)($first);
        ($this->signUp)($first)->assertJsonPath('refusal', null);
        Filament::auth()->logout();

        ($this->ask)(($this->address)('second'))->assertJson(['method' => null, 'refusal' => 'ceiling']);
    });

    describe('from an invitation', function (): void {
        beforeEach(function (): void {
            $inviter = User::factory()->withWorkspace()->create();
            $inviter->currentWorkspace->update(['name' => 'Acme <b>Sales</b>']);
            $token = str_repeat('t', 40);
            WorkspaceInvitation::factory()->withToken($token)->create(['workspace_id' => $inviter->current_workspace_id, 'email' => 'invited@gmail.com']);
            $this->link = route('workspace-invitations.token.accept', ['token' => $token]);
            $this->get($this->link)->assertRedirect();
        });

        it('fills in the address, takes it as verified and leads back to the invitation', function (): void {
            $this->get('/app/login')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('email', 'invited@gmail.com')->where('invitedTo.workspace', 'Acme <b>Sales</b>'));
            ($this->ask)('invited@gmail.com');
            ($this->signUp)('invited@gmail.com')->assertJsonPath('url', $this->link);

            expect(User::query()->where('email', 'invited@gmail.com')->sole()->hasVerifiedEmail())->toBeTrue();
            Notification::assertNothingSent();
        });

        it('still verifies another address than the invited one', function (): void {
            ($this->ask)('somebody.else@gmail.com');
            ($this->signUp)('somebody.else@gmail.com')->assertJsonPath('url', $this->link);

            $user = User::query()->where('email', 'somebody.else@gmail.com')->sole();
            expect($user->hasVerifiedEmail())->toBeFalse();
            Notification::assertSentTo($user, VerifyEmail::class);
        });
    });

    it('gives a bot no answer', function (string $route): void {
        config(['honeypot.enabled' => true]);
        User::factory()->create(['email' => 'owner@example.com']);
        ['name' => $name, 'validFrom' => $validFrom, 'time' => $time] = $this->get('/app/login')->inertiaProps('honeypot');
        $send = fn (array $trap): TestResponse => $this->postJson(route("filament.app.auth.{$route}"), ['email' => 'owner@example.com', 'password' => 'password', ...$trap]);

        expect($send([$name => '', $validFrom => $time])->getContent())->toBe('');
        $this->travel(2)->seconds();
        expect($send([$name => 'I fill every field I see', $validFrom => $time])->getContent())->toBe('')
            ->and($send([])->getContent())->toBe('')
            ->and($send([$name => '', $validFrom => $time])->json('method.step'))->toBe('password');
        $this->assertGuest();
    })->with(['login.method', 'login.store', 'register.store']);
});

describe('a forgotten password', function (): void {
    it('answers the same for an address with an account and without one', function (): void {
        $user = User::factory()->create();
        $request = fn (string $email): TestResponse => $this->postJson(route('filament.app.auth.password-reset.request.store'), ['email' => $email]);

        $known = $request(mb_strtoupper($user->email))->assertOk()->json();
        $unknown = $request('nobody@example.com')->assertOk()->json();

        expect($unknown['notice'])->toBe($known['notice'])
            ->and($known['sent'])->toBe(__('auth.reset_sent', ['email' => $user->email]))
            ->and($unknown['sent'])->toBe(__('auth.reset_sent', ['email' => 'nobody@example.com']));
        Notification::assertSentToTimes($user, ResetPasswordNotification::class);
        Notification::assertCount(1);
    });

    it('sends two links a minute', function (): void {
        $user = User::factory()->create();
        $request = fn (): TestResponse => $this->postJson(route('filament.app.auth.password-reset.request.store'), ['email' => $user->email]);
        $request();
        $request();

        $request()->assertJsonPath('notice.title', __('filament-panels::auth/pages/password-reset/request-password-reset.notifications.throttled.title', ['seconds' => 60]))->assertJsonMissingPath('sent');
        Notification::assertCount(1);
    });

    it('starts with the address that was typed at sign-in', function (): void {
        ($this->ask)('Typed@Example.com');

        expect($this->get('/app/password-reset/request')->inertiaProps('email'))->toBe('typed@example.com');
    });

    it('sets the new password for the address in the link, and never for another one', function (): void {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $link = ($this->resetLink)($user);
        $new = ['password' => 'brand-new-password', 'password_confirmation' => 'brand-new-password'];

        ['email' => $email, 'url' => $link] = $this->get($link)->inertiaProps();
        expect($email)->toBe($user->email);
        $this->postJson(str_replace(urlencode($user->email), urlencode($other->email), $link), $new)->assertForbidden();
        $this->postJson($link, [...$new, 'email' => $other->email])->assertOk()->assertJsonPath('url', Filament::getLoginUrl());

        expect(Hash::check('brand-new-password', $user->refresh()->password))->toBeTrue()
            ->and(Hash::check('password', $other->refresh()->password))->toBeTrue();
        $this->postJson($link, $new)->assertJsonPath('notice.title', __(Password::INVALID_TOKEN))->assertJsonMissingPath('url');
    });

    it('refuses a new password that is short or typed in two ways', function (string $password, string $again): void {
        $user = User::factory()->create();

        $this->postJson(($this->resetLink)($user), ['password' => $password, 'password_confirmation' => $again])->assertJsonValidationErrors('password');
        expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
    })->with(['short' => ['short', 'short'], 'two ways' => ['brand-new-password', 'brand-new-passwort']]);

    it('takes two new passwords a minute, from one visitor and for one address', function (): void {
        $new = ['password' => 'brand-new-password', 'password_confirmation' => 'brand-new-password'];
        [$user, $second, $third] = User::factory()->count(3)->create();
        $stale = fn (User $user): string => Filament::getResetPasswordUrl('stale', $user);
        $throttled = __('filament-panels::auth/pages/password-reset/reset-password.notifications.throttled.title', ['seconds' => 60]);
        $this->postJson($stale($user), $new)->assertJsonPath('notice.title', __(Password::INVALID_TOKEN));
        $this->postJson($stale($second), $new)->assertJsonPath('notice.title', __(Password::INVALID_TOKEN));
        $this->postJson($stale($third), $new)->assertJsonPath('notice.title', $throttled);

        ($this->comeFrom)('203.0.113.9');
        $this->postJson($stale($user), $new)->assertJsonPath('notice.title', __(Password::INVALID_TOKEN));
        ($this->comeFrom)('203.0.113.10');
        $this->postJson(($this->resetLink)($user), $new)->assertJsonPath('notice.title', $throttled);
        expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
    });
});

describe('a new address', function (): void {
    beforeEach(function (): void {
        $this->newcomer = User::factory()->unverified()->create();
        $this->send = fn (): TestResponse => $this->postJson(route('filament.app.auth.email-verification.prompt.store'));
    });

    it('sends the mail again, then makes the member wait', function (): void {
        $this->actingAs($this->newcomer)->get('/app/email-verification/prompt')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('Auth/VerifyEmail')->where('email', $this->newcomer->email)->where('wait', 0));

        $wait = ($this->send)()->assertJsonPath('notice.status', 'success')->json('wait');
        ($this->send)()->assertJsonPath('notice.status', 'danger');

        expect($wait)->toBeGreaterThan(0)
            ->and($this->get('/app/email-verification/prompt')->inertiaProps('wait'))->toBe($wait);
        Notification::assertSentToTimes($this->newcomer, VerifyEmail::class);
    });

    it('lets a member go on who verified the address elsewhere', function (): void {
        $this->actingAs($this->newcomer);
        $this->newcomer->markEmailAsVerified();

        ($this->send)()->assertJsonPath('url', Filament::getUrl());
        $this->get('/app/email-verification/prompt')->assertRedirect(Filament::getUrl());
        Notification::assertNothingSent();
    });

    it('sends no mail for a guest', function (): void {
        ($this->send)()->assertUnauthorized();
        Notification::assertNothingSent();
    });
});

describe('an account that is about to go', function (): void {
    it('says when, and keeps the account when the member asks for it', function (): void {
        $user = ($this->reactFor)(User::factory()->scheduledForDeletion()->withWorkspace()->create());
        $home = Dashboard::getUrl(tenant: $user->currentWorkspace);
        $this->actingAs($user)->get($home)->assertRedirect(route('filament.app.scheduled-deletion'));

        $this->get(route('filament.app.scheduled-deletion'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('Auth/ScheduledDeletion')
            ->where('session.timezoneUrl', null)
            ->where('countdown.days', 30)
            ->where('date', $user->scheduled_deletion_at->isoFormat('LL')));

        $this->deleteJson(route('filament.app.scheduled-deletion.destroy'))->assertJsonPath('url', $home);
        expect($user->refresh()->isScheduledForDeletion())->toBeFalse();
        $this->get(route('filament.app.scheduled-deletion'))->assertRedirect($home);
    });

    it('lets the member sign out instead', function (): void {
        $user = ($this->reactFor)(User::factory()->scheduledForDeletion()->withWorkspace()->create());

        $this->actingAs($user)->post(Filament::getLogoutUrl())->assertRedirect(Filament::getLoginUrl());
        $this->assertGuest();
        expect($user->refresh()->isScheduledForDeletion())->toBeTrue();
    });
});

it('forgets the chat drafts of a member who signed out, once', function (): void {
    $forgets = "key.startsWith('chat.draft.')";
    $this->get('/app/login')->assertDontSee($forgets, escape: false);
    $this->actingAs(($this->reactFor)(User::factory()->withWorkspace()->create()));
    Feature::flushCache();
    $cookie = $this->post(Filament::getLogoutUrl())->getCookie('chat_clear_drafts');

    $this->withCookie('chat_clear_drafts', $cookie->getValue())->get('/app/login')
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('Auth/SignIn'))
        ->assertSee($forgets, escape: false)
        ->assertCookieExpired('chat_clear_drafts');
});
