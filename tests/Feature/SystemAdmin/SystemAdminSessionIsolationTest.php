<?php

declare(strict_types=1);

use App\Filament\Pages\Auth\Login;
use App\Models\ActivityLog\Activity;
use App\Models\ActivityLog\Scopes\WorkspaceScope;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Filament\Support\View\ViewManager;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Routing\Redirector;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FAQRCode\Google2FA;
use Relaticle\Ink\Models\Post;
use Relaticle\SystemAdmin\Filament\Pages\Auth\Login as StaffLogin;
use Relaticle\SystemAdmin\Filament\Resources\UserResource\Pages\ViewUser;
use Relaticle\SystemAdmin\Http\Middleware\EnsureAuthenticationContext;
use Relaticle\SystemAdmin\Http\Middleware\IsolateAuthenticationSession;
use Relaticle\SystemAdmin\Models\SystemAdministrator;
use Spatie\LoginLink\Exceptions\DidNotFindUserToLogIn;
use Spatie\LoginLink\Exceptions\NotAllowedInCurrentEnvironment;
use Spatie\LoginLink\Exceptions\NotAllowedInCurrentHost;
use Symfony\Component\HttpFoundation\Response;
use Tests\Helpers\PasskeyAssertionFixture;

mutates(IsolateAuthenticationSession::class, EnsureAuthenticationContext::class);

beforeEach(function (): void {
    config()->set([
        'app.url' => 'https://example.test',
        'app.app_panel_domain' => 'app.example.test',
        'app.sysadmin_domain' => 'staff.example.test',
        'session.driver' => 'database',
        'session.domain' => '.example.test',
        'session.secure' => true,
        'system-admin.session.driver' => 'database',
    ]);

    $this->initialFilamentView = clone FilamentView::getFacadeRoot();
    $routes = new RouteCollection;

    foreach (app('router')->getRoutes() as $route) {
        $route = clone $route;
        $route->compiled = null;
        $route->flushController();

        foreach (['app' => 'app.example.test', 'sysadmin' => 'staff.example.test'] as $panel => $domain) {
            if ($route->named("filament.{$panel}.*")) {
                $route->domain($domain)->setUri(preg_replace("/^{$panel}(?:\/|$)/", '', $route->uri()) ?: '/');
            }
        }

        $routes->add($route);
    }

    app('router')->setRoutes($routes);
    app('url')->setRoutes($routes);
    Filament::getPanel('app')->domain('app.example.test')->path('');
    Filament::getPanel('sysadmin')->domain('staff.example.test')->path('');
});

/**
 * @param  array<string, array<string, string>>  $cookies
 * @param  array<string, mixed>  $data
 * @return TestResponse<Response>
 */
function isolatedAuthRequest(array &$cookies, string $method, string $url, array $data = []): TestResponse
{
    Auth::forgetGuards();
    app()->forgetInstance('auth.driver');
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    app()->forgetInstance('cookie');
    Cookie::clearResolvedInstance('cookie');
    app()->forgetInstance('redirect');
    Redirect::clearResolvedInstance('redirect');
    app()->forgetInstance(ResponseFactory::class);
    foreach (app('router')->getRoutes() as $route) {
        $route->flushController();
    }
    Auth::shouldUse('web');
    app()->forgetInstance('filament');
    Filament::clearResolvedInstance('filament');
    app()->instance(ViewManager::class, clone test()->initialFilamentView);
    FilamentView::clearResolvedInstance(ViewManager::class);
    app('livewire')->flushState();

    $host = parse_url($url, PHP_URL_HOST);
    $sent = [];

    foreach ($cookies as $domain => $values) {
        if ($domain === $host || (str_starts_with($domain, '.') && str_ends_with($host, $domain))) {
            $sent = array_replace($sent, $values);
        }
    }

    $response = test()->call($method, $url, [], $sent, [], [
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json',
        ...(str_ends_with($url, '/update') ? ['HTTP_X_LIVEWIRE' => 'true'] : []),
    ], json_encode($data, JSON_THROW_ON_ERROR));

    foreach ($response->headers->getCookies() as $cookie) {
        $domain = $cookie->getDomain() ?: $host;
        $cookies[$domain][$cookie->getName()] = $cookie->getValue();

        if ($cookie->getExpiresTime() !== 0 && $cookie->getExpiresTime() <= time()) {
            unset($cookies[$domain][$cookie->getName()]);
        }
    }

    Exceptions::assertNothingReported();

    return $response;
}

/** @param array<string, array<string, string>> $cookies */
function signInIsolatedStaff(array &$cookies, SystemAdministrator $administrator): void
{
    $options = isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/passkeys/login/options')
        ->assertOk()->json('options');
    $challenge = base64_decode(strtr($options['challenge'], '-_', '+/'), true);
    $assertion = PasskeyAssertionFixture::build($options['rpId'], 'https://staff.example.test', $challenge);

    $administrator->passkeys()->create([
        'name' => 'Work laptop',
        'credential_id' => PasskeyAssertionFixture::base64Url($assertion['credentialId']),
        'credential' => $assertion['storedCredential'],
    ]);

    isolatedAuthRequest($cookies, 'POST', 'https://staff.example.test/passkeys/login', $assertion['payload'])
        ->assertOk();
}

