<?php

declare(strict_types=1);

use App\Actions\Fortify\CreateNewUser;
use App\Models\User;
use App\Rules\IndisposableMailHost;
use App\Support\Email\MailExchangers;
use App\Support\Locales;
use App\Web\Auth\Controllers\SignUpController;
use App\Web\Auth\Requests\SignUpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Propaganistas\LaravelDisposableEmail\Facades\DisposableDomains;

mutates(SignUpController::class, SignUpRequest::class, IndisposableMailHost::class);

function signUpWithPassword(string $email, string $password = 'Password123!'): TestResponse
{
    test()->postJson(route('app.login.method'), ['email' => $email])->assertOk();

    return test()->postJson(route('app.register.store'), ['email' => $email, 'password' => $password]);
}

it('flags the session for signup analytics tracking on signup', function (): void {
    signUpWithPassword('jane-track-'.uniqid().'@gmail.com')->assertOk()->assertJsonPath('refusal', null);

    expect(session()->get('fathom.track_signup'))->toBeTrue();
});

it('names a user after the address without its plus tag, or after the whole local part when it starts with one', function (string $local, string $name): void {
    $email = $local.uniqid().'@gmail.com';

    signUpWithPassword($email)->assertJsonPath('refusal', null);

    expect(User::query()->where('email', $email)->sole()->name)->toStartWith($name);
})->with([
    'a tag after the name' => ['jane.doe+trial-', 'Jane Doe'],
    'a tag at the start' => ['+trial', '+Trial'],
]);

it('stops the sixth sign-up of a minute, makes no account and names it for analytics', function (): void {
    $email = 'throttled-'.uniqid().'@gmail.com';
    signUpWithPassword($email, 'short');
    foreach (range(1, 4) as $attempt) {
        $this->postJson(route('app.register.store'), ['email' => $email, 'password' => 'short']);
    }

    $this->postJson(route('app.register.store'), ['email' => $email, 'password' => 'Password123!'])
        ->assertOk()
        ->assertJsonPath('refusal', 'throttled')
        ->assertJsonPath('notice.title', __('auth.login.signup_throttled_title'));

    expect(User::query()->where('email', $email)->exists())->toBeFalse();
});

it('renders the signup event once and clears the flag', function (): void {
    $this->app['env'] = 'production';
    config(['services.fathom.site_id' => 'TESTSITE']);
    session()->put('fathom.track_signup', true);

    $html = view('document.analytics')->render();
    $payload = json_decode(Str::betweenFirst($html, 'data-relaticle-analytics>', '</script>'), true, flags: JSON_THROW_ON_ERROR);

    expect($payload['events'])->toHaveCount(1);
    expect($payload['events'][0]['name'])->toBe('signup');
    expect($payload['events'][0]['id'])->toBeUuid();
    expect(session()->has('fathom.track_signup'))->toBeFalse();

    $again = view('document.analytics')->render();

    expect(json_decode(Str::betweenFirst($again, 'data-relaticle-analytics>', '</script>'), true, flags: JSON_THROW_ON_ERROR)['events'])->toBe([]);
});

it('provides the configured app prefix for browser URL normalization', function (): void {
    $this->app['env'] = 'production';
    config(['services.fathom.site_id' => 'TESTSITE', 'app.app_panel_domain' => null, 'app.app_panel_path' => 'crm']);

    $html = view('document.analytics')->render();
    $payload = json_decode(Str::betweenFirst($html, 'data-relaticle-analytics>', '</script>'), true, flags: JSON_THROW_ON_ERROR);

    expect($payload)->toMatchArray(['site' => 'TESTSITE', 'panel' => true, 'prefix' => '/crm']);
});

it('omits the app prefix when the app has its own domain', function (): void {
    $this->app['env'] = 'production';
    config(['services.fathom.site_id' => 'TESTSITE', 'app.app_panel_domain' => 'app.relaticle.test']);

    $html = view('document.analytics')->render();
    $payload = json_decode(Str::betweenFirst($html, 'data-relaticle-analytics>', '</script>'), true, flags: JSON_THROW_ON_ERROR);

    expect($payload['prefix'])->toBe('');
});

it('loads Fathom on the sign-in page', function (): void {
    $this->app['env'] = 'production';
    config(['services.fathom.site_id' => 'TESTSITE']);

    $this->get(url()->getAppUrl('login'))
        ->assertSuccessful()
        ->assertSee('https://cdn.usefathom.com/script.js', escape: false);
});