final class StaffSessionRedirectController extends Controller
{
    public function __construct(private readonly Redirector $redirector) {}

    public function __invoke(): RedirectResponse
    {
        return $this->redirector->to('https://staff.example.test/session-flash')->with('notice', 'Saved');
    }
}

it('persists staff flash messages when a controller constructor resolves the redirector', function (): void {
    Route::domain('staff.example.test')->middleware('web')->group(function (): void {
        Route::get('/session-redirect', StaffSessionRedirectController::class);
        Route::get('/session-flash', fn (Request $request): array => ['notice' => $request->session()->get('notice')]);
    });
    $cookies = [];

    isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/session-redirect')
        ->assertRedirect('https://staff.example.test/session-flash');

    isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/session-flash')
        ->assertOk()->assertJson(['notice' => 'Saved']);
});

it('persists staff flash messages on the first HTTP request after application boot', function (): void {
    Route::middleware('web')->group(base_path('routes/web.php'));

    Route::domain('staff.example.test')->middleware('web')->group(function (): void {
        Route::get('/session-redirect', StaffSessionRedirectController::class);
        Route::get('/session-flash', fn (Request $request): array => ['notice' => $request->session()->get('notice')]);
    });
    $cookies = [];
    $response = $this->getJson('https://staff.example.test/session-redirect')
        ->assertRedirect('https://staff.example.test/session-flash');
    foreach ($response->headers->getCookies() as $cookie) {
        $cookies[$cookie->getDomain() ?: 'staff.example.test'][$cookie->getName()] = $cookie->getValue();
    }

    isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/session-flash')
        ->assertOk()->assertJson(['notice' => 'Saved']);
});

it('gives staff a secure host-only cookie and separate database storage', function (): void {
    $cookies = [];
    $customer = isolatedAuthRequest($cookies, 'GET', 'https://example.test/passkeys/login/options')->assertOk();
    $staff = isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/passkeys/login/options')->assertOk();
    $customerCookie = $customer->getCookie(config('session.cookie'));
    $staffCookie = $staff->getCookie('__Host-'.config('system-admin.session.cookie'));

    expect($customerCookie)->not->toBeNull()
        ->and($staffCookie)->not->toBeNull()
        ->and($staffCookie->getDomain())->toBeNull()
        ->and($staffCookie->isSecure())->toBeTrue()
        ->and($staffCookie->isHttpOnly())->toBeTrue()
        ->and($staffCookie->getSameSite())->toBe('strict');

    expect(DB::table('sessions')->where('id', $customerCookie->getValue())->exists())->toBeTrue()
        ->and(DB::table('system_administrator_sessions')->where('id', $staffCookie->getValue())->exists())->toBeTrue()
        ->and(DB::table('sessions')->where('id', $staffCookie->getValue())->exists())->toBeFalse();
});

it('keeps idle customer sessions when the session store is resolved before the staff request', function (): void {
    config()->set('session.lottery', [1, 1]);
    DB::table('sessions')->insert([
        'id' => 'idle-customer',
        'payload' => '',
        'last_activity' => now()->subMinutes(61)->getTimestamp(),
    ]);
    app()->forgetInstance('session.store');
    app('session.store');

    $this->get('https://staff.example.test/login')->assertOk();

    expect(DB::table('sessions')->pluck('id')->all())->toBe(['idle-customer'])
        ->and(DB::table('system_administrator_sessions')->count())->toBe(1);
});

it('ends the staff session with the browser only when configured to', function (bool $expireOnClose): void {
    config()->set([
        'system-admin.session.expire_on_close' => $expireOnClose,
        'system-admin.session.lifetime' => 480,
    ]);
    $this->freezeTime();
    $cookies = [];
    $response = isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/passkeys/login/options')->assertOk();

    expect($response->getCookie('__Host-'.config('system-admin.session.cookie'))->getExpiresTime())
        ->toBe($expireOnClose ? 0 : now()->addMinutes(480)->getTimestamp());
})->with([
    'on browser close' => [true],
    'after the idle lifetime' => [false],
]);

it('isolates staff sessions when the configured hostname contains uppercase letters', function (): void {
    config()->set('app.sysadmin_domain', 'Staff.Example.test');
    foreach (app('router')->getRoutes() as $route) {
        if ($route->getDomain() === 'staff.example.test') {
            $route->domain('Staff.Example.test');
        }
    }
    $cookies = [];
    $response = isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/passkeys/login/options')->assertOk();
    $cookie = $response->getCookie('__Host-'.config('system-admin.session.cookie'));

    expect($cookie)->not->toBeNull();
    expect(DB::table('system_administrator_sessions')->where('id', $cookie->getValue())->exists())->toBeTrue()
        ->and(DB::table('sessions')->where('id', $cookie->getValue())->exists())->toBeFalse();
});

it('keeps staff signed in through customer password login and logout', function (string $driver): void {
    config()->set('system-admin.session.driver', $driver);
    $directory = sys_get_temp_dir().'/relaticle-staff-'.Str::uuid();
    config()->set('system-admin.session.files', $directory);
    $this->beforeApplicationDestroyed(function () use ($directory): void {
        File::deleteDirectory($directory);
    });
    $cookies = [];
    $administrator = SystemAdministrator::factory()->create();
    $customer = User::factory()->withWorkspace()->create();
    signInIsolatedStaff($cookies, $administrator);

    isolatedAuthRequest($cookies, 'POST', 'https://app.example.test/login', [
        'email' => $customer->email,
        'password' => 'password',
    ])->assertOk()->assertJson(['two_factor' => false]);

    isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/login')->assertRedirect('https://staff.example.test');
    isolatedAuthRequest($cookies, 'POST', 'https://app.example.test/logout')->assertRedirect();
    isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/login')->assertRedirect('https://staff.example.test');

    expect(DB::table('sessions')->where('user_id', $administrator->id)->exists())->toBeFalse()
        ->and(DB::table('system_administrator_sessions')->where('user_id', $administrator->id)->exists())->toBe($driver === 'database');
})->with(['database', 'file']);

it('refuses customer password authentication on the staff hostname', function (): void {
    $cookies = [];
    $customer = User::factory()->withWorkspace()->create();

    isolatedAuthRequest($cookies, 'POST', 'https://staff.example.test/login', [
        'email' => $customer->email,
        'password' => 'password',
    ])->assertNotFound();

    expect(DB::table('system_administrator_sessions')->where('user_id', $customer->id)->exists())->toBeFalse();
});

it('rejects a saved staff page snapshot on the customer host after staff logout', function (string $page, string $component): void {
    $cookies = [];
    $administrator = SystemAdministrator::factory()->create();
    $customer = User::factory()->withWorkspace()->create();
    signInIsolatedStaff($cookies, $administrator);

    $response = isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test'.$page)->assertOk();
    preg_match_all('/wire:snapshot="([^"]+)"/', $response->getContent(), $matches);
    $snapshot = collect($matches[1])
        ->map(fn (string $value): string => html_entity_decode($value, ENT_QUOTES))
        ->first(fn (string $value): bool => str_contains(json_decode($value, true, flags: JSON_THROW_ON_ERROR)['memo']['name'], $component));

    expect($snapshot)->not->toBeNull();
    isolatedAuthRequest($cookies, 'POST', 'https://staff.example.test/logout')->assertRedirect();
    isolatedAuthRequest($cookies, 'POST', 'https://app.example.test/login', [
        'email' => $customer->email,
        'password' => 'password',
    ])->assertOk();

    isolatedAuthRequest($cookies, 'POST', 'https://app.example.test'.route('default-livewire.update', absolute: false), [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [['path' => '', 'method' => '$refresh', 'params' => []]],
        ]],
    ])->assertStatus(419);
})->with([
    'model catalog' => ['/ai-models', 'ManageAiSettings'],
    'dashboard' => ['/instance', '\\Pages\\Dashboard'],
    'widget' => ['/instance', 'InstanceStats'],
    'shared notifications' => ['/instance', 'DatabaseNotifications'],
    'shared topbar' => ['/instance', 'Topbar'],
    ...(class_exists('Relaticle\\Cloud\\CloudServiceProvider') ? [
        'shared global search' => ['/instance', 'GlobalSearch'],
    ] : []),
]);

it('keeps the customer signed in through staff login and logout with identical account ids', function (): void {
    $cookies = [];
    $customer = User::factory()->withWorkspace()->create();
    $administrator = SystemAdministrator::factory()->create(['id' => $customer->id]);

    isolatedAuthRequest($cookies, 'POST', 'https://app.example.test/login', [
        'email' => $customer->email,
        'password' => 'password',
    ])->assertOk();
    signInIsolatedStaff($cookies, $administrator);
    isolatedAuthRequest($cookies, 'POST', 'https://staff.example.test/logout')->assertRedirect();
    isolatedAuthRequest($cookies, 'GET', 'https://app.example.test/passkeys/confirm/options')->assertOk();

    expect(DB::table('sessions')->where('user_id', $customer->id)->exists())->toBeTrue()
        ->and(DB::table('system_administrator_sessions')->where('user_id', $administrator->id)->exists())->toBeFalse();
});

it('restores no staff session from a matching remember cookie', function (): void {
    $cookies = [];
    $administrator = SystemAdministrator::factory()->create(['remember_token' => 'issued-before-the-change']);
    $recaller = Auth::guard('sysadmin')->getRecallerName();
    $hash = $administrator->password;
    $cookies['staff.example.test'][$recaller] = encrypt(CookieValuePrefix::create($recaller, app('encrypter')->getKey())."{$administrator->getKey()}|issued-before-the-change|{$hash}", false);

    isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/')->assertUnauthorized();

    $sessions = DB::table('system_administrator_sessions')->get();
    expect($sessions->every(fn (object $row): bool => $row->user_id === null))->toBeTrue();
});

it('serves staff blog previews while still requiring a valid signature', function (): void {
    $cookies = [];
    $administrator = SystemAdministrator::factory()->create();
    $post = Post::factory()->draft()->create();
    signInIsolatedStaff($cookies, $administrator);
    $url = $post->getUrl();

    expect(parse_url($url, PHP_URL_HOST))->toBe('staff.example.test');
    isolatedAuthRequest($cookies, 'GET', $url)->assertOk()->assertSee($post->title)->assertSee('Edit Post');
    isolatedAuthRequest($cookies, 'GET', $url.'&changed=1')->assertForbidden();
})->skip(fn (): bool => ! class_exists('Relaticle\\Cloud\\CloudServiceProvider'), 'The blog front end needs the cloud package.');