it('refuses a disposable address and names only the field that failed for analytics', function (string $email, string $password, string $failed, string $passed): void {
    signUpWithPassword($email, $password)->assertJsonValidationErrors($failed)->assertJsonMissingValidationErrors($passed);

    expect(User::query()->where('email', $email)->exists())->toBeFalse();
})->with([
    'a disposable address' => [fn (): string => 'burner-'.uniqid().'@mailinator.com', 'Password123!', 'email', 'password'],
    'a short password' => [fn (): string => 'weak-event-'.uniqid().'@gmail.com', 'short', 'password', 'email'],
]);

it('names a sign-up for an existing account for analytics, and no refusal for one that succeeds', function (): void {
    $email = 'exists-event-'.uniqid().'@gmail.com';
    $this->postJson(route('app.login.method'), ['email' => $email]);
    User::factory()->create(['email' => $email]);

    $this->postJson(route('app.register.store'), ['email' => $email, 'password' => 'Password123!'])->assertJsonPath('refusal', 'existing_account');
    signUpWithPassword('accepted-event-'.uniqid().'@gmail.com')->assertOk()->assertJsonPath('refusal', null);
});

it('rejects a disposable email in the active locale', function (): void {
    $this->withCredentials()->withUnencryptedCookie(Locales::COOKIE, 'fr');

    $email = 'burner-fr-'.uniqid().'@mailinator.com';

    signUpWithPassword($email)->assertJsonValidationErrors(['email' => 'Les adresses e-mail jetables ne sont pas autorisées.']);
});

it('rejects a signup from a subdomain of a disposable email domain', function (string $email): void {
    signUpWithPassword($email)->assertJsonValidationErrors(['email' => __('validation.indisposable')]);

    expect(User::where('email', $email)->exists())->toBeFalse();
})->with([
    'burner@anything.mailinator.com',
    'burner@sub.yopmail.com',
]);

it('never treats a whitelisted domain as disposable, even when the upstream list adds it', function (string $email): void {
    $storagePath = storage_path('framework/testing/disposable-domains-upstream.json');

    File::ensureDirectoryExists(dirname($storagePath));
    File::put($storagePath, (string) json_encode([Str::after($email, '@')]));

    config([
        'disposable-email.storage' => $storagePath,
        'disposable-email.cache.enabled' => false,
    ]);

    app()->forgetInstance('disposable_email.domains');
    DisposableDomains::clearResolvedInstance('disposable_email.domains');

    try {
        signUpWithPassword($email)->assertJsonMissingValidationErrors();
    } finally {
        File::delete($storagePath);
    }

    expect(User::where('email', $email)->exists())->toBeTrue();
})->with([
    'jane-whitelisted@gmail.com',
    'jane-whitelisted@relaticle.com',
]);

it('rejects a signup from a domain only the local disposable list carries', function (): void {
    $storagePath = storage_path('framework/testing/disposable-domains-local.json');
    $localSources = collect(config('disposable-email.sources'))
        ->reject(fn (string $source): bool => Str::startsWith($source, 'https://'))
        ->values()
        ->all();

    config([
        'disposable-email.sources' => $localSources,
        'disposable-email.storage' => $storagePath,
        'disposable-email.cache.enabled' => false,
    ]);

    app()->forgetInstance('disposable_email.domains');
    DisposableDomains::clearResolvedInstance('disposable_email.domains');

    $email = 'setv'.Str::lower(Str::random(10)).'@mailsink.org';

    try {
        $this->artisan('disposable:update')->assertSuccessful();

        signUpWithPassword($email)->assertJsonValidationErrors(['email' => __('validation.indisposable')]);
    } finally {
        File::delete($storagePath);
    }

    expect(User::where('email', $email)->exists())->toBeFalse();
});

it('rejects a signup whose domain receives mail on a disposable mail host', function (string $mailHost): void {
    $this->app->instance(MailExchangers::class, new MailExchangers(fn (): array => [$mailHost]));

    $email = 'setv'.Str::lower(Str::random(10)).'@gmail.com';

    signUpWithPassword($email)->assertJsonValidationErrors(['email' => __('validation.indisposable')]);

    expect(User::where('email', $email)->exists())->toBeFalse();
})->with([
    'mail.neighbours.sh.',
    'MX2.Neighbours.SH',
    'neighbours.sh',
]);