it('ignores staff authentication retained in a legacy customer session', function (): void {
    $cookies = [];
    $customer = User::factory()->withWorkspace()->create();
    $administrator = SystemAdministrator::factory()->create();
    $response = isolatedAuthRequest($cookies, 'POST', 'https://app.example.test/login', [
        'email' => $customer->email,
        'password' => 'password',
    ])->assertOk();
    $id = $response->getCookie(config('session.cookie'))->getValue();
    $payload = unserialize(base64_decode(DB::table('sessions')->where('id', $id)->value('payload')));
    $payload[Auth::guard('sysadmin')->getName()] = $administrator->id;
    DB::table('sessions')->where('id', $id)->update(['payload' => base64_encode(serialize($payload))]);

    isolatedAuthRequest($cookies, 'GET', 'https://app.example.test/passkeys/confirm/options')->assertOk();
    $this->assertGuest('sysadmin');
    $stored = unserialize(base64_decode(DB::table('sessions')->where('id', $id)->value('payload')));
    expect($stored)->not->toHaveKey(Auth::guard('sysadmin')->getName());
    isolatedAuthRequest($cookies, 'GET', 'https://app.example.test/passkeys/confirm/options')->assertOk();
});

it('redirects staff published blog links to the public hostname', function (): void {
    $cookies = [];
    $administrator = SystemAdministrator::factory()->create();
    $post = Post::factory()->published()->create();
    signInIsolatedStaff($cookies, $administrator);

    isolatedAuthRequest($cookies, 'GET', $post->getUrl())
        ->assertStatus(301)->assertRedirect('https://example.test/blog/'.$post->slug);
})->skip(fn (): bool => ! class_exists('Relaticle\\Cloud\\CloudServiceProvider'), 'The blog front end needs the cloud package.');

it('redirects public navigation from the staff hostname', function (string $route, array $parameters): void {
    $cookies = [];
    $path = route($route, $parameters, absolute: false);

    isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test'.$path)
        ->assertStatus(301)->assertRedirect('https://example.test'.$path);
})->with([
    'security.txt' => ['securityTxt', []],
    ...(class_exists('Relaticle\\Cloud\\CloudServiceProvider') ? [
        'pricing' => ['pricing', []],
        'blog' => ['blog.index', []],
        'category' => ['blog.category', ['slug' => 'announcements']],
        'documentation' => ['documentation.index', []],
        'help' => ['help.index', []],
    ] : []),
]);

it('limits the staff development login link to the local environment', function (string $environment): void {
    $cookies = [];
    $administrator = SystemAdministrator::factory()->create();
    config()->set('login-link.allowed_hosts', ['staff.example.test']);
    $this->app->detectEnvironment(fn (): string => $environment);
    $this->beforeApplicationDestroyed(function (): void {
        Request::setTrustedHosts([]);
    });
    $this->withoutMiddleware(PreventRequestForgery::class);

    $response = isolatedAuthRequest($cookies, 'POST', 'https://staff.example.test/laravel-login-link-login', [
        'email' => $administrator->email,
        'guard' => 'sysadmin',
        'user_model' => SystemAdministrator::class,
        'redirect_url' => 'https://staff.example.test/',
    ]);

    if ($environment === 'local') {
        $response->assertRedirect('https://staff.example.test/');
        isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/login')->assertRedirect();
    } else {
        $response->assertNotFound();
        expect(DB::table('system_administrator_sessions')->whereNotNull('user_id')->exists())->toBeFalse();
    }
})->with(['local', 'production']);

it('allows the local login link only on development hosts', function (string $host, array $ampEnvironment, bool $allowed): void {
    $cookies = [];
    $administrator = SystemAdministrator::factory()->create();
    foreach (['AMP_ORB', 'AMP_PORTAL_DOMAIN', 'AMP_ORB_SERVICE', 'PUBLIC_URL'] as $name) {
        $value = $ampEnvironment[$name] ?? null;
        $original = [getenv($name), $_ENV[$name] ?? null, $_SERVER[$name] ?? null];
        putenv($value === null ? $name : "{$name}={$value}");
        unset($_ENV[$name], $_SERVER[$name]);
        $this->beforeApplicationDestroyed(function () use ($name, $original): void {
            putenv($original[0] === false ? $name : "{$name}={$original[0]}");
            foreach ([1 => '_ENV', 2 => '_SERVER'] as $index => $global) {
                if ($original[$index] !== null) {
                    $GLOBALS[$global][$name] = $original[$index];
                }
            }
        });
    }
    config()->set('app.url', "https://{$host}");
    config()->set('app.app_panel_domain', null);
    config()->set('app.sysadmin_domain', $host);
    config()->set('login-link.allowed_hosts', (require config_path('login-link.php'))['allowed_hosts']);
    $this->app->detectEnvironment(fn (): string => 'local');
    $this->beforeApplicationDestroyed(function (): void {
        Request::setTrustedHosts([]);
    });
    $this->withoutMiddleware(PreventRequestForgery::class);
    Exceptions::dontReport(NotAllowedInCurrentHost::class);

    $response = isolatedAuthRequest($cookies, 'POST', "https://{$host}/laravel-login-link-login", [
        'email' => $administrator->email,
        'guard' => 'sysadmin',
        'user_model' => SystemAdministrator::class,
        'redirect_url' => "https://{$host}/",
    ]);

    if ($allowed) {
        $response->assertRedirect("https://{$host}/");

        return;
    }

    $response->assertServerError();
    expect(DB::table('system_administrator_sessions')->whereNotNull('user_id')->exists())->toBeFalse();
})->with([
    'public host' => ['crm.example.com', [], false],
    'development host' => ['staff.example.test', [], true],
    'amp orb portal host' => ['t-abc-p21109.onamp.dev', ['AMP_ORB' => '1', 'AMP_PORTAL_DOMAIN' => 'onamp.dev'], true],
    'amp portal host outside an orb' => ['t-abc-p21109.onamp.dev', [], false],
    'public host inside an orb' => ['crm.example.com', ['AMP_ORB' => '1', 'AMP_PORTAL_DOMAIN' => 'onamp.dev'], false],
    'amp runner service portal host' => ['herd-web--abc.onamp.dev', ['AMP_ORB_SERVICE' => 'herd-web', 'PUBLIC_URL' => 'https://herd-web--abc.onamp.dev/'], true],
    'other portal host in a runner service' => ['app--xyz.onamp.dev', ['AMP_ORB_SERVICE' => 'herd-web', 'PUBLIC_URL' => 'https://herd-web--abc.onamp.dev/'], false],
    'portal url outside a runner service' => ['herd-web--abc.onamp.dev', ['PUBLIC_URL' => 'https://herd-web--abc.onamp.dev/'], false],
]);

it('refuses the local login link on a spoofed development host when the app url is public', function (): void {
    $cookies = [];
    SystemAdministrator::factory()->create();
    config()->set('app.url', 'https://crm.example.com');
    config()->set('app.app_panel_domain', null);
    config()->set('app.sysadmin_domain', null);
    $loginLink = require config_path('login-link.php');
    config()->set('login-link.allowed_environments', $loginLink['allowed_environments']);
    config()->set('login-link.allowed_hosts', $loginLink['allowed_hosts']);
    $this->app->detectEnvironment(fn (): string => 'local');
    $this->beforeApplicationDestroyed(function (): void {
        Request::setTrustedHosts([]);
    });
    $this->withoutMiddleware(PreventRequestForgery::class);
    Exceptions::dontReport(NotAllowedInCurrentEnvironment::class);

    isolatedAuthRequest($cookies, 'POST', 'https://localhost/laravel-login-link-login', [
        'guard' => 'sysadmin',
        'user_model' => SystemAdministrator::class,
        'redirect_url' => 'https://localhost/',
    ])->assertServerError();

    expect(DB::table('system_administrator_sessions')->whereNotNull('user_id')->exists())->toBeFalse();
});

it('does not create a user for an unknown address through the local login link', function (): void {
    $cookies = [];
    config()->set('login-link.allowed_hosts', ['staff.example.test']);
    $this->app->detectEnvironment(fn (): string => 'local');
    $this->beforeApplicationDestroyed(function (): void {
        Request::setTrustedHosts([]);
    });
    $this->withoutMiddleware(PreventRequestForgery::class);

    Exceptions::dontReport(DidNotFindUserToLogIn::class);

    isolatedAuthRequest($cookies, 'POST', 'https://staff.example.test/laravel-login-link-login', [
        'email' => 'minted@example.test',
        'guard' => 'sysadmin',
        'user_model' => SystemAdministrator::class,
        'redirect_url' => 'https://staff.example.test/',
    ]);

    expect(SystemAdministrator::query()->where('email', 'minted@example.test')->exists())->toBeFalse();
});

it('rejects a customer login snapshot on the staff host before authenticating', function (): void {
    $cookies = [];
    $customer = User::factory()->withWorkspace()->create();
    $page = isolatedAuthRequest($cookies, 'GET', 'https://app.example.test/login')->assertOk();
    preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
    $snapshot = collect($matches[1])
        ->map(fn (string $value): string => html_entity_decode($value, ENT_QUOTES))
        ->first(fn (string $value): bool => json_decode($value, true, flags: JSON_THROW_ON_ERROR)['memo']['name'] === Login::class);
    expect($snapshot)->not->toBeNull();

    isolatedAuthRequest($cookies, 'POST', 'https://staff.example.test'.route('default-livewire.update', absolute: false), [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => ['data.email' => $customer->email, 'data.password' => 'password'],
            'calls' => [['path' => '', 'method' => 'authenticate', 'params' => []]],
        ]],
    ])->assertStatus(419);

    expect(DB::table('system_administrator_sessions')->whereNotNull('user_id')->exists())->toBeFalse();
});