it('creates the account when the mail host only resembles a disposable one', function (): void {
    $this->app->instance(MailExchangers::class, new MailExchangers(fn (): array => ['mail.notneighbours.sh']));

    $email = 'jane-lookalike-'.uniqid().'@gmail.com';

    signUpWithPassword($email)->assertJsonMissingValidationErrors();

    expect(User::where('email', $email)->exists())->toBeTrue();
});

it('skips the mail host lookup once the domain has failed its dns check', function (): void {
    $lookups = 0;
    $this->app->instance(MailExchangers::class, new MailExchangers(function () use (&$lookups): array {
        $lookups++;

        return [];
    }));

    $email = 'jane-'.uniqid().'@no-mail-server.invalid';

    signUpWithPassword($email)->assertJsonValidationErrors(['email']);

    expect($lookups)->toBe(0)
        ->and(User::where('email', $email)->exists())->toBeFalse();
});

it('does not expose a fortify registration endpoint', function (): void {
    $this->post('/register', [
        'name' => 'Burner User',
        'email' => 'burner-fortify@mailinator.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertStatus(405);

    expect(User::where('email', 'burner-fortify@mailinator.com')->exists())->toBeFalse();
});

it('redirects the bare register path to the login page', function (): void {
    $this->get('/register')->assertRedirect(url()->getAppUrl('login'));
});

it('redirects the register url to the login page', function (): void {
    $this->get(url()->getAppUrl('register'))->assertRedirect(url()->getAppUrl('login'));
});

it('renders the workspace created event once and clears the flag', function (): void {
    $this->app['env'] = 'production';
    config(['services.fathom.site_id' => 'TESTSITE']);
    session()->put('fathom.track_workspace_created', true);

    $html = view('document.analytics')->render();
    $payload = json_decode(Str::betweenFirst($html, 'data-relaticle-analytics>', '</script>'), true, flags: JSON_THROW_ON_ERROR);

    expect($payload['events'])->toHaveCount(1);
    expect($payload['events'][0]['name'])->toBe('workspace_created');
    expect($payload['events'][0]['id'])->toBeUuid();
    expect(session()->has('fathom.track_workspace_created'))->toBeFalse();

    $again = view('document.analytics')->render();

    expect(json_decode(Str::betweenFirst($again, 'data-relaticle-analytics>', '</script>'), true, flags: JSON_THROW_ON_ERROR)['events'])->toBe([]);
});

it('renders each conversion event only for its own flag', function (string $event): void {
    $this->app['env'] = 'production';
    config(['services.fathom.site_id' => 'TESTSITE']);
    $operation = (string) Str::uuid();
    session()->put('fathom.track_'.$event, $operation);
    session()->put('fathom.track_unapproved', true);

    $html = view('document.analytics')->render();
    $payload = json_decode(Str::betweenFirst($html, 'data-relaticle-analytics>', '</script>'), true, flags: JSON_THROW_ON_ERROR);

    expect($payload['events'])->toBe([['id' => $operation, 'name' => $event]]);
    expect(session()->has('fathom.track_'.$event))->toBeFalse();
    expect(session()->has('fathom.track_unapproved'))->toBeTrue();
})->with(['signup', 'workspace_created', 'signup_started', 'email_verified', 'login_completed', 'setup_completed', 'contact_submitted', 'checkout_started']);

it('does not consume analytics flags when tracking is disabled', function (): void {
    $this->app['env'] = 'production';
    config(['services.fathom.site_id' => null]);
    session()->put('fathom.track_signup', true);

    expect(view('document.analytics')->render())->toBe('');
    expect(session()->get('fathom.track_signup'))->toBeTrue();
});

it('stores the guest language on email sign-up', function (): void {
    $email = 'lang-'.uniqid().'@gmail.com';

    $this->withCredentials()->withUnencryptedCookie(Locales::COOKIE, 'de');

    signUpWithPassword($email)->assertJsonPath('refusal', null);

    expect(User::query()->where('email', $email)->sole()->locale)->toBe('de');
});

it('stores the Accept-Language match when an email sign-up has no cookie', function (string $header, ?string $expected): void {
    app()->instance('request', Request::create('/', server: ['HTTP_ACCEPT_LANGUAGE' => $header]));

    $user = resolve(CreateNewUser::class)->execute('header-'.uniqid().'@gmail.com', 'Password123!');

    expect($user->locale)->toBe($expected);
})->with([
    'listed language' => ['fr-FR,fr;q=0.9', 'fr'],
    'unlisted language' => ['pt-BR,pt;q=0.9', null],
]);