it('requires the native staff password and MFA challenge while keeping the customer session', function (): void {
    $cookies = [];
    $customer = User::factory()->withWorkspace()->create();
    $administrator = SystemAdministrator::factory()->create();
    isolatedAuthRequest($cookies, 'POST', 'https://app.example.test/login', [
        'email' => $customer->email,
        'password' => 'password',
    ])->assertOk();

    $page = isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/login')->assertOk();
    preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
    $snapshot = collect($matches[1])
        ->map(fn (string $value): string => html_entity_decode($value, ENT_QUOTES))
        ->first(fn (string $value): bool => json_decode($value, true, flags: JSON_THROW_ON_ERROR)['memo']['name'] === StaffLogin::class);
    expect($snapshot)->not->toBeNull();
    $endpoint = 'https://staff.example.test'.route('default-livewire.update', absolute: false);
    $challenge = isolatedAuthRequest($cookies, 'POST', $endpoint, [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => ['data.email' => $administrator->email, 'data.password' => 'password'],
            'calls' => [['path' => '', 'method' => 'authenticate', 'params' => []]],
        ]],
    ])->assertOk();
    expect(DB::table('system_administrator_sessions')->whereNotNull('user_id')->exists())->toBeFalse();

    $code = resolve(Google2FA::class)->getCurrentOtp($administrator->app_authentication_secret);
    isolatedAuthRequest($cookies, 'POST', $endpoint, [
        'components' => [[
            'snapshot' => $challenge->json('components.0.snapshot'),
            'updates' => ['data.multiFactor.app.code' => $code],
            'calls' => [['path' => '', 'method' => 'authenticate', 'params' => []]],
        ]],
    ])->assertOk()->assertJsonPath('components.0.effects.redirect', 'https://staff.example.test');
    isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/instance')->assertOk()->assertSee('Dashboard');
    isolatedAuthRequest($cookies, 'GET', 'https://app.example.test/passkeys/confirm/options')->assertOk();
    expect(DB::table('system_administrator_sessions')->where('user_id', $administrator->id)->exists())->toBeTrue();
});

it('rejects the other hosts CSRF token in both directions', function (): void {
    $cookies = [];
    $user = User::factory()->withWorkspace()->create();
    $administrator = SystemAdministrator::factory()->create();
    isolatedAuthRequest($cookies, 'POST', 'https://app.example.test/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk();
    signInIsolatedStaff($cookies, $administrator);
    $this->app->detectEnvironment(fn (): string => 'local');
    $customer = isolatedAuthRequest($cookies, 'GET', 'https://app.example.test/passkeys/confirm/options')->assertOk();
    $staff = isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/login')->assertRedirect();
    $customerId = $customer->getCookie(config('session.cookie'))->getValue();
    $staffId = $staff->getCookie('__Host-'.config('system-admin.session.cookie'))->getValue();
    $customerToken = unserialize(base64_decode(DB::table('sessions')->where('id', $customerId)->value('payload')))['_token'];
    $staffToken = unserialize(base64_decode(DB::table('system_administrator_sessions')->where('id', $staffId)->value('payload')))['_token'];

    isolatedAuthRequest($cookies, 'POST', 'https://staff.example.test/logout', ['_token' => $customerToken])->assertStatus(419);
    isolatedAuthRequest($cookies, 'POST', 'https://app.example.test/logout', ['_token' => $staffToken])->assertStatus(419);
});

it('loads staff lazy widgets normally and rejects their signed mount parameters on the customer host', function (): void {
    $cookies = [];
    $administrator = SystemAdministrator::factory()->create();
    signInIsolatedStaff($cookies, $administrator);
    $page = isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/instance')->assertOk();
    $html = html_entity_decode($page->getContent(), ENT_QUOTES);
    $matched = preg_match("/__lazyLoad\\('([^']+)'\\)/", $html, $lazy);
    expect($matched)->toBe(1);
    $inner = json_decode(base64_decode($lazy[1]), true, flags: JSON_THROW_ON_ERROR);
    $component = $inner['data']['forComponent'];
    preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
    $outer = collect($matches[1])
        ->map(fn (string $value): string => html_entity_decode($value, ENT_QUOTES))
        ->first(fn (string $value): bool => json_decode($value, true, flags: JSON_THROW_ON_ERROR)['memo']['name'] === $component);
    expect($outer)->not->toBeNull();

    isolatedAuthRequest($cookies, 'POST', 'https://staff.example.test'.route('default-livewire.update', absolute: false), [
        'components' => [[
            'snapshot' => $outer,
            'updates' => [],
            'calls' => [['path' => '', 'method' => '__lazyLoad', 'params' => [$lazy[1]]]],
        ]],
    ])->assertOk()->assertJsonStructure(['components' => [['effects' => ['html']]]]);

    isolatedAuthRequest($cookies, 'POST', 'https://app.example.test'.route('default-livewire.update', absolute: false), [
        'components' => [[
            'snapshot' => json_encode($inner, JSON_THROW_ON_ERROR),
            'updates' => [],
            'calls' => [],
        ]],
    ])->assertStatus(419);
});

it('restores customer session configuration after a failed staff request', function (): void {
    $cookies = [];
    $original = config('session');
    app('auth.driver');
    isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/passkeys/options')->assertUnauthorized();
    expect(config('session'))->toBe($original)
        ->and(config('auth.defaults.guard'))->toBe('web')
        ->and(app('auth.driver')->getName())->toBe(Auth::guard('web')->getName());

    $response = isolatedAuthRequest($cookies, 'GET', 'https://example.test/passkeys/login/options')->assertOk();
    expect($response->getCookie($original['cookie'])->getDomain())->toBe('.example.test');
});

it('removes foreign authentication from protected panel requests', function (string $context): void {
    $cookies = [];
    $customer = User::factory()->withWorkspace()->create();
    $administrator = SystemAdministrator::factory()->create();
    $customerResponse = isolatedAuthRequest($cookies, 'POST', 'https://app.example.test/login', [
        'email' => $customer->email,
        'password' => 'password',
    ])->assertOk();
    signInIsolatedStaff($cookies, $administrator);
    $staffResponse = isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/instance')->assertOk();
    $isStaff = $context === 'sysadmin';
    $response = $isStaff ? $staffResponse : $customerResponse;
    $cookie = $isStaff ? '__Host-'.config('system-admin.session.cookie') : config('session.cookie');
    $table = $isStaff ? 'system_administrator_sessions' : 'sessions';
    $foreignGuard = $isStaff ? 'web' : 'sysadmin';
    $id = $response->getCookie($cookie)->getValue();
    $payload = unserialize(base64_decode(DB::table($table)->where('id', $id)->value('payload')));
    $payload[Auth::guard($foreignGuard)->getName()] = $isStaff ? $customer->id : $administrator->id;
    DB::table($table)->where('id', $id)->update(['payload' => base64_encode(serialize($payload))]);

    isolatedAuthRequest($cookies, 'GET', $isStaff
        ? 'https://staff.example.test/instance'
        : 'https://app.example.test/'.$customer->currentWorkspace->slug.'/companies')->assertOk();

    $this->assertGuest($foreignGuard);
    $stored = unserialize(base64_decode(DB::table($table)->where('id', $id)->value('payload')));
    expect($stored)->not->toHaveKey(Auth::guard($foreignGuard)->getName());
})->with(['web', 'sysadmin']);

it('ends a staff session 24 hours after sign-in despite activity', function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $cookies = [];
    signInIsolatedStaff($cookies, SystemAdministrator::factory()->create());
    isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/instance')->assertOk();

    foreach (range(1, 47) as $ignored) {
        $this->travelTo(now()->addMinutes(30));
        isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/instance')->assertOk();
    }

    $this->travelTo(now()->addMinutes(29));
    isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/instance')->assertOk();

    $this->travelTo(now()->addMinutes(2));

    isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/instance')->assertStatus(419);
    isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/instance')->assertUnauthorized();
});

it('ends a staff session after 60 idle minutes', function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $cookies = [];
    signInIsolatedStaff($cookies, SystemAdministrator::factory()->create());
    isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/instance')->assertOk();

    $this->travelTo(now()->addMinutes(59));
    isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/instance')->assertOk();

    $this->travelTo(now()->addMinutes(61));
    isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/instance')->assertUnauthorized();
});

/**
 * @param  array<string, array<string, string>>  $cookies
 * @return TestResponse<Response>
 */
function staffLivewireRefresh(array &$cookies, string $snapshot): TestResponse
{
    return isolatedAuthRequest($cookies, 'POST', 'https://staff.example.test'.route('default-livewire.update', absolute: false), [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [['path' => '', 'method' => '$refresh', 'params' => []]],
        ]],
    ]);
}

function staffDashboardSnapshot(array &$cookies): string
{
    $page = isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/instance')->assertOk();
    preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);

    return collect($matches[1])
        ->map(fn (string $value): string => html_entity_decode($value, ENT_QUOTES))
        ->first(fn (string $value): bool => str_contains(json_decode($value, true, flags: JSON_THROW_ON_ERROR)['memo']['name'], '\\Pages\\Dashboard'));
}

it('refuses a staff Livewire update 24 hours after sign-in and ends the session', function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $cookies = [];
    signInIsolatedStaff($cookies, SystemAdministrator::factory()->create());
    $snapshot = staffDashboardSnapshot($cookies);

    foreach (range(1, 47) as $ignored) {
        $this->travelTo(now()->addMinutes(30));
        staffLivewireRefresh($cookies, $snapshot)->assertOk();
    }

    $this->travelTo(now()->addMinutes(31));

    staffLivewireRefresh($cookies, $snapshot)->assertStatus(419);
    isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/instance')->assertUnauthorized();
});

it('keeps a staff session alive through Livewire updates made inside the idle limit', function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $cookies = [];
    signInIsolatedStaff($cookies, SystemAdministrator::factory()->create());
    $snapshot = staffDashboardSnapshot($cookies);

    foreach (range(1, 3) as $ignored) {
        $this->travelTo(now()->addMinutes(30));
        staffLivewireRefresh($cookies, $snapshot)->assertOk();
    }

    isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/instance')->assertOk();
});

it('leaves a customer Livewire update alone after the staff idle limit', function (): void {
    $this->freezeSecond();
    $cookies = [];
    $customer = User::factory()->withWorkspace()->create();
    isolatedAuthRequest($cookies, 'POST', 'https://app.example.test/login', [
        'email' => $customer->email,
        'password' => 'password',
    ])->assertOk();
    $page = isolatedAuthRequest($cookies, 'GET', 'https://app.example.test/'.$customer->currentWorkspace->slug.'/companies')->assertOk();
    preg_match('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);

    $this->travelTo(now()->addMinutes(90));

    isolatedAuthRequest($cookies, 'POST', 'https://app.example.test'.route('default-livewire.update', absolute: false), [
        'components' => [[
            'snapshot' => html_entity_decode($matches[1], ENT_QUOTES),
            'updates' => [],
            'calls' => [['path' => '', 'method' => '$refresh', 'params' => []]],
        ]],
    ])->assertOk();
    $this->assertAuthenticated('web');
});

it('requires second factor enrollment on an existing staff Livewire page', function (): void {
    $cookies = [];
    $administrator = SystemAdministrator::factory()->create();
    signInIsolatedStaff($cookies, $administrator);
    $page = isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/instance')->assertOk();
    preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
    $snapshot = collect($matches[1])
        ->map(fn (string $value): string => html_entity_decode($value, ENT_QUOTES))
        ->first(fn (string $value): bool => str_contains(json_decode($value, true, flags: JSON_THROW_ON_ERROR)['memo']['name'], '\\Pages\\Dashboard'));
    expect($snapshot)->not->toBeNull();
    $administrator->update(['app_authentication_secret' => null]);

    isolatedAuthRequest($cookies, 'POST', 'https://staff.example.test'.route('default-livewire.update', absolute: false), [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [['path' => '', 'method' => '$refresh', 'params' => []]],
        ]],
    ])->assertRedirect(Filament::getPanel('sysadmin')->getSetUpRequiredMultiFactorAuthenticationUrl());
});

function mintImpersonationLink(SystemAdministrator $administrator, User $customer): string
{
    Filament::setCurrentPanel('sysadmin');
    test()->actingAs($administrator, 'sysadmin');

    $exceptions = Exceptions::getFacadeRoot();
    $handler = $exceptions->handler();

    $link = livewire(ViewUser::class, ['record' => $customer->getKey()])
        ->callAction('impersonate')
        ->effects['redirect'];

    $exceptions->setHandler($handler);

    return $link;
}

it('hands an impersonation from the staff host to the customer host', function (): void {
    $cookies = [];
    $administrator = SystemAdministrator::factory()->create();
    $customer = User::factory()->withWorkspace()->create();

    signInIsolatedStaff($cookies, $administrator);
    $link = mintImpersonationLink($administrator, $customer);

    expect(parse_url($link, PHP_URL_HOST))->toBe('app.example.test');

    isolatedAuthRequest($cookies, 'GET', $link)->assertRedirect('https://app.example.test');
    isolatedAuthRequest($cookies, 'GET', 'https://app.example.test/passkeys/confirm/options')->assertOk();

    expect(DB::table('sessions')->where('user_id', $customer->id)->exists())->toBeFalse()
        ->and(DB::table('sessions')->whereNull('user_id')->exists())->toBeTrue()
        ->and(DB::table('system_administrator_sessions')->where('user_id', $administrator->id)->exists())->toBeTrue();
});

it('refuses the impersonation link on the staff host and a second use on the customer host', function (): void {
    $cookies = [];
    $administrator = SystemAdministrator::factory()->create();
    $customer = User::factory()->withWorkspace()->create();

    signInIsolatedStaff($cookies, $administrator);
    $link = mintImpersonationLink($administrator, $customer);

    isolatedAuthRequest($cookies, 'GET', str_replace('app.example.test', 'staff.example.test', $link))->assertNotFound();
    isolatedAuthRequest($cookies, 'GET', $link)->assertRedirect();

    $replayed = [];
    isolatedAuthRequest($replayed, 'GET', $link)->assertForbidden();

    isolatedAuthRequest($replayed, 'GET', 'https://app.example.test/passkeys/confirm/options')->assertUnauthorized();
    isolatedAuthRequest($cookies, 'GET', 'https://app.example.test/passkeys/confirm/options')->assertOk();
});

it('returns to the staff host on stop and credits both records to the administrator', function (): void {
    $cookies = [];
    $administrator = SystemAdministrator::factory()->create();
    $customer = User::factory()->withWorkspace()->create();

    signInIsolatedStaff($cookies, $administrator);
    isolatedAuthRequest($cookies, 'GET', mintImpersonationLink($administrator, $customer))->assertRedirect();

    isolatedAuthRequest($cookies, 'DELETE', 'https://app.example.test/impersonate')
        ->assertRedirect('https://staff.example.test/users');

    $events = Activity::withoutGlobalScope(WorkspaceScope::class)
        ->whereIn('event', ['impersonation_started', 'impersonation_stopped'])
        ->get();

    expect($events)->toHaveCount(2)
        ->and($events->pluck('causer_id')->unique()->all())->toBe([$administrator->getKey()])
        ->and(DB::table('sessions')->where('user_id', $customer->id)->exists())->toBeFalse();
});

it('offers the staff developer login form only in the local environment', function (string $environment, bool $offered): void {
    $cookies = [];
    $this->app->detectEnvironment(fn (): string => $environment);
    $this->beforeApplicationDestroyed(function (): void {
        Request::setTrustedHosts([]);
    });

    $page = isolatedAuthRequest($cookies, 'GET', 'https://staff.example.test/login')->assertOk();

    $offered
        ? $page->assertSee(route('loginLinkLogin'), false)->assertSee('name="guard" value="sysadmin"', false)
        : $page->assertDontSee('name="guard" value="sysadmin"', false);
})->with([
    'local' => ['local', true],
    'production' => ['production', false],
]);
